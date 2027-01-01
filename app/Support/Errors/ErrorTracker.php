<?php

declare(strict_types=1);

namespace App\Support\Errors;

use App\Models\ErrorEvent;
use App\Models\Operator;
use App\Notifications\ErrorAlertNotification;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;
use WeakMap;

/**
 * What happened, counted and said out loud (SL-414).
 *
 * A log file is a record nobody reads. This keeps one row per distinct fault and tells the
 * operators about it, so the first anybody hears of a broken release is not a customer.
 *
 * Everything here runs while something is already wrong, so nothing here may throw. An error
 * inside the error tracker would replace the fault being reported with its own, and the
 * original would be lost — which is worse than no tracking at all.
 */
final class ErrorTracker
{
    /**
     * Throwables already recorded in this process.
     *
     * A failed job is handed to us twice: the worker fires JobFailed and then reports the same
     * exception, so without this one dead job is two rows, two alerts, and a wrong count of how
     * many distinct things are broken. JobFailed comes first, so the row that knows which job
     * it was is the one that survives.
     *
     * A WeakMap rather than a list of spl_object_id: PHP reuses an object id once the object
     * is freed, so two unrelated exceptions can share one, and a worker is long-running enough
     * to make that certain rather than unlikely. Weak keys also mean this cannot grow — an
     * entry goes when its exception does.
     *
     * @var WeakMap<Throwable, true>
     */
    private WeakMap $seen;

    public function __construct(private readonly TenantContext $context)
    {
        $this->seen = new WeakMap;
    }

    /**
     * Where this happened, in the words of whoever has to go and look.
     *
     * A console exception is not a request, and labelling one "GET /" sends the person
     * diagnosing it to the home page to look for a fault in a nightly command. The route
     * pattern rather than the path, so that /learners/41 and /learners/42 are one origin.
     */
    public static function origin(): string
    {
        $request = request();

        // A matched route is the most specific thing we can say, and it settles the question
        // of whether this is a request at all: runningInConsole() is true under the test
        // runner even for a request it is simulating.
        if (($route = $request->route()) !== null) {
            // The pattern rather than the path, so /learners/41 and /learners/42 are one
            // origin. A list with a row per id would bury everything else.
            return $request->method().' '.$route->uri();
        }

        if (app()->runningInConsole()) {
            $command = $_SERVER['argv'][1] ?? null;

            return is_string($command) && $command !== '' && ! str_starts_with($command, '-')
                ? 'artisan '.$command
                : 'console';
        }

        // An HTTP request that matched nothing: the path is all there is.
        return $request->method().' '.$request->path();
    }

    /**
     * Record one occurrence, and alert if this is worth waking somebody for.
     *
     * @param array<string, mixed> $context
     */
    public function record(Throwable $e, string $kind = ErrorEvent::EXCEPTION, array $context = []): ?ErrorEvent
    {
        if (isset($this->seen[$e])) {
            return null;
        }

        $this->seen[$e] = true;

        try {
            return $this->store($e, $kind, $context);
        } catch (Throwable $failure) {
            // The database may be exactly what is broken. Say so in the log, which is the one
            // place left, and return: the original exception carries on being handled.
            Log::error('Could not record an error event: '.$failure->getMessage(), [
                'original' => $e::class.': '.$e->getMessage(),
            ]);

            return null;
        }
    }

    /** @param array<string, mixed> $context */
    private function store(Throwable $e, string $kind, array $context): ErrorEvent
    {
        $now = CarbonImmutable::now();
        $fingerprint = $this->fingerprint($e, $kind, $context);

        $event = DB::transaction(function () use ($fingerprint, $e, $kind, $context, $now): ErrorEvent {
            $existing = ErrorEvent::query()->where('fingerprint', $fingerprint)->lockForUpdate()->first();

            if ($existing === null) {
                return ErrorEvent::query()->create([
                    'fingerprint' => $fingerprint,
                    'kind' => $kind,
                    'exception' => $e::class,
                    'message' => $this->redact($e->getMessage()),
                    'file' => $this->relative($e->getFile()),
                    'line' => $e->getLine(),
                    'origin' => isset($context['origin']) ? Str::limit((string) $context['origin'], 500, '') : null,
                    'tenant_id' => $this->tenantId(),
                    'occurrences' => 1,
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                ]);
            }

            $existing->forceFill([
                'occurrences' => $existing->occurrences + 1,
                'last_seen_at' => $now,
                // A fault that happens again was not resolved, whatever anybody marked. The
                // alternative is a list that says everything is fine while the same error runs.
                'resolved_at' => null,
                'message' => $this->redact($e->getMessage()),
            ])->save();

            return $existing->refresh();
        });

        if ($this->shouldAlert($event, $now)) {
            $this->alert($event, $now);
        }

        return $event;
    }

