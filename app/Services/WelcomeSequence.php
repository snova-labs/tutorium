<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\WelcomeMessage;
use App\Models\Batch;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Notifications\WelcomeSequenceNotification;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * The welcome sequence, decided by what the academy has done rather than by how long ago they
 * signed up (SL-405).
 *
 * The failure this exists to prevent is the ordinary one: a sequence scheduled at signup sends
 * "here is how to add your first class" on day three to somebody who added eleven of them on day
 * one. Nothing here is queued ahead. Every morning the sweep reads the checklist as it stands and
 * picks the message that fits it, so a message can only ever describe work that is still undone.
 *
 * Time appears once, in STALLED_AFTER_DAYS, and only to decide whether it is reasonable to speak
 * at all. It never decides what is said.
 */
final class WelcomeSequence
{
    /**
     * How long without progress before a nudge is reasonable.
     *
     * Measured from the academy's last piece of real work, not from signup, so somebody steadily
     * setting things up over a fortnight is never nudged.
     */
    public const STALLED_AFTER_DAYS = 2;

    public function __construct(
        private readonly TenantContext $tenancy,
        private readonly OnboardingChecklist $checklist,
    ) {}

    /** @return array{sent: int} */
    public function sendDue(): array
    {
        $sent = 0;

        foreach ($this->candidates() as $tenant) {
            if ($this->sendFor($tenant)) {
                $sent++;
            }
        }

        return ['sent' => $sent];
    }

    /**
     * The message this academy should get today, or null when the right answer is silence.
     *
     * Public so the decision can be read without sending anything — it is the whole substance of
     * this slice, and a test that has to send mail to inspect it would be testing the mailer.
     *
     * @return array{message: WelcomeMessage, step: ?string, title: ?string, hint: ?string, done: int, total: int}|null
     */
    public function due(Tenant $tenant): ?array
    {
        // Somebody who closed the checklist has said they do not want walking through it.
        if ($tenant->onboarding_dismissed_at !== null) {
            return null;
        }

        $checklist = $this->checklist->for($tenant);
        $alreadySent = $tenant->welcome_emails_sent ?? [];

        /** @var array<string, mixed>|null $nextStep */
        $nextStep = collect($checklist['steps'])->firstWhere('done', false) ?: null;
        $step = $nextStep === null ? null : (string) $nextStep['key'];

        $context = [
            'step' => $step,
            'title' => $nextStep === null ? null : (string) $nextStep['title'],
            'hint' => $nextStep === null ? null : (string) $nextStep['hint'],
            'done' => (int) $checklist['done'],
            'total' => (int) $checklist['total'],
        ];

        // Ordered by what is most worth saying, not by when it would fall in a schedule. Each is
        // checked against the send log, so the sequence moves forward and never repeats.
        foreach ($this->inOrderOfValue($checklist) as $message) {
            if (! in_array($message->keyFor($step), $alreadySent, true)) {
                if ($message === WelcomeMessage::Stalled && ! $this->hasStalled($tenant)) {
                    continue;
                }

                return ['message' => $message] + $context;
            }
        }

        return null;
    }

    /**
     * @param array{complete: bool, can_record_attendance: bool, ...} $checklist
     * @return array<int, WelcomeMessage>
     */
    private function inOrderOfValue(array $checklist): array
    {
        $messages = [];

        if ($checklist['complete']) {
            $messages[] = WelcomeMessage::Finished;
        }

        if ($checklist['can_record_attendance']) {
            $messages[] = WelcomeMessage::ReadyToTeach;
        }

        $messages[] = WelcomeMessage::Welcome;
        $messages[] = WelcomeMessage::Stalled;

        return $messages;
    }

    private function sendFor(Tenant $tenant): bool
    {
        $due = $this->due($tenant);

        if ($due === null) {
            return false;
        }

        $owner = $this->tenancy->runAs(
            $tenant,
            fn (): ?User => User::query()->where('is_active', true)->orderBy('id')->first(),
        );

        if ($owner === null) {
            return false;
        }

        $owner->notify(new WelcomeSequenceNotification(
            message: $due['message'],
            stepTitle: $due['title'],
            stepHint: $due['hint'],
            done: $due['done'],
            total: $due['total'],
        ));

        $key = $due['message']->keyFor($due['step']);

        $this->tenancy->withoutScoping(fn () => $tenant->update([
            'welcome_emails_sent' => array_values(array_unique(
                array_merge($tenant->welcome_emails_sent ?? [], [$key]),
            )),
        ]));

        return true;
    }

    /**
     * Whether the academy has gone quiet, read from their own data.
     *
     * Derived rather than stored for the same reason the checklist is: a column saying when they
     * last did something would survive the thing being deleted, and would then nudge about a step
     * that had gone backwards as though nothing had happened.
     */
    private function hasStalled(Tenant $tenant): bool
    {
        return $this->lastProgressAt($tenant)
            ->addDays(self::STALLED_AFTER_DAYS)
            ->isPast();
    }

    private function lastProgressAt(Tenant $tenant): CarbonImmutable
    {
        return $this->tenancy->runAs($tenant, function () use ($tenant): CarbonImmutable {
            $timestamps = [
                Brand::query()->max('created_at'),
                Branch::query()->max('created_at'),
                Course::query()->max('created_at'),
                Batch::query()->max('created_at'),
                TimetableSlot::query()->max('created_at'),
                ClassSession::query()->max('created_at'),
                User::query()->max('created_at'),
                Enrollment::query()->max('created_at'),
            ];

            $latest = CarbonImmutable::parse($tenant->created_at);

            foreach ($timestamps as $at) {
                if (! is_string($at)) {
                    continue;
                }

                $parsed = CarbonImmutable::parse($at);

                if ($parsed->isAfter($latest)) {
                    $latest = $parsed;
                }
            }

            return $latest;
        });
    }

    /** @return iterable<int, Tenant> */
    private function candidates(): iterable
    {
        return $this->tenancy->withoutScoping(fn () => Tenant::query()
            ->whereIn('status', [Tenant::STATUS_TRIAL, Tenant::STATUS_ACTIVE])
            ->whereNull('onboarding_dismissed_at')
            ->orderBy('id')
            ->get());
    }
}
