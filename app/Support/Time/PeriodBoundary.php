<?php

declare(strict_types=1);

namespace App\Support\Time;

use App\Enums\PeriodType;
use App\Support\Calendars\SecondDate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;

/**
 * A reporting window, expressed in both the terms a person agreed to and the terms the database
 * stores.
 *
 * @implements Arrayable<string, mixed>
 */
final class PeriodBoundary implements Arrayable
{
    public function __construct(
        public readonly PeriodType $type,
        public readonly string $label,
        public readonly CarbonImmutable $startsLocalDate,
        public readonly CarbonImmutable $endsLocalDate,
        public readonly CarbonImmutable $startsAtUtc,
        public readonly CarbonImmutable $endsAtUtc,
        public readonly string $timezone,
        /**
         * The academy's second reading of the same two days, when it has one (SL-511).
         *
         * Added beside the Gregorian fields, never in place of them: every field above means
         * exactly what it meant before, and a client that ignores these two is still correct.
         */
        public readonly ?SecondDate $startsSecond = null,
        public readonly ?SecondDate $endsSecond = null,
    ) {}

    public function contains(CarbonImmutable $instant): bool
    {
        return $instant >= $this->startsAtUtc && $instant <= $this->endsAtUtc;
    }

    public function days(): int
    {
        return (int) $this->startsLocalDate->diffInDays($this->endsLocalDate) + 1;
    }

    /**
     * The period read in the academy's second calendar, as one phrase.
     *
     * Built here so the API, the client and the report PDF cannot word it differently: a parent
     * comparing the letter with the screen is comparing two renderings of the same sentence.
     */
    public function secondCalendarSpan(): ?string
    {
        if ($this->startsSecond === null) {
            return null;
        }

        $ends = $this->endsSecond?->long;

        // A period that begins and ends on the same day reads as one date, not a span of one.
        $span = $ends === null || $ends === $this->startsSecond->long
            ? $this->startsSecond->long
            : $this->startsSecond->long.' to '.$ends;

        return $span.' ('.$this->startsSecond->calendar->label().')';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'label' => $this->label,
            'starts_local_date' => $this->startsLocalDate->toDateString(),
            'ends_local_date' => $this->endsLocalDate->toDateString(),
            'starts_at_utc' => $this->startsAtUtc->toIso8601String(),
            'ends_at_utc' => $this->endsAtUtc->toIso8601String(),
            'timezone' => $this->timezone,
            // Absent rather than null when the academy reads Gregorian only, so a payload carries
            // no dead weight for the installations that is most of them.
            ...($this->startsSecond === null ? [] : [
                'second_calendar' => [
                    'calendar' => $this->startsSecond->calendar->value,
                    'label' => $this->startsSecond->calendar->label(),
                    'starts' => $this->startsSecond->long,
                    'ends' => $this->endsSecond?->long,
                    'starts_numeric' => $this->startsSecond->numeric,
                    'ends_numeric' => $this->endsSecond?->numeric,
                    // The phrase itself, so every reader shows the same words.
                    'span' => $this->secondCalendarSpan(),
                ],
            ]),
        ];
    }
}
