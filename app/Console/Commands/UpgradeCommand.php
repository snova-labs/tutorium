<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BackupRun;
use App\Services\BackupService;
use App\Support\Diagnostics\CheckResult;
use App\Support\Diagnostics\PlatformVerifier;
use App\Support\Install\InstallState;
use Illuminate\Console\Command;

/**
 * Upgrading an install, in the order that makes the upgrade reversible.
 *
 * Back up, migrate, check. The order is the whole point: migrations rewrite the database, so the
 * only moment a rollback is still cheap is before they run. An upgrade that cannot be undone is
 * not an upgrade, it is a bet — so a failed backup stops the command before anything has changed,
 * and every failure after that prints the two things a rollback needs: which dump to restore and
 * which tag to go back to (SL-OPS-007 §10).
 *
 * Run by `deploy/self-hosted/upgrade.sh` inside the new image, but there is nothing self-hosted
 * about it: it is the same command on any install with a shell.
 */
final class UpgradeCommand extends Command
{
    protected $signature = 'platform:upgrade
        {--no-backup : Skip the backup, for a caller that has just taken its own}
        {--no-verify : Skip the checks afterwards}';

    protected $description = 'Back up, migrate and check, recording what to roll back to if it goes wrong';

    public function handle(BackupService $backups, PlatformVerifier $verifier, InstallState $state): int
    {
        $from = $state->previousVersion();
        $to = (string) config('platform.version');
        $backup = null;

        $this->components->info($from === null
            ? sprintf('Installing %s.', $to)
            : sprintf('Upgrading from %s to %s.', $from, $to));

        if ($this->option('no-backup')) {
            // Said out loud rather than passed silently: somebody reading this log after a bad
            // upgrade needs to know there is no dump from tonight.
            $this->warn('Skipping the backup, as asked. Nothing here will be able to put the database back.');
        } else {
            $run = $backups->run();

            if ($run->status !== BackupRun::OK) {
                $this->error(sprintf('Backup failed: %s', $run->error ?? 'no reason given'));
                $this->error('Nothing was migrated. An upgrade with no way back is not worth the ten minutes it saves.');

                return self::FAILURE;
            }

            $backup = $run->name;
            $this->line(sprintf('  Backed up to %s/%s', $backups->root(), $run->name));
        }

        if ($this->call('migrate', ['--force' => true, '--no-interaction' => true]) !== self::SUCCESS) {
            $this->error('Migrations failed.');
            $this->rollback($from, $backup, $backups->root());

            return self::FAILURE;
        }

        if (! $this->option('no-verify')) {
            $failed = array_filter($verifier->run(), fn (CheckResult $result): bool => $result->failed());

            if ($failed !== []) {
                foreach ($failed as $result) {
                    $this->error(sprintf('%s: %s', $result->name, $result->detail));
                }

                $this->error('The migrations ran, but this release is not fit to serve.');
                $this->rollback($from, $backup, $backups->root());

                return self::FAILURE;
            }
        }

        $state->record($to, $from, $backup);

        $this->components->info($from === null
            ? sprintf('Installed %s.', $to)
            : sprintf('Upgraded from %s to %s.', $from, $to));

        return self::SUCCESS;
    }

    /**
     * How to put it back, printed at the moment somebody needs it.
     *
     * Both halves or neither: the old image against the new schema is its own outage, so the tag
     * and the dump always move together.
     */
    private function rollback(?string $from, ?string $backup, string $root): void
    {
        $this->newLine();
        $this->components->warn('To go back:');

        $this->line($from === null
            ? '  1. Set IMAGE_TAG in .env to the tag you were running before this upgrade.'
            : sprintf('  1. Set IMAGE_TAG=%s in .env — the tag this install was running. (upgrade.sh has done this already.)', $from));

        $this->line($backup === null
            ? '  2. Restore your most recent database backup. This run did not take one.'
            : sprintf('  2. Restore the database from %s/%s/database.sql.gz', $root, $backup));

        $this->line('  3. `docker compose up -d` once both are in place.');
        $this->newLine();
        $this->line('Both steps or neither: the old release against the new schema is its own outage.');
    }
}
