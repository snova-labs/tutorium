<?php

declare(strict_types=1);

namespace Tests\Feature\Calendars;

use App\Enums\PeriodType;
use App\Enums\SecondCalendar;
use App\Models\Tenant;
use App\Services\TenantProvisioner;
use App\Support\Calendars\BikramSambat;
use App\Support\Calendars\OutsideCalendarRange;
use App\Support\Calendars\SecondCalendarFormatter;
use App\Support\Settings\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use App\Support\Time\PeriodBoundary;
use App\Support\Time\PeriodService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Reporting\Concerns\BuildsReportingScenario;
use Tests\TestCase;

/**
 * A second calendar beside the Gregorian one (SL-511).
 *
 * The anchors below are not taken from the same table the converter reads. Checking a table
 * against itself proves only that the file parsed; these are dates whose Gregorian equivalents are
 * independently known, and they are the reason to believe any of the rest.
 */
final class SecondCalendarTest extends TestCase
{
    use BuildsReportingScenario, RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function bikramSambatAnchors(): array
    {
        return [
            'the first day the table describes' => ['1918-04-13', '1 Baisakh 1975'],
            'new year 2000 BS' => ['1943-04-14', '1 Baisakh 2000'],
            'new year 2081 BS' => ['2024-04-13', '1 Baisakh 2081'],
            'new year 2082 BS, a day later in Gregorian' => ['2025-04-14', '1 Baisakh 2082'],
            'a day in the middle of a month' => ['2027-01-01', '17 Poush 2083'],
        ];
    }

    #[Test]
    #[DataProvider('bikramSambatAnchors')]
    public function bikram_sambat_matches_independently_known_dates(string $gregorian, string $expected): void
    {
        $converted = app(BikramSambat::class)->convert(CarbonImmutable::parse($gregorian));

        $this->assertSame($expected, $converted->long());
    }

    #[Test]
    public function the_same_day_converts_the_same_in_every_timezone(): void
    {
        $formatter = app(SecondCalendarFormatter::class);

        // A local midnight in Kathmandu is the previous evening in UTC. What is being converted is
        // a day in a calendar, not a moment, and reading it as a moment prints yesterday.
        foreach (['UTC', 'Asia/Kathmandu', 'Pacific/Honolulu', 'Pacific/Auckland'] as $timezone) {
            $day = CarbonImmutable::parse('2027-01-01', $timezone)->startOfDay();

            foreach ([SecondCalendar::BikramSambat, SecondCalendar::Hijri, SecondCalendar::Jalali] as $calendar) {
                $this->assertSame(
                    $formatter->formatIn($calendar, CarbonImmutable::parse('2027-01-01', 'UTC'))?->long,
                    $formatter->formatIn($calendar, $day)?->long,
                    sprintf('%s read differently in %s', $calendar->value, $timezone),
                );
            }
        }
    }

    #[Test]
    public function a_date_outside_the_table_is_refused_rather_than_guessed(): void
    {
        $converter = app(BikramSambat::class);

        $this->expectException(OutsideCalendarRange::class);
        $converter->convert(CarbonImmutable::parse('2100-01-01'));
    }

    #[Test]
    public function a_date_outside_the_table_leaves_the_gregorian_one_standing_alone(): void
    {
        // The formatter does not propagate the refusal: a screen showing a date far in the future
        // should show it, without a second reading, rather than fail to render.
        $this->assertNull(
            app(SecondCalendarFormatter::class)
                ->formatIn(SecondCalendar::BikramSambat, CarbonImmutable::parse('2100-01-01')),
        );
    }

    #[Test]
    public function the_other_three_calendars_render(): void
    {
        $formatter = app(SecondCalendarFormatter::class);
        $day = CarbonImmutable::parse('2027-01-01', 'UTC');

        $this->assertSame('22 Rajab 1448', $formatter->formatIn(SecondCalendar::Hijri, $day)?->long);
        $this->assertSame('11 Dey 1405', $formatter->formatIn(SecondCalendar::Jalali, $day)?->long);
        $this->assertSame('1 January 2570', $formatter->formatIn(SecondCalendar::BuddhistEra, $day)?->long);
    }

    #[Test]
    public function an_academy_that_has_chosen_nothing_gets_one_calendar(): void
    {
        app(TenantContext::class)->runAs($this->tenant, function (): null {
            $this->assertSame(SecondCalendar::Gregorian, app(SecondCalendarFormatter::class)->chosen());
            $this->assertNull(app(SecondCalendarFormatter::class)->format(CarbonImmutable::parse('2027-01-01')));

            return null;
        });
    }

