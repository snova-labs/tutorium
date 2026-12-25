<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Support\Install\InstallState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * SL-502: one command to upgrade, and a way back from it.
 *
 * The order is the behaviour under test. Back up, then migrate, then check — so that the one
 * moment a rollback is cheap, before the schema moves, is never skipped. A failed backup must stop
 * the command dead; a failure after it must say which dump and which tag put things back.
 */
final class UpgradeCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $state;

    private string $backups;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        // A real backup, not a stand-in: the command's promise is that the dump exists before the
        // migrations run, and only a real one proves the path it prints is the path it wrote.
        $this->travelTo('2026-10-21 02:00:00');

        $this->state = storage_path('framework/testing/install-'.bin2hex(random_bytes(4)).'.json');
        $this->backups = storage_path('framework/testing/backups-'.bin2hex(random_bytes(4)));

        config([
            'platform.install_state' => $this->state,
            'platform.version' => 'v1.4.0',
            'backup.path' => $this->backups,
            'backup.files_path' => $this->backups.'/no-files-here',
        ]);
    }

    protected function tearDown(): void
    {
        File::delete($this->state);
        File::deleteDirectory($this->backups);

        parent::tearDown();
    }

    #[Test]
    public function it_backs_up_before_it_migrates_and_records_what_it_installed(): void
    {
        $this->artisan('platform:upgrade')
            ->expectsOutputToContain('Installing v1.4.0')
            ->expectsOutputToContain('2026-10-21_020000')
            ->expectsOutputToContain('Installed v1.4.0')
            ->assertSuccessful();

        $state = (new InstallState)->read();

        $this->assertSame('v1.4.0', $state['version']);
        $this->assertNull($state['previous_version']);
        $this->assertSame('2026-10-21_020000', $state['backup']);
        $this->assertFileExists($this->backups.'/2026-10-21_020000/database.sql.gz');
    }

    #[Test]
    public function it_names_the_release_it_came_from_on_a_second_run(): void
    {
        (new InstallState)->record('v1.3.0', null, null);

        $this->artisan('platform:upgrade')
            ->expectsOutputToContain('Upgrading from v1.3.0 to v1.4.0')
            ->expectsOutputToContain('Upgraded from v1.3.0 to v1.4.0')
            ->assertSuccessful();

        $this->assertSame('v1.3.0', (new InstallState)->read()['previous_version']);
    }

    #[Test]
    public function a_failed_backup_stops_it_before_a_single_migration_runs(): void
    {
        // Somewhere no process can write: the same shape of failure as a full disk, which is how
        // a backup usually fails at two in the morning.
        config(['backup.path' => '/proc/self/mem/backups']);

        $this->artisan('platform:upgrade')
            ->expectsOutputToContain('Backup failed')
            ->expectsOutputToContain('Nothing was migrated')
            ->assertFailed();

        // Nothing recorded: this install is still, as far as anything can tell, on what it was.
        $this->assertNull((new InstallState)->read());
    }

    #[Test]
    public function a_failed_check_tells_you_the_tag_and_the_dump_to_go_back_to(): void
    {
        (new InstallState)->record('v1.3.0', null, null);

        // A check that fails the way a misconfigured release would: the migrations are fine, the
        // install is not fit to serve.
        config(['platform.mode' => 'self_hosted', 'licence.public_key' => '', 'licence.path' => '/nowhere/licence.json']);

        $this->artisan('platform:upgrade')
            ->expectsOutputToContain('not fit to serve')
            ->expectsOutputToContain('IMAGE_TAG=v1.3.0')
            ->expectsOutputToContain('2026-10-21_020000/database.sql.gz')
            ->assertFailed();

        // Still recorded as the old release, because that is what a rollback will put back.
        $this->assertSame('v1.3.0', (new InstallState)->read()['version']);
    }

    #[Test]
    public function no_backup_is_a_choice_it_says_out_loud(): void
    {
        $this->artisan('platform:upgrade', ['--no-backup' => true, '--no-verify' => true])
            ->expectsOutputToContain('Skipping the backup')
            ->assertSuccessful();

        $this->assertDirectoryDoesNotExist($this->backups);
        $this->assertNull((new InstallState)->read()['backup']);
    }
}
