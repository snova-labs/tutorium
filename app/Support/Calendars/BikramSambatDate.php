<?php

declare(strict_types=1);

namespace App\Support\Calendars;

/** One day in Bikram Sambat. */
final readonly class BikramSambatDate
{
    public function __construct(
        public int $year,
        public int $month,
        public int $day,
        public string $monthName,
    ) {}

    /** "17 Poush 2083" — how a Nepali reader expects to see it. */
    public function long(): string
    {
        return sprintf('%d %s %d', $this->day, $this->monthName, $this->year);
    }

    /** "2083-09-17" — sortable, and unambiguous in a filename or a log line. */
    public function numeric(): string
    {
        return sprintf('%04d-%02d-%02d', $this->year, $this->month, $this->day);
    }
}
