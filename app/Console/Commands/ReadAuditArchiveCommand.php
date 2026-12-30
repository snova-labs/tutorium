<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AuditArchiver;
use App\Support\Audit\ArchiveIntegrityException;
use Illuminate\Console\Command;
use Throwable;

final class ReadAuditArchiveCommand extends Command
{
    protected $signature = 'platform:audit-read
        {month? : The month to read, as 2024-03. Omitted, lists what has been archived}
        {--tenant= : Only this academy}
        {--module= : Only this module}
        {--action= : Only this action}
        {--limit=50 : How many entries to show}
        {--json : Print the entries as JSON rather than a table}';

    protected $description = 'Read archived activity back, checking the file against the hash recorded when it was written';

    public function handle(AuditArchiver $archiver): int
    {
        $month = $this->argument('month');

        if ($month === null) {
            return $this->listMonths($archiver);
        }

        try {
            $entries = $archiver->read((string) $month, [
                'tenant_id' => $this->option('tenant'),
                'module' => $this->option('module'),
                'action' => $this->option('action'),
            ], max(1, (int) $this->option('limit')));
        } catch (ArchiveIntegrityException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($entries === []) {
            $this->info('Nothing in '.$month.' matches.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->table(
            ['When', 'Academy', 'Who', 'Module', 'Action', 'What'],
            array_map(fn (array $entry): array => [
                (string) ($entry['occurred_at'] ?? ''),
                (string) ($entry['tenant_id'] ?? '—'),
                (string) ($entry['actor_name'] ?? $entry['actor_type'] ?? '—'),
                (string) ($entry['module'] ?? ''),
                (string) ($entry['action'] ?? ''),
                (string) ($entry['target_label'] ?? ''),
            ], $entries),
        );

        return self::SUCCESS;
    }

    private function listMonths(AuditArchiver $archiver): int
    {
        $manifest = $archiver->manifest();

        if ($manifest === []) {
            $this->info('Nothing has been archived yet. Archives would be in '.$archiver->root().'.');

            return self::SUCCESS;
        }

        $this->table(
            ['Month', 'Entries', 'Archived', 'File'],
            array_map(fn (array $entry): array => [
                (string) ($entry['month'] ?? ''),
                (string) ($entry['rows'] ?? ''),
                (string) ($entry['archived_at'] ?? ''),
                (string) ($entry['file'] ?? ''),
            ], $manifest),
        );

        return self::SUCCESS;
    }
}
