<?php

declare(strict_types=1);

namespace App\Support\LoadTest;

use App\Models\Batch;
use App\Models\Branch;
use App\Models\Course;
use App\Models\EnrollmentStatus;
use App\Models\LearnerStatus;
use App\Models\Tenant;
use App\Services\TenantProvisioner;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Builds academies of a given size, as fast as the database will take them.
 *
 * Deliberately not the demo builder. That one writes a believable academy one record at a time,
 * because a person is going to read it. This one writes fifteen thousand learners nobody will
 * read, and what is being measured happens *after* they exist — so the learners go in in bulk,
 * and the academy around them is provisioned the ordinary way, because the thing under test has
 * to run against a real tenant with real statuses, branches and a real course.
 */
final class LoadFixture
{
    /** Rows per insert. Large enough to be few round trips, small enough to stay inside max_allowed_packet. */
    private const CHUNK = 500;

    public function __construct(
        private readonly TenantContext $tenancy,
        private readonly TenantProvisioner $provisioner,
    ) {}

    /**
     * One academy with $learners learners, all enrolled in one batch.
     *
     * @return array{tenant: Tenant, batch: Batch, learners: int}
     */
    public function academy(int $index, int $learners): array
    {
        $tenant = $this->provision($index);

        return $this->tenancy->runAs($tenant, function () use ($tenant, $learners): array {
            $batch = $this->batch($tenant);
            $enrollmentIds = $this->enrol($tenant, $batch, $learners);
            $sessions = $this->teach($tenant, $batch, $enrollmentIds);
            $this->assess($tenant, $batch, $enrollmentIds);

            return ['tenant' => $tenant, 'batch' => $batch, 'learners' => $learners, 'sessions' => $sessions];
        });
    }

    /** Everything this fixture made, gone. Matched on the slug prefix, never on "everything". */
    public function tearDown(): int
    {
        return $this->tenancy->withoutScoping(function (): int {
            $tenants = Tenant::query()->withTrashed()->where('slug', 'like', 'load-test-%')->get();

            foreach ($tenants as $tenant) {
                $this->purge($tenant);
            }

            return $tenants->count();
        });
    }

    private function provision(int $index): Tenant
    {
        /** @var array{tenant: Tenant} $result */
        $result = $this->provisioner->provision([
            'name' => sprintf('Load Test %02d', $index),
            'owner_name' => 'Load Test',
            'owner_email' => sprintf('load-test-%02d@example.test', $index),
            'password' => 'load-test-password',
            'timezone' => 'Asia/Kathmandu',
            'preset_code' => 'kids-tutoring-south-asia',
            'status' => Tenant::STATUS_ACTIVE,
        ]);

        $tenant = $result['tenant'];

        // The provisioner derives a slug from the name and de-duplicates it. tearDown() matches on
        // the prefix, so it is pinned here rather than hoped for.
        $this->tenancy->withoutScoping(fn () => $tenant->forceFill([
            'slug' => sprintf('load-test-%02d-%s', $index, substr((string) $tenant->getKey(), -6)),
        ])->saveQuietly());

        return $tenant->refresh();
    }

    private function batch(Tenant $tenant): Batch
    {
        $branch = Branch::query()->orderBy('id')->firstOrFail();

        // A preset writes statuses, terminology and templates, but not a course: what an academy
        // teaches is its own. One course, one batch, so what is measured is the size of the run
        // and not the shape of the timetable.
        $course = Course::query()->create([
            'tenant_id' => $tenant->getKey(),
            'brand_id' => $branch->brand_id,
            'name' => 'Load course',
            'code' => 'LOAD',
            'audience' => 'kids',
            'period_type' => 'monthly',
            'is_active' => true,
        ]);

        return Batch::query()->create([
            'tenant_id' => $tenant->getKey(),
            'course_id' => $course->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => 'Load batch',
            'code' => 'LOAD-1',
            'timezone' => 'Asia/Kathmandu',
            'starts_on' => CarbonImmutable::now()->subMonths(3)->toDateString(),
            'ends_on' => CarbonImmutable::now()->addMonths(3)->toDateString(),
            'capacity' => null,
            'delivery_mode' => 'in_person',
            'status' => 'running',
        ]);
    }

