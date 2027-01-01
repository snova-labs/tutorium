<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A second calendar shown beside the Gregorian one (SL-511).
 *
 * Beside, never instead. The API stays Gregorian and ISO-8601 throughout, and every date the
 * platform stores is a Gregorian instant or local date; this is a reading, added for the people
 * who think in it. An academy in Kathmandu writes 17 Poush 2083 on a letter home and 1 January
 * 2027 on an invoice, and both are the same day.
 */
enum SecondCalendar: string
{
    /**
     * The default, and the value config/settings.php has carried since before anything read it:
     * one calendar, no second reading.
     */
    case Gregorian = 'gregorian';

    /** Nepal's official calendar. Needs a table; see config/bikram-sambat.php. */
    case BikramSambat = 'bikram_sambat';

    /** The tabular Islamic calendar, not the observed one. See calendarKeyword(). */
    case Hijri = 'hijri';

    /** Solar Hijri, used in Iran and Afghanistan. */
    case Jalali = 'jalali';

    /** Gregorian plus 543 years, used in Thailand. */
    case BuddhistEra = 'buddhist_era';

    public function label(): string
    {
        return match ($this) {
            self::Gregorian => 'Gregorian only',
            self::BikramSambat => 'Bikram Sambat',
            self::Hijri => 'Hijri',
            self::Jalali => 'Jalali',
            self::BuddhistEra => 'Buddhist Era',
        };
    }

    /**
     * What ICU calls this calendar, for the three it knows.
     *
     * `islamic-civil` rather than `islamic`: the tabular calendar is arithmetic and so gives the
     * same answer on every machine and in every year, where the observational one depends on
     * sightings and can differ by a day between two installations. An academy's register has to
     * reconcile with itself next year, which matters more here than matching any one country's
     * announcement.
     */
    public function calendarKeyword(): ?string
    {
        return match ($this) {
            self::Hijri => 'islamic-civil',
            self::Jalali => 'persian',
            self::BuddhistEra => 'buddhist',
            self::Gregorian, self::BikramSambat => null,
        };
    }

    /** @return array<int, self> Every calendar an academy can pick, Gregorian included. */
    public static function choices(): array
    {
        return self::cases();
    }
}
