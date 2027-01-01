<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ErrorEvent;
use Illuminate\Console\Command;

/**
 * What is currently broken, without opening a log file (SL-414).
 */
final class ErrorsCommand extends Command
{
    protected $signature = 'platform:errors
        {--all : Include faults somebody has marked resolved}
        {--resolve= : Mark one fault resolved, by id}
        {--limit=20 : How many to show}';

    protected $description = 'List the faults this release has hit, most recent first';

    public function handle(): int
    {
        if (($id = $this->option('resolve')) !== null) {
            return $this->resolve((int) $id);
        }

        $query = ErrorEvent::query()->orderByDesc('last_seen_at')->limit(max(1, (int) $this->option('limit')));

        if (! (bool) $this->option('all')) {
            $query->whereNull('resolved_at');
        }

        $events = $query->get();

        if ($events->isEmpty()) {
            $this->info((bool) $this->option('all') ? 'Nothing recorded.' : 'Nothing outstanding.');

            return self::SUCCESS;
        }

        $this->table(
            ['#', 'Last seen', 'Seen', 'What', 'Where', 'Origin'],
            $events->map(fn (ErrorEvent $e): array => [
                $e->getKey(),
                $e->last_seen_at->utc()->format('Y-m-d H:i'),
                $e->occurrences.($e->resolved_at !== null ? ' (resolved)' : ''),
                class_basename($e->exception),
                $e->file === null ? '-' : $e->file.':'.$e->line,
                $e->origin ?? '-',
            ])->all(),
        );

        foreach ($events as $event) {
            $this->line(sprintf('  #%d  %s', $event->getKey(), $event->message));
        }

        return self::SUCCESS;
    }

    private function resolve(int $id): int
    {
        $event = ErrorEvent::query()->find($id);

        if ($event === null) {
            $this->error(sprintf('No fault #%d.', $id));

            return self::FAILURE;
        }

        $event->forceFill(['resolved_at' => now()])->save();

        // Worth saying plainly: marking it resolved is a note to the next person, not a fix.
        // The next occurrence clears the mark by itself.
        $this->info(sprintf('#%d marked resolved. It will come back to the list if it happens again.', $id));

        return self::SUCCESS;
    }
}
