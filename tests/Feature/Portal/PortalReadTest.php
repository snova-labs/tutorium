<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Models\Guardian;
use App\Models\Learner;
use App\Models\LearnerStatus;
use App\Models\Report;
use App\Services\PortalAccess;
use App\Services\ReportDeliveryService;
use App\Services\ReportService;
use App\Support\Attendance\AttendanceCalculator;
use App\Support\Grading\GradeBookCalculator;
use App\Support\Settings\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use App\Support\Time\PeriodService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Reporting\Concerns\BuildsReportingScenario;
use Tests\TestCase;

/**
 * What a portal shows, and — the half that matters — what it will not.
 */
final class PortalReadTest extends TestCase
{
    use BuildsReportingScenario, RefreshDatabase;

    #[Test]
    public function the_figures_are_the_ones_the_staff_screens_show(): void
    {
        $this->withWork();

        $data = $this->asGuardian()
            ->getJson('/portal/v1/learners/'.$this->enrollment->learner_id)
            ->assertOk()
            ->json('data');

        $period = app(TenantContext::class)->runAs(
            $this->tenant,
            fn () => app(PeriodService::class)->current($this->batch->load('course')),
        );
        $expected = app(TenantContext::class)->runAs($this->tenant, fn () => [
            'attendance' => app(AttendanceCalculator::class)
                ->forPeriod($this->enrollment, $period)->toArray(),
            'grades' => app(GradeBookCalculator::class)
                ->forPeriod($this->enrollment, $period)->toArray(),
        ]);

        $this->assertSame($expected['attendance'], $data['enrollments'][0]['attendance']);
        $this->assertSame($expected['grades'], $data['enrollments'][0]['grades']);
    }

    #[Test]
    public function somebody_elses_child_is_not_found_rather_than_forbidden(): void
    {
        $other = app(TenantContext::class)->runAs($this->tenant, fn () => Learner::factory()->create([
            'status_id' => LearnerStatus::query()->where('code', 'ACTIVE')->first()->getKey(),
        ]));

        $this->asGuardian()->getJson('/portal/v1/learners/'.$other->getKey())->assertNotFound();
    }

    #[Test]
    public function a_report_appears_only_once_the_academy_has_sent_it(): void
    {
        $report = $this->aReport();

        $this->asGuardian()->getJson('/portal/v1/reports')->assertOk()->assertJsonCount(0, 'data');
        $this->asGuardian()->getJson('/portal/v1/reports/'.$report->getKey().'/download')->assertNotFound();

        $this->markSent($report);

        $this->asGuardian()->getJson('/portal/v1/reports')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.number', $report->number);
    }

    #[Test]
    public function the_date_shown_is_when_it_was_sent_not_when_it_was_written(): void
    {
        $report = $this->aReport();

        // Written at the end of the period, sent when the academy got round to it. A portal that
        // labels the writing date "sent" tells a parent they were sent something in November
        // that only reached them in December.
        $this->markSent($report, CarbonImmutable::parse('2026-09-14 10:00:00'));

        $this->asGuardian()->getJson('/portal/v1/reports')
            ->assertOk()
            ->assertJsonPath('data.0.sent_at', '2026-09-14T10:00:00+00:00');
    }

    #[Test]
    public function another_familys_report_is_not_in_the_list(): void
    {
        $report = $this->markSent($this->aReport());

        // A second guardian in the same academy, linked to nobody. Same tenant, same tables,
        // same sent report — and none of it is theirs.
        $stranger = app(TenantContext::class)->runAs(
            $this->tenant,
            fn () => Guardian::factory()->create(['name' => 'Unrelated Guardian']),
        );

        $this->asPortal($stranger)->getJson('/portal/v1/reports')->assertOk()->assertJsonCount(0, 'data');
        $this->asPortal($stranger)
            ->getJson('/portal/v1/reports/'.$report->getKey().'/download')
            ->assertNotFound();
        $this->asPortal($stranger)
            ->getJson('/portal/v1/learners/'.$this->enrollment->learner_id)
            ->assertNotFound();
    }

