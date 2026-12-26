<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Support\Install\InstallState;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * SL-502: the very first `platform:upgrade`, against a database that has never been migrated.
 *
 * Deliberately without RefreshDatabase. Every other test in this suite starts from a migrated
 * schema, which is the one thing a first install does not have — and that gap is exactly where
 * the install used to die: the backup's own bookkeeping table did not exist yet, so the first
 * command a new customer ever runs failed on its first query, and compose kept the rest of the
 * stack waiting on it for good.
 */
final class FirstInstallTest extends TestCase
{
    private string $state;

    private string $backups;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->state = storage_path('framework/testing/install-'.bin2hex(random_bytes(4)).'.json');
        $this->backups = storage_path('framework/testing/backups-'.bin2hex(random_bytes(4)));

        config([
            'platform.install_state' => $this->state,
            'platform.version' => 'v1.0.0',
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
    public function an_empty_database_installs_without_trying_to_back_itself_up(): void
    {
        Schema::dropAllTables();

        $this->artisan('platform:upgrade', ['--no-verify' => true])
            ->expectsOutputToContain('Installing v1.0.0')
            ->expectsOutputToContain('Nothing to back up yet')
            ->expectsOutputToContain('Installed v1.0.0')
            ->assertSuccessful();

        // The schema is there afterwards, which is the whole point: the migrate container has to
        // finish successfully or compose never starts app, queue or scheduler.
        $this->assertTrue(Schema::hasTable('migrations'));
        $this->assertTrue(Schema::hasTable('tenants'));
        $this->assertSame('v1.0.0', (new InstallState)->read()['version']);
        $this->assertDirectoryDoesNotExist($this->backups);
    }
}