    #[Test]
    public function an_academy_reads_its_own_choice_and_not_another_academys(): void
    {
        // One process serves many academies: a nightly sweep walks every tenant in turn. The
        // settings resolver caches the rows it reads, and caching them by key alone answered the
        // second academy with the first one's calendar.
        $second = $this->anotherAcademy();

        app(TenantContext::class)->runAs($this->tenant, fn (): null => $this->choose('bikram_sambat'));
        app(TenantContext::class)->runAs($second, fn (): null => $this->choose('hijri'));

        $formatter = app(SecondCalendarFormatter::class);

        $first = app(TenantContext::class)->runAs($this->tenant, fn (): SecondCalendar => $formatter->chosen());
        $other = app(TenantContext::class)->runAs($second, fn (): SecondCalendar => $formatter->chosen());

        $this->assertSame(SecondCalendar::BikramSambat, $first);
        $this->assertSame(SecondCalendar::Hijri, $other, 'The second academy read the first one\'s calendar.');
    }

    #[Test]
    public function the_period_carries_its_second_reading_and_the_canonical_one_is_untouched(): void
    {
        app(TenantContext::class)->runAs($this->tenant, function (): null {
            $batch = $this->batch->load('course');
            $periods = app(PeriodService::class);

            $plain = $periods->forLabel($batch, '2026-08')->toArray();
            $this->assertArrayNotHasKey('second_calendar', $plain, 'A Gregorian-only academy carries no extra weight.');

            $this->choose('bikram_sambat');
            app()->forgetInstance(SettingsResolver::class);

            $withSecond = app(PeriodService::class)->forLabel($batch, '2026-08')->toArray();

            // Every canonical field means exactly what it meant before.
            foreach ($plain as $key => $value) {
                $this->assertSame($value, $withSecond[$key], sprintf('%s changed when a second calendar was chosen', $key));
            }

            $this->assertSame(
                '16 Shrawan 2083 to 15 Bhadra 2083 (Bikram Sambat)',
                $withSecond['second_calendar']['span'],
            );

            return null;
        });
    }

    #[Test]
    public function a_one_day_period_reads_as_one_date_rather_than_a_span_of_one(): void
    {
        $day = CarbonImmutable::parse('2027-01-01', 'UTC');
        $reading = app(SecondCalendarFormatter::class)->formatIn(SecondCalendar::Hijri, $day);

        $boundary = new PeriodBoundary(
            type: PeriodType::Custom,
            label: 'one day',
            startsLocalDate: $day,
            endsLocalDate: $day,
            startsAtUtc: $day,
            endsAtUtc: $day->endOfDay(),
            timezone: 'UTC',
            startsSecond: $reading,
            endsSecond: $reading,
        );

        $this->assertSame('22 Rajab 1448 (Hijri)', $boundary->secondCalendarSpan());
    }

    /** @return array<string, array{string, SecondCalendar}> */
    public static function presetsThatPromiseACalendar(): array
    {
        return [
            'south Asia, whose summary offers Bikram Sambat' => ['kids-tutoring-south-asia', SecondCalendar::BikramSambat],
            'the Gulf, whose summary offers Hijri' => ['language-school-gulf', SecondCalendar::Hijri],
        ];
    }

    #[Test]
    #[DataProvider('presetsThatPromiseACalendar')]
    public function a_preset_that_promises_a_second_calendar_delivers_one(string $preset, SecondCalendar $expected): void
    {
        // The presets wrote locale.secondary_calendar while the catalogue and every reader use
        // locale.calendar, so the two installations most likely to want a second calendar — the
        // ones whose own summaries offer it — were provisioned without one.
        $tenant = $this->academyFromPreset($preset);

        $chosen = app(TenantContext::class)->runAs(
            $tenant,
            fn (): SecondCalendar => app(SecondCalendarFormatter::class)->chosen(),
        );

        $this->assertSame($expected, $chosen);
    }

    private function choose(string $calendar): null
    {
        app(SettingsResolver::class)->set('locale.calendar', $calendar, 'tenant', null, 'test');

        return null;
    }

    private function anotherAcademy(): Tenant
    {
        return $this->academyFromPreset('kids-tutoring-south-asia', 'Second Academy', 'owner-two@example.test');
    }

    private function academyFromPreset(
        string $preset,
        string $name = 'Preset Academy',
        string $email = 'preset-owner@example.test',
    ): Tenant {
        /** @var array{tenant: Tenant} $result */
        $result = app(TenantProvisioner::class)->provision([
            'name' => $name,
            'owner_name' => 'Preset Owner',
            'owner_email' => $email,
            'password' => 'preset-academy-password',
            'timezone' => 'Asia/Kathmandu',
            'preset_code' => $preset,
        ]);

        return $result['tenant'];
    }
}
