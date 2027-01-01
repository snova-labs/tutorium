<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AuditArchiver;
use App\Support\Audit\ArchivedMonth;
use App\Support\Audit\ArchiveIntegrityException;
use Illuminate\Console\Command;
use Throwable;

final class ArchiveAuditLogCommand extends Command
{
    protected $signature = 'platform:audit-archive
        {--months= : Keep this many months live instead of the configured window}
        {--dry-run : Say what would be archived and write nothing}';

    protected $description = 'Write activity older than the retention window to a file and take it off the live table';

    public function handle(AuditArchiver $archiver): int
    {
        $months = $this->option('months');
        $window = $months === null ? null : (int) $months;
        $dryRun = (bool) $this->option('dry-run');

        $this->line('Keeping activity on or after '.$archiver->cutoff($window)->toDateString().'.');

        try {
            $archived = $archiver->run($window, $dryRun);
        } catch (ArchiveIntegrityException $e) {
            // Nothing was removed: the archiver checks the file before it deletes anything.
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('Archiving stopped: '.$e->getMessage());
            $this->line('Nothing has been removed from the activity log.');

            return self::FAILURE;
        }

        if ($archived === []) {
            $this->info('Nothing is old enough to archive.');

            return self::SUCCESS;
        }

        $this->table(
            ['Month', 'Entries', 'File', 'Off the table'],
            array_map(fn (ArchivedMonth $month): array => [
                $month->month,
                $month->rows,
                $month->file,
                $dryRun ? 'dry run' : ($month->removed ? 'yes' : 'no'),
            ], $archived),
        );

        if ($dryRun) {
            $this->line('Dry run: nothing was written and nothing was removed.');

            return self::SUCCESS;
        }

        $this->info('Archives are in '.$archiver->root().'. Read one back with platform:audit-read.');

        return self::SUCCESS;
    }
}
