<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Tenant;
use App\Services\MeteringService;
use App\Services\ReportService;
use App\Support\LoadTest\LoadFixture;
use App\Support\Tenancy\TenantContext;
use App\Support\Time\PeriodService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Measures the nightly run at the size we have promised to carry (SL-904).
 *
 * Thirty academies of five hundred learners, metered and reported on, timed against the window the
 * schedule actually leaves. It builds the academies, measures, and removes them again, so it can be
 * run on a staging box without leaving fifteen thousand learners behind.
 *
 * Not a test. A test that generated fifteen thousand PDFs would be a test nobody runs, and the
 * figures that matter here are hardware figures: they belong to the machine, not to CI.
 */
final class LoadTestCommand extends Command
{
    protected $signature = 'platform:load-test
        {--tenants=30 : How many academies}
        {--learners=500 : Learners in each}
        {--reports= : Report on this many academies (default: all of them)}
        {--keep : Leave the academies behind for poking at}';

    protected $description = 'Time the nightly metering and report runs at thirty academies of five hundred';

    public function handle(
        LoadFixture $fixture,
        MeteringService $metering,
        ReportService $reports,
        PeriodService $periods,
        TenantContext $tenancy,
    ): int {
        $tenants = max(1, (int) $this->option('tenants'));
        $learners = max(1, (int) $this->option('learners'));
        $reportOn = $this->option('reports') === null ? $tenants : max(0, (int) $this->option('reports'));

        if (Tenant::query()->withoutGlobalScopes()->where('slug', 'like', 'load-test-%')->exists()) {
            $this->warn('Academies from an earlier run are still here. Removing them first.');
            $fixture->tearDown();
        }

        $this->line(sprintf('Building %d academies of %d learners. This is not the measurement.', $tenants, $learners));

        $built = [];
        $bar = $this->output->createProgressBar($tenants);

        $buildStarted = microtime(true);

        try {
            for ($i = 1; $i <= $tenants; $i++) {
                $built[] = $fixture->academy($i, $learners);
                $bar->advance();
            }
        } catch (Throwable $e) {
            $bar->finish();
            $this->newLine(2);
            $this->error('Could not build the fixture: '.$e->getMessage());
            $fixture->tearDown();

            return self::FAILURE;
        }

        $bar->finish();
        $this->newLine(2);
        $this->line(sprintf('Built in %s.', $this->duration(microtime(true) - $buildStarted)));

        $rows = [];
        $rows[] = $this->meter($metering, $tenants);

        if ($reportOn > 0) {
            $rows[] = $this->report($reports, $periods, $tenancy, array_slice($built, 0, $reportOn), $learners);
        }

        $this->newLine();
        $this->table(['Run', 'Work', 'Took', 'Each', 'Window', 'Verdict'], $rows);
        $this->newLine();
        $this->line('Window: the gap the schedule leaves before the next nightly job. See docs/LOAD-TEST.md.');

        if ($this->option('keep')) {
            $this->warn('Leaving the academies behind. Remove them with: php artisan platform:load-test --tenants=0 --reports=0');

            return self::SUCCESS;
        }

        $this->line('Removing the academies.');
        $fixture->tearDown();

        return self::SUCCESS;
    }

    /**
     * The 02:00 job, for real, across every academy.
     *
     * @return array<int, string>
     */
    private function meter(MeteringService $metering, int $tenants): array
    {
        $started = microtime(true);
        $results = $metering->snapshotAll(CarbonImmutable::now()->startOfDay());
        $elapsed = microtime(true) - $started;

        // 02:00 to 03:00, when the Sunday restore drill starts.
        $budget = 3600.0;

        return [
            'Metering (02:00)',
            sprintf('%d academies, %s learners', count($results), number_format(array_sum($results))),
            $this->duration($elapsed),
            sprintf('%.0f ms/academy', ($elapsed / max(1, $tenants)) * 1000),
            '1 h',
            $this->verdict($elapsed, $budget),
        ];
    }

    /**
     * A full report run per academy, generated rather than queued.
     *
     * Synchronously and in one process on purpose: this measures the work, not the queue. A real
     * night spreads the same work across however many workers are running, so divide by that.
     *
     * @param array<int, array{tenant: Tenant, batch: Batch, learners: int}> $built
     * @return array<int, string>
     */
    private function report(
        ReportService $reports,
        PeriodService $periods,
        TenantContext $tenancy,
        array $built,
        int $learners,
    ): array {
        $this->line(sprintf('Generating %s reports.', number_format(count($built) * $learners)));

        $bar = $this->output->createProgressBar(count($built) * $learners);
        $generated = 0;
        $failed = 0;
        $queries = 0;

        DB::enableQueryLog();
        $started = microtime(true);

        foreach ($built as $academy) {
            $tenancy->runAs($academy['tenant'], function () use ($academy, $reports, $periods, $bar, &$generated, &$failed, &$queries): void {
                $period = $periods->current($academy['batch']);

                Enrollment::query()
                    ->where('batch_id', $academy['batch']->getKey())
                    ->with(['learner', 'batch.course.brand'])
                    ->active()
                    ->chunkById(200, function (iterable $enrollments) use ($reports, $period, $bar, &$generated, &$failed, &$queries): void {
                        foreach ($enrollments as $enrollment) {
                            try {
                                $reports->generate($enrollment, $period, ['require_complete' => false]);
                                $generated++;
                            } catch (Throwable) {
                                $failed++;
                            }

                            $bar->advance();
                        }

                        // Drained per chunk: fifteen thousand reports' worth of query log is a
                        // memory leak that would show up as the thing under test getting slower.
                        $queries += count(DB::getQueryLog());
                        DB::flushQueryLog();
                    });
            });
        }

        $elapsed = microtime(true) - $started;
        DB::disableQueryLog();

        $bar->finish();
        $this->newLine(2);

        if ($failed > 0) {
            $this->warn(sprintf('%d reports failed and are not in the timing.', $failed));
        }

        // 02:00, after metering, to 08:00 when the trial sweep runs.
        $budget = 6.0 * 3600.0;

        return [
            'Reports',
            sprintf('%s reports, %s queries', number_format($generated), number_format($queries)),
            $this->duration($elapsed),
            sprintf('%.0f ms, %.0f queries', ($elapsed / max(1, $generated)) * 1000, $queries / max(1, $generated)),
            '6 h, 1 worker',
            $this->verdict($elapsed, $budget),
        ];
    }

    private function verdict(float $elapsed, float $budget): string
    {
        $share = $elapsed / $budget;

        return match (true) {
            $share <= 0.25 => sprintf('fits (%.0f%% of it)', $share * 100),
            $share <= 1.0 => sprintf('TIGHT (%.0f%% of it)', $share * 100),
            default => sprintf('OVER by %.1fx', $share),
        };
    }

    private function duration(float $seconds): string
    {
        return $seconds < 60
            ? sprintf('%.1f s', $seconds)
            : sprintf('%d m %02d s', (int) ($seconds / 60), (int) fmod($seconds, 60));
    }
}
