<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BackupRun;
use App\Services\BackupService;
use App\Support\Diagnostics\CheckResult;
use App\Support\Diagnostics\PlatformVerifier;
use App\Support\Install\InstallState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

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

    /**
     * Checks about the world around this release rather than about the release.
     *
     * A first install has no licence yet — docs/SELF-HOSTED.md has the operator copy one in once
     * the stack is up — and an SMTP server can be unreachable for reasons no upgrade caused.
     * Both are worth saying out loud, and neither is a reason to refuse to come up: on a compose
     * stack every other service waits on this one, so a refusal here keeps the whole product
     * down, and in the licence's case keeps it down in a way nothing can clear.
     */
    private const ADVISORY = ['Licence', 'Mail'];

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
        } elseif (! $this->schemaExists()) {
            // A first install has nothing to back up, and trying would be worse than useless: the
            // backup's own bookkeeping table does not exist yet, so it fails on its first query.
            $this->line('  Nothing to back up yet: this is a first install.');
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

            foreach ($failed as $result) {
                if (in_array($result->name, self::ADVISORY, true)) {
                    $this->warn(sprintf('%s: %s', $result->name, $result->detail));
                }
            }

            $blocking = array_filter(
                $failed,
                fn (CheckResult $result): bool => ! in_array($result->name, self::ADVISORY, true),
            );

            if ($blocking !== []) {
                foreach ($blocking as $result) {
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
     * Has anything been migrated here before?
     *
     * The migrations table is the one thing every install past its first minute has, so it is the
     * honest test for "is there a database here worth dumping".
     */
    private function schemaExists(): bool
    {
        return Schema::hasTable('migrations');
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
