<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Services\AuditArchiver;
use App\Services\TenantProvisioner;
use App\Support\Audit\ArchiveIntegrityException;
use App\Support\Audit\ArchiveWriter;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Twenty-four months live, then archived (SL-905). Nothing is ever discarded.
 */
final class AuditArchiveTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/audit-archive-'.uniqid());
        config(['audit.archive_path' => $this->root, 'audit.retention_months' => 24]);

        $this->tenant = app(TenantProvisioner::class)->provision([
            'name' => 'Archive Academy',
            'owner_name' => 'Owner',
            'owner_email' => 'owner@archive.test',
            'password' => 'a-long-enough-password',
            'timezone' => 'Asia/Kathmandu',
            'preset_code' => 'blank',
        ])['tenant'];
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    #[Test]
    public function a_month_outside_the_window_is_written_out_and_taken_off_the_table(): void
    {
        $old = $this->entry('2022-03-14 09:00:00', 'people', 'created');
        $recent = $this->entry(CarbonImmutable::now()->subMonth()->toDateTimeString(), 'people', 'updated');

        $archived = app(AuditArchiver::class)->run();

        $this->assertSame(['2022-03'], array_column(array_map(
            fn ($month) => $month->toArray(),
            $archived,
        ), 'month'));

        $this->assertDatabaseMissing('audit_logs', ['id' => $old]);
        $this->assertDatabaseHas('audit_logs', ['id' => $recent]);
        $this->assertFileExists($this->root.'/audit-2022-03.ndjson.gz');
    }

    #[Test]
    public function what_was_taken_off_the_table_can_be_read_back(): void
    {
        $this->entry('2022-03-14 09:00:00', 'people', 'created', 'Bikash Rai');

        app(AuditArchiver::class)->run();

        $entries = app(AuditArchiver::class)->read('2022-03');

        $this->assertCount(1, $entries);
        $this->assertSame('Bikash Rai', $entries[0]['target_label']);
        $this->assertSame('created', $entries[0]['action']);
    }

    #[Test]
    public function a_file_changed_since_it_was_written_is_refused_rather_than_shown(): void
    {
        $this->entry('2022-03-14 09:00:00', 'people', 'created', 'Bikash Rai');

        app(AuditArchiver::class)->run();

        // Somebody rewrites history: the entry now names a different person.
        $path = $this->root.'/audit-2022-03.ndjson.gz';
        $rewritten = str_replace('Bikash Rai', 'Someone Else', (string) gzdecode((string) File::get($path)));
        File::put($path, (string) gzencode($rewritten));

        $this->expectException(ArchiveIntegrityException::class);
        $this->expectExceptionMessage('not the record');

        app(AuditArchiver::class)->read('2022-03');
    }

    #[Test]
    public function nothing_is_removed_from_a_file_that_does_not_hold_what_was_written(): void
    {
        $this->entry('2022-03-14 09:00:00', 'people', 'created');

        app(AuditArchiver::class)->run();

        $path = $this->root.'/audit-2022-03.ndjson.gz';

        // The step that stands between writing and deleting: told to expect an entry the file
        // does not contain, it refuses. Without it, a short write would take the table with it.
        $this->expectException(ArchiveIntegrityException::class);
        $this->expectExceptionMessage('Nothing has been removed');

        app(AuditArchiver::class)->verify($path, [1, 2, 3]);
    }

    #[Test]
    public function a_short_write_does_not_take_the_table_with_it(): void
    {
        $kept = $this->entry('2022-03-14 09:00:00', 'people', 'created');
        $lost = $this->entry('2022-03-15 09:00:00', 'people', 'updated');

        // A writer that reports two entries written and puts one on disk: a disk that filled
        // between the two, a process killed mid-month. This is the case the whole order exists
        // for, and the only way to find out whether it holds is to make it happen.
        app()->instance(ArchiveWriter::class, new class extends ArchiveWriter
        {
            public function write(string $path, Builder $rows): array
            {
                $handle = gzopen($path, 'wb6');
                gzwrite($handle, (string) json_encode($rows->clone()->orderBy('id')->first())."\n");
                gzclose($handle);

                return $rows->clone()->orderBy('id')->pluck('id')->map(intval(...))->all();
            }
        });

        $this->artisan('platform:audit-archive')->assertFailed();

        // Both rows are still queryable. The file on disk is incomplete, and is not the record.
        $this->assertDatabaseHas('audit_logs', ['id' => $kept]);
        $this->assertDatabaseHas('audit_logs', ['id' => $lost]);
    }

    #[Test]
    public function a_failure_on_the_way_out_leaves_the_entries_where_they_are(): void
    {
        $old = $this->entry('2022-03-14 09:00:00', 'people', 'created');

        // An archive directory that cannot be created: a full disk, a read-only mount, a path
        // typed wrong in the environment. The rows must survive all three.
        File::put($this->root.'-file', 'not a directory');
        config(['audit.archive_path' => $this->root.'-file/inside']);

        $this->artisan('platform:audit-archive')->assertFailed();

        $this->assertDatabaseHas('audit_logs', ['id' => $old]);

        File::delete($this->root.'-file');
    }

    #[Test]
    public function the_window_is_counted_from_the_start_of_a_month(): void
    {
        // Frozen so the assertion is about the boundary, not about today. Two years and a
        // fortnight ago: older than a rolling 24-month date, inside the month the window starts
        // in. A rolling cutoff would file it and leave the rest of its month on the table.
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00:00', 'UTC'));

        $edge = $this->entry('2024-12-05 09:00:00', 'people', 'created');

        $this->assertSame('2024-12-01', app(AuditArchiver::class)->cutoff()->toDateString());

        app(AuditArchiver::class)->run();

        $this->assertDatabaseHas('audit_logs', ['id' => $edge]);
    }

    #[Test]
    public function a_month_still_inside_the_window_is_left_alone(): void
    {
        $recent = $this->entry(CarbonImmutable::now()->subMonths(6)->toDateTimeString(), 'people', 'created');

        $this->assertSame([], app(AuditArchiver::class)->run());
        $this->assertDatabaseHas('audit_logs', ['id' => $recent]);
    }

    #[Test]
    public function the_boundary_is_a_whole_month_so_no_month_is_split_across_two_places(): void
    {
        // Two entries in the month the cutoff falls in. Were the cutoff a rolling date, one would
        // be filed and the other left behind, and the month would be in two places at once.
        $cutoff = app(AuditArchiver::class)->cutoff();
        $first = $this->entry($cutoff->addDays(2)->toDateTimeString(), 'people', 'created');
        $last = $this->entry($cutoff->addDays(20)->toDateTimeString(), 'people', 'updated');

        app(AuditArchiver::class)->run();

        $this->assertDatabaseHas('audit_logs', ['id' => $first]);
        $this->assertDatabaseHas('audit_logs', ['id' => $last]);
    }

    #[Test]
    public function every_academy_is_archived_on_the_same_clock(): void
    {
        $second = app(TenantProvisioner::class)->provision([
            'name' => 'Second Academy',
            'owner_name' => 'Owner',
            'owner_email' => 'owner@second.test',
            'password' => 'a-long-enough-password',
            'timezone' => 'Asia/Kathmandu',
            'preset_code' => 'blank',
        ])['tenant'];

        $mine = $this->entry('2022-03-14 09:00:00', 'people', 'created');
        $theirs = $this->entry('2022-03-15 09:00:00', 'people', 'created', 'Theirs', $second);

        app(AuditArchiver::class)->run();

        // Retention belongs to the installation. An academy nobody has signed into for two years
        // does not thereby keep its log live for ever.
        $this->assertDatabaseMissing('audit_logs', ['id' => $mine]);
        $this->assertDatabaseMissing('audit_logs', ['id' => $theirs]);
        $this->assertCount(2, app(AuditArchiver::class)->read('2022-03'));
    }

    #[Test]
    public function a_dry_run_counts_what_would_go_and_writes_nothing(): void
    {
        $old = $this->entry('2022-03-14 09:00:00', 'people', 'created');

        $archived = app(AuditArchiver::class)->run(null, true);

        $this->assertSame(1, $archived[0]->rows);
        $this->assertFalse($archived[0]->removed);
        $this->assertDatabaseHas('audit_logs', ['id' => $old]);
        $this->assertDirectoryDoesNotExist($this->root);
    }

    #[Test]
    public function archiving_twice_does_not_write_the_month_twice(): void
    {
        $this->entry('2022-03-14 09:00:00', 'people', 'created');

        app(AuditArchiver::class)->run();
        app(AuditArchiver::class)->run();

        $this->assertCount(1, app(AuditArchiver::class)->manifest());
        $this->assertCount(1, app(AuditArchiver::class)->read('2022-03'));
    }

    #[Test]
    public function the_command_reports_what_it_moved(): void
    {
        $this->entry('2022-03-14 09:00:00', 'people', 'created');

        $this->artisan('platform:audit-archive')
            ->expectsOutputToContain('2022-03')
            ->assertSuccessful();

        $this->artisan('platform:audit-read', ['month' => '2022-03'])
            ->expectsOutputToContain('people')
            ->assertSuccessful();
    }

    #[Test]
    public function an_entry_cannot_be_deleted_through_the_model(): void
    {
        $id = $this->entry('2022-03-14 09:00:00', 'people', 'created');

        $entry = app(TenantContext::class)->withoutScoping(
            fn () => AuditLog::query()->findOrFail($id),
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('append-only');

        $entry->delete();
    }

    private function entry(
        string $at,
        string $module,
        string $action,
        string $label = 'Something',
        ?Tenant $tenant = null,
    ): int {
        return (int) DB::table('audit_logs')->insertGetId([
            'tenant_id' => ($tenant ?? $this->tenant)->getKey(),
            'actor_type' => AuditLog::ACTOR_SYSTEM,
            'actor_name' => 'Test',
            'module' => $module,
            'action' => $action,
            'target_label' => $label,
            'occurred_at' => $at,
        ]);
    }
}
