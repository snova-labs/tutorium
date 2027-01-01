<?php

declare(strict_types=1);

namespace App\Support\Calendars;

use App\Enums\SecondCalendar;
use App\Support\Settings\ResolutionScope;
use App\Support\Settings\SettingsResolver;
use Carbon\CarbonImmutable;
use IntlDateFormatter;

/**
 * A Gregorian day, read in whichever second calendar the academy has chosen (SL-511).
 *
 * One way in for all four, though only one of them needs us to do any work: ICU knows the Hijri,
 * Jalali and Buddhist calendars, and Bikram Sambat it does not, so that one has a table. Callers
 * should not have to know which is which.
 *
 * Returns null whenever there is nothing to add — no second calendar chosen, or a date the table
 * cannot reach. A caller that gets null shows the Gregorian date alone, which is what it was going
 * to show anyway.
 */
final class SecondCalendarFormatter
{
    public function __construct(
        private readonly SettingsResolver $settings,
        private readonly BikramSambat $bikramSambat,
    ) {}

    /** What this academy has chosen, or None. */
    public function chosen(): SecondCalendar
    {
        // locale.calendar, not a key of our own: the setting has been in the catalogue and in
        // every preset since before anything read it, defaulting to gregorian.
        $value = $this->settings->get('locale.calendar', ResolutionScope::tenant());

        return is_string($value)
            ? SecondCalendar::tryFrom($value) ?? SecondCalendar::Gregorian
            : SecondCalendar::Gregorian;
    }

    /** The academy's second reading of this day, or null if there is not one to give. */
    public function format(CarbonImmutable $date): ?SecondDate
    {
        return $this->formatIn($this->chosen(), $date);
    }

    /** As format(), but for a calendar named outright — for previewing a choice before saving it. */
    public function formatIn(SecondCalendar $calendar, CarbonImmutable $date): ?SecondDate
    {
        return match ($calendar) {
            SecondCalendar::Gregorian => null,
            SecondCalendar::BikramSambat => $this->bikram($date),
            default => $this->viaIcu($calendar, $date),
        };
    }

    private function bikram(CarbonImmutable $date): ?SecondDate
    {
        if (! $this->bikramSambat->covers($date)) {
            // Outside the published table. The Gregorian date stands on its own rather than
            // carrying a second one that would be wrong.
            return null;
        }

        $converted = $this->bikramSambat->convert($date);

        return new SecondDate(SecondCalendar::BikramSambat, $converted->long(), $converted->numeric());
    }

    private function viaIcu(SecondCalendar $calendar, CarbonImmutable $date): ?SecondDate
    {
        $keyword = $calendar->calendarKeyword();

        if ($keyword === null) {
            return null;
        }

        // The local calendar day, re-made in UTC. The date handed in is already the academy's own
        // day, and a local midnight converted to a UTC instant is the previous evening, which ICU
        // would dutifully format as yesterday.
        $day = CarbonImmutable::parse($date->toDateString(), 'UTC')->startOfDay();

        $long = $this->icu($keyword, 'd MMMM y', $day);
        $numeric = $this->icu($keyword, 'yyyy-MM-dd', $day);

        return $long === null || $numeric === null
            ? null
            : new SecondDate($calendar, $long, $numeric);
    }

    private function icu(string $keyword, string $pattern, CarbonImmutable $date): ?string
    {
        $formatter = new IntlDateFormatter(
            'en@calendar='.$keyword,
            IntlDateFormatter::FULL,
            IntlDateFormatter::NONE,
            'UTC',
            IntlDateFormatter::TRADITIONAL,
            $pattern,
        );

        $formatted = $formatter->format($date->toDateTime());

        return $formatted === false ? null : $formatted;
    }
}
