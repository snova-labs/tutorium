<?php

declare(strict_types=1);

namespace App\Support\Calendars;

use Carbon\CarbonImmutable;

/**
 * Gregorian to Bikram Sambat, by table (SL-511).
 *
 * Every other calendar the platform shows is arithmetic, and ICU does them. This one is not:
 * Bikram Sambat months track the sun through the zodiac, so their lengths vary between 29 and 32
 * days with no closed form, and the only correct implementation counts days through a published
 * table. See config/bikram-sambat.php for the table and where it came from.
 */
final class BikramSambat
{
    /** @var array<int, array<int, int>>|null */
    private ?array $days = null;

    /** @var array<int, string>|null */
    private ?array $monthNames = null;

    private ?CarbonImmutable $epoch = null;

    private ?int $epochYear = null;

    public function convert(CarbonImmutable $gregorian): BikramSambatDate
    {
        $this->load();

        // The calendar date, not the instant. A local midnight in Kathmandu is 18:15 UTC the day
        // before, and counting days from a UTC epoch to that instant lands a day early: what is
        // being converted is "the first of January", not "this moment".
        $date = $this->asCalendarDay($gregorian);
        $elapsed = $this->epoch->diffInDays($date, false);

        if ($elapsed < 0) {
            throw new OutsideCalendarRange(sprintf(
                'The Bikram Sambat table starts on %s, and %s is before it.',
                $this->epoch->toDateString(),
                $date->toDateString(),
            ));
        }

        $remaining = (int) $elapsed;
        $year = $this->epochYear;

        while (true) {
            if (! isset($this->days[$year])) {
                throw new OutsideCalendarRange(sprintf(
                    'The Bikram Sambat table ends with %d BS, and %s falls past it.',
                    array_key_last($this->days),
                    $date->toDateString(),
                ));
            }

            $inYear = array_sum($this->days[$year]);

            if ($remaining < $inYear) {
                break;
            }

            $remaining -= $inYear;
            $year++;
        }

        $month = 1;

        foreach ($this->days[$year] as $index => $inMonth) {
            if ($remaining < $inMonth) {
                $month = $index + 1;
                break;
            }

            $remaining -= $inMonth;
        }

        return new BikramSambatDate(
            year: $year,
            month: $month,
            day: $remaining + 1,
            monthName: $this->monthNames[$month - 1],
        );
    }

    /**
     * The Gregorian days the table covers.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} first and last
     */
    public function range(): array
    {
        $this->load();

        $total = 0;

        foreach ($this->days as $months) {
            $total += array_sum($months);
        }

        return [$this->epoch, $this->epoch->addDays($total - 1)];
    }

    public function covers(CarbonImmutable $gregorian): bool
    {
        [$first, $last] = $this->range();
        $date = $this->asCalendarDay($gregorian);

        return $date->greaterThanOrEqualTo($first) && $date->lessThanOrEqualTo($last);
    }

    /** The day this date falls on where it was written, re-read in UTC so day counting is honest. */
    private function asCalendarDay(CarbonImmutable $gregorian): CarbonImmutable
    {
        return CarbonImmutable::parse($gregorian->toDateString(), 'UTC')->startOfDay();
    }

    private function load(): void
    {
        if ($this->days !== null) {
            return;
        }

        /** @var array{epoch: array{year: int, gregorian: string}, months: array<int, string>, days: array<int, array<int, int>>} $config */
        $config = config('bikram-sambat');

        $this->days = $config['days'];
        $this->monthNames = $config['months'];
        $this->epochYear = $config['epoch']['year'];
        $this->epoch = CarbonImmutable::parse($config['epoch']['gregorian'])->startOfDay();
    }
}