    #[Test]
    public function the_pdf_is_the_one_that_was_sent(): void
    {
        $report = $this->markSent($this->aReport());

        $response = $this->asGuardian()
            ->get('/portal/v1/reports/'.$report->getKey().'/download')
            ->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    #[Test]
    public function a_note_kept_off_reports_is_never_in_the_portal(): void
    {
        // The note a teacher writes for colleagues. It is not on the report, and the portal is
        // not a second way to read it.
        app(TenantContext::class)->runAs($this->tenant, function (): void {
            $this->writeNote('Internal: discussed with the safeguarding lead.', false);
            $this->writeNote('Shared: settling in well.', true);
        });

        $this->markSent($this->aReport());

        $body = $this->asGuardian()->getJson('/portal/v1/me')->getContent()
            .$this->asGuardian()->getJson('/portal/v1/learners/'.$this->enrollment->learner_id)->getContent()
            .$this->asGuardian()->getJson('/portal/v1/reports')->getContent();

        $this->assertStringNotContainsString('safeguarding', $body);
    }

    #[Test]
    public function grades_are_withheld_when_the_academy_withholds_them(): void
    {
        $this->withWork();

        app(TenantContext::class)->runAs(
            $this->tenant,
            fn () => app(SettingsResolver::class)->set('portal.shows_grades', false),
        );

        $data = $this->asGuardian()
            ->getJson('/portal/v1/learners/'.$this->enrollment->learner_id)
            ->assertOk()
            ->json('data');

        $this->assertFalse($data['shows_grades']);
        $this->assertNull($data['enrollments'][0]['grades']);
        // Attendance is not a mark, and is never the thing an academy is holding back.
        $this->assertNotNull($data['enrollments'][0]['attendance']);
    }

    #[Test]
    public function nothing_in_the_portal_can_be_written(): void
    {
        $learner = $this->enrollment->learner_id;

        foreach ([
            ['post', '/portal/v1/learners/'.$learner],
            ['put', '/portal/v1/learners/'.$learner],
            ['patch', '/portal/v1/learners/'.$learner],
            ['delete', '/portal/v1/learners/'.$learner],
            ['post', '/portal/v1/reports'],
            ['delete', '/portal/v1/me'],
        ] as [$verb, $path]) {
            $this->app['auth']->forgetGuards();

            $response = $this->asGuardian()->json(strtoupper($verb), $path);

            $this->assertContains(
                $response->status(),
                [404, 405],
                "{$verb} {$path} answered {$response->status()}; a portal has no write routes at all.",
            );
        }
    }

    #[Test]
    public function the_staff_api_stays_shut_to_a_portal_token(): void
    {
        // Refused by the guard, before any controller runs: the staff API's guard resolves users
        // and nothing else, so it never has to rely on a permission check to catch this.
        $this->asGuardian()->getJson('/api/v1/learners')->assertUnauthorized();
    }

    /** Sign in as the guardian from the scenario, by token rather than by faking the guard. */
    private function asGuardian(): self
    {
        return $this->asPortal($this->guardian);
    }

    private function asPortal(Guardian $guardian): self
    {
        $token = app(TenantContext::class)->runAs($this->tenant, function () use ($guardian): string {
            // The scenario trait builds the academy; the portal is a thing it then switches on.
            app(SettingsResolver::class)->set('portal.enabled', true);

            return $guardian->createToken('portal-test', [PortalAccess::ABILITY])->plainTextToken;
        });

        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    /** A register taken and the worksheet marked: what a period needs before it reports. */
    private function withWork(): void
    {
        app(TenantContext::class)->runAs($this->tenant, function (): void {
            $this->markAllPresent();
            $this->gradeHomework(16);
        });
    }

    private function aReport(): Report
    {
        $this->withWork();

        return app(TenantContext::class)->runAs($this->tenant, function (): Report {
            $period = app(PeriodService::class)->forLabel($this->batch->load('course'), '2026-08');

            return app(ReportService::class)->generate(
                $this->enrollment->setRelation('batch', $this->batch),
                $period,
            );
        });
    }

    private function markSent(Report $report, ?CarbonImmutable $at = null): Report
    {
        app(TenantContext::class)->runAs($this->tenant, function () use ($report, $at): void {
            $delivery = app(ReportDeliveryService::class)->queue($report)->first();
            $delivery?->forceFill(['status' => 'sent', 'sent_at' => $at ?? now()])->save();
        });

        return $report;
    }
}