    /**
     * What makes two occurrences the same fault.
     *
     * The message is deliberately left out: "No query results for model [Learner] 41" and the
     * same for 42 are one bug, and keying on the message would file them as two. The place in
     * the code is what a person fixes.
     *
     * @param array<string, mixed> $context
     */
    private function fingerprint(Throwable $e, string $kind, array $context): string
    {
        return hash('sha256', implode('|', [
            $kind,
            $e::class,
            $this->relative($e->getFile()) ?? '',
            (string) $e->getLine(),
            // A job's class name, so the same failure in two jobs stays two rows.
            $kind === ErrorEvent::FAILED_JOB ? (string) ($context['origin'] ?? '') : '',
        ]));
    }

    /**
     * Whether to tell anybody now.
     *
     * The first sighting always alerts: a fault nobody has seen is the whole point. After that
     * the same fingerprint is quiet for a window, because a broken endpoint under load would
     * otherwise send a message per request and bury every other alert — including the next new
     * fault, which is the one somebody needs to see.
     */
    private function shouldAlert(ErrorEvent $event, CarbonImmutable $now): bool
    {
        if (! (bool) config('errors.alerts', true)) {
            return false;
        }

        if ($event->alerted_at === null) {
            return true;
        }

        $minutes = max(1, (int) config('errors.repeat_after_minutes', 60));

        return $event->alerted_at->addMinutes($minutes)->isPast();
    }

    private function alert(ErrorEvent $event, CarbonImmutable $now): void
    {
        try {
            $operators = Operator::query()->where('is_active', true)->get();

            if ($operators->isNotEmpty()) {
                Notification::send($operators, new ErrorAlertNotification($event));
            }

            $this->webhook($event);

            // Stamped whether or not anybody was listening. If there are no operators, the
            // window still applies: an install with nobody to tell should not retry the
            // notification on every single request.
            $event->forceFill(['alerted_at' => $now, 'alerts_sent' => $event->alerts_sent + 1])->save();
        } catch (Throwable $failure) {
            Log::error('Could not alert on an error event: '.$failure->getMessage(), [
                'fingerprint' => $event->fingerprint,
            ]);
        }
    }

    /**
     * POST the fault to whatever the install points at: Sentry, Slack, Opsgenie, its own
     * endpoint. This is how the feature stays provider-agnostic — no SDK, no vendor in the
     * composer file, and an install that wants none sets nothing.
     *
     * The timeout is short and deliberate: this runs inside a request that is already failing,
     * and a slow endpoint must not turn one broken response into a hanging one.
     */
    private function webhook(ErrorEvent $event): void
    {
        $url = (string) config('errors.webhook', '');

        if ($url === '') {
            return;
        }

        try {
            Http::timeout(3)->connectTimeout(2)->post($url, [
                'fingerprint' => $event->fingerprint,
                'kind' => $event->kind,
                'exception' => $event->exception,
                'message' => $event->message,
                'file' => $event->file,
                'line' => $event->line,
                'origin' => $event->origin,
                'tenant_id' => $event->tenant_id,
                'occurrences' => $event->occurrences,
                'first_seen_at' => $event->first_seen_at->toIso8601String(),
                'last_seen_at' => $event->last_seen_at->toIso8601String(),
                'environment' => (string) config('app.env'),
            ]);
        } catch (Throwable $failure) {
            Log::warning('Could not post an error event to the webhook: '.$failure->getMessage());
        }
    }

    /**
     * Strip the things an exception message picks up that nobody needs in order to fix it.
     *
     * An exception message is written for a developer and regularly carries somebody's data —
     * an email address in a validation failure, a token in a failed request. This table is read
     * by operators across every academy, so it keeps the shape of the message and not the
     * values.
     */
    private function redact(string $message): string
    {
        $patterns = [
            // Email addresses.
            '/[\w.+-]+@[\w-]+\.[\w.-]+/' => '[email]',
            // Anything long and tokenish: API keys, bearer tokens, hashes.
            '/\b[A-Za-z0-9_\-]{32,}\b/' => '[redacted]',
        ];

        $message = (string) preg_replace(array_keys($patterns), array_values($patterns), $message);

        return Str::limit($message, 2000, '');
    }

    private function relative(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        // The absolute path differs between a container, a developer's machine and a
        // self-hosted install, and a fingerprint that changed with it would file the same fault
        // under a new row in every deployment.
        return Str::after($path, base_path().DIRECTORY_SEPARATOR);
    }

    private function tenantId(): ?int
    {
        try {
            return $this->context->id();
        } catch (Throwable) {
            return null;
        }
    }
}