    /** @return array<int, int> the enrollment ids, in the order they were created */
    private function enrol(Tenant $tenant, Batch $batch, int $learners): array
    {
        $learnerStatus = LearnerStatus::query()->where('code', 'ACTIVE')->valueOrFail('id');
        $enrollmentStatus = EnrollmentStatus::query()->where('code', 'ACTIVE')->valueOrFail('id');
        $now = CarbonImmutable::now();
        $enrolledOn = $now->subMonths(3)->toDateString();
        $enrollmentIds = [];

        for ($offset = 0; $offset < $learners; $offset += self::CHUNK) {
            $size = min(self::CHUNK, $learners - $offset);
            $rows = [];

            for ($i = 0; $i < $size; $i++) {
                $n = $offset + $i + 1;
                $rows[] = [
                    'tenant_id' => $tenant->getKey(),
                    'number' => sprintf('LRN-%06d', $n),
                    'legal_name' => sprintf('Learner %06d', $n),
                    'preferred_name' => sprintf('Learner %06d', $n),
                    'sort_name' => sprintf('learner %06d', $n),
                    'home_timezone' => 'Asia/Kathmandu',
                    'status_id' => $learnerStatus,
                    'custom' => '{}',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('learners')->insert($rows);

            // Read the ids back rather than assume they are contiguous: another connection could
            // have taken some of the range, and a wrong id here would quietly enrol nobody.
            $ids = DB::table('learners')
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('number', array_column($rows, 'number'))
                ->pluck('id');

            $enrollmentNumbers = [];

            DB::table('enrollments')->insert($ids->map(function (int $id, int $i) use ($tenant, $batch, $offset, $enrolledOn, $now, $enrollmentStatus, &$enrollmentNumbers): array {
                $enrollmentNumbers[] = $number = sprintf('ENR-%06d', $offset + $i + 1);

                return [
                    'tenant_id' => $tenant->getKey(),
                    'learner_id' => $id,
                    'batch_id' => $batch->getKey(),
                    'number' => $number,
                    'enrolled_on' => $enrolledOn,
                    'status_id' => $enrollmentStatus,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            })->all());

            $created = DB::table('enrollments')
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('number', $enrollmentNumbers)
                ->pluck('id')
                ->all();

            $enrollmentIds = array_merge($enrollmentIds, $created);
        }

        return $enrollmentIds;
    }

    /**
     * A month of classes, every one of them marked.
     *
     * A report over an academy with no attendance is a report over nothing, and measuring that
     * would flatter us: the aggregates a report is mostly made of are exactly the ones that grow
     * with this table. Three classes a week for the current period, a mark per learner per class.
     *
     * @param array<int, int> $enrollmentIds
     * @return int the number of class sessions written
     */
    private function teach(Tenant $tenant, Batch $batch, array $enrollmentIds): int
    {
        $sessionType = DB::table('session_types')->where('tenant_id', $tenant->getKey())
            ->where('code', 'CLASS')->value('id');
        $present = DB::table('attendance_statuses')->where('tenant_id', $tenant->getKey())
            ->where('code', 'PRESENT')->value('id');
        $absent = DB::table('attendance_statuses')->where('tenant_id', $tenant->getKey())
            ->where('code', 'ABSENT')->value('id');

        $now = CarbonImmutable::now();
        $start = $now->startOfMonth();
        $dates = [];

        for ($day = $start; $day->lessThanOrEqualTo($now); $day = $day->addDay()) {
            if (in_array($day->dayOfWeek, [1, 3, 5], true)) {
                $dates[] = $day;
            }
        }

        foreach ($dates as $date) {
            $sessionId = DB::table('class_sessions')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'batch_id' => $batch->getKey(),
                'session_type_id' => $sessionType,
                'session_local_date' => $date->toDateString(),
                'start_time_local' => '16:00:00',
                'starts_at_utc' => $date->setTime(10, 15),
                'ends_at_utc' => $date->setTime(11, 45),
                'status' => 'held',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach (array_chunk($enrollmentIds, self::CHUNK) as $chunk) {
                DB::table('attendance_records')->insert(array_map(fn (int $id, int $i): array => [
                    'tenant_id' => $tenant->getKey(),
                    'class_session_id' => $sessionId,
                    'enrollment_id' => $id,
                    // One in twenty away, so the rate is a real number rather than a flat 100%.
                    'status_id' => $i % 20 === 0 ? $absent : $present,
                    'recorded_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk, array_keys($chunk)));
            }
        }

        return count($dates);
    }

    /**
     * One published, graded piece of work, so the grade book has something to average.
     *
     * @param array<int, int> $enrollmentIds
     */
    private function assess(Tenant $tenant, Batch $batch, array $enrollmentIds): void
    {
        $now = CarbonImmutable::now();

        $assessmentId = DB::table('assessments')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'batch_id' => $batch->getKey(),
            'assessment_type_id' => DB::table('assessment_types')->where('tenant_id', $tenant->getKey())
                ->where('code', 'HOMEWORK')->value('id'),
            'grading_scheme_id' => DB::table('grading_schemes')->where('tenant_id', $tenant->getKey())
                ->where('code', 'POINTS')->value('id'),
            'number' => 'ASM-0001',
            'title' => 'Load homework',
            'assigned_local_date' => $now->startOfMonth()->toDateString(),
            'due_local_date' => $now->startOfMonth()->addDays(7)->toDateString(),
            'due_at_utc' => $now->startOfMonth()->addDays(7)->setTime(12, 0),
            'max_points' => 100,
            'is_published' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $submitted = DB::table('submission_statuses')->where('tenant_id', $tenant->getKey())
            ->where('code', 'SUBMITTED')->value('id');

        foreach (array_chunk($enrollmentIds, self::CHUNK) as $chunk) {
            DB::table('grades')->insert(array_map(fn (int $id, int $i): array => [
                'tenant_id' => $tenant->getKey(),
                'assessment_id' => $assessmentId,
                'enrollment_id' => $id,
                'submission_status_id' => $submitted,
                'raw_score' => 60 + ($i % 40),
                'normalized_pct' => 60 + ($i % 40),
                'passed' => true,
                'graded_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk, array_keys($chunk)));
        }
    }

    /**
     * Everything belonging to one load-test academy, gone.
     *
     * Every table that carries a tenant_id, asked for from the schema rather than listed here: a
     * hand-written list goes stale the first time someone adds a table, and the failure mode is a
     * teardown that silently leaves rows behind and a later run measuring them too.
     */
    private function purge(Tenant $tenant): void
    {
        $tables = $this->tenantTables();

        // Order would otherwise have to encode the whole foreign-key graph. This is synthetic data
        // being removed wholesale, not a cascade worth reasoning about one table at a time.
        Schema::withoutForeignKeyConstraints(function () use ($tables, $tenant): void {
            foreach ($tables as $table) {
                DB::table($table)->where('tenant_id', $tenant->getKey())->delete();
            }

            DB::table('tenants')->where('id', $tenant->getKey())->delete();
        });

        // The PDFs as well. Fifteen thousand reports is about 350 MB on disk, and deleting only the
        // rows would leave a staging box a little fuller after every run until it filled up.
        Storage::disk((string) config('reporting.storage.disk'))
            ->deleteDirectory(sprintf('reports/tenant-%d', $tenant->getKey()));
    }

    /** @return array<int, string> */
    private function tenantTables(): array
    {
        $database = (string) DB::connection()->getDatabaseName();

        /** @var array<int, string> $tables */
        $tables = DB::table('information_schema.columns')
            ->where('table_schema', $database)
            ->where('column_name', 'tenant_id')
            // Aliased: information_schema returns the column as TABLE_NAME, which pluck() does not find.
            ->pluck(DB::raw('table_name as name'))
            ->map(fn (mixed $name): string => (string) $name)
            ->all();

        return $tables;
    }
}
