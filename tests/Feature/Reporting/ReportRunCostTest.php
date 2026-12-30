<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Services\ReportService;
use App\Support\Reporting\ReportDataBuilder;
use App\Support\Tenancy\TenantContext;
use App\Support\Time\PeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Reporting\Concerns\BuildsReportingScenario;
use Tests\TestCase;

/**
 * What one report costs (SL-904).
 *
 * Thirty academies of five hundred learners is fifteen thousand reports in one night, so the only
 * figure that matters is the one *per report*: anything a report does once too often is done
 * fifteen thousand times too often. These tests pin that count rather than the clock, because a
 * timing is a fact about the machine CI happens to be running on, and would either flake or be set
 * so loose it proved nothing.
 */
final class ReportRunCostTest extends TestCase
{
    use BuildsReportingScenario, RefreshDatabase;

    #[Test]
    public function a_report_reads_its_attendance_and_grades_once_each(): void
    {
        $this->withWork();

        $this->runAsTenant(function (): void {
            $period = app(PeriodService::class)->forLabel($this->batch->load('course'), '2026-08');

            // Warmed first: the first report in a process resolves templates and boots the PDF
            // renderer, and none of that happens again for the next four hundred and ninety-nine.
            app(ReportService::class)->generate($this->enrollment, $period, ['require_complete' => false]);

            $queries = $this->queriesFor(fn () => app(ReportService::class)
                ->generate($this->enrollment, $period, ['require_complete' => false]));

            $reads = $this->countMatching($queries, 'attendance_records');
            $this->assertSame(1, $reads, sprintf(
                'A report read the attendance register %d times. Each read is every mark in the '
                .'period, so twice is twice the heaviest query in the run.',
                $reads,
            ));

            $this->assertSame(1, $this->countMatching($queries, 'from `class_sessions`'));
        });
    }

    #[Test]
    public function the_readiness_check_does_not_pay_for_the_figures_twice(): void
    {
        $this->withWork();

        $this->runAsTenant(function (): void {
            $period = app(PeriodService::class)->forLabel($this->batch->load('course'), '2026-08');
            $builder = app(ReportDataBuilder::class);

            $figures = $builder->figures($this->enrollment, $period);

            // Given the figures, neither step asks the database for them again.
            $readiness = $this->queriesFor(fn () => $builder->readiness($this->enrollment, $period, $figures));

            $this->assertSame(0, $this->countMatching($readiness, 'attendance_records'));
            $this->assertSame(0, $this->countMatching($readiness, 'from `grades`'));
        });
    }

    #[Test]
    public function the_figures_are_the_same_whether_they_are_handed_over_or_asked_for(): void
    {
        $this->withWork();

        $this->runAsTenant(function (): void {
            $period = app(PeriodService::class)->forLabel($this->batch->load('course'), '2026-08');
            $builder = app(ReportDataBuilder::class);

            $shared = $builder->figures($this->enrollment, $period);

            // The saving must not change the answer: a report that said one thing and a readiness
            // check that said another would be a worse bug than a slow night.
            $this->assertEquals(
                $builder->build($this->enrollment, $period)->toArray(),
                $builder->build($this->enrollment, $period, $shared)->toArray(),
            );
        });
    }

    /**
     * Every query one closure makes.
     *
     * @return array<int, string>
     */
    private function queriesFor(callable $work): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $work();

        $log = DB::getQueryLog();
        DB::disableQueryLog();

        return array_map(
            fn (array $entry): string => (string) preg_replace('/\s+/', ' ', (string) $entry['query']),
            $log,
        );
    }

    /** @param array<int, string> $queries */
    private function countMatching(array $queries, string $needle): int
    {
        return count(array_filter($queries, fn (string $query): bool => str_contains($query, $needle)));
    }

    private function runAsTenant(callable $work): void
    {
        app(TenantContext::class)->runAs($this->tenant, static function () use ($work): null {
            $work();

            return null;
        });
    }

    /** A period with something in it: the helpers only work inside the tenant. */
    private function withWork(): void
    {
        app(TenantContext::class)->runAs($this->tenant, function (): void {
            $this->markAllPresent();
            $this->gradeHomework(16.0);
        });
    }
}
