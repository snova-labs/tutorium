<?php

declare(strict_types=1);

namespace App\Support\Calendars;

use App\Enums\SecondCalendar;

/** A Gregorian day read in a second calendar. */
final readonly class SecondDate
{
    public function __construct(
        public SecondCalendar $calendar,
        /** "17 Poush 2083" */
        public string $long,
        /** "2083-09-17", sortable */
        public string $numeric,
    ) {}

    /** @return array{calendar: string, label: string, long: string, numeric: string} */
    public function toArray(): array
    {
        return [
            'calendar' => $this->calendar->value,
            'label' => $this->calendar->label(),
            'long' => $this->long,
            'numeric' => $this->numeric,
        ];
    }
}
