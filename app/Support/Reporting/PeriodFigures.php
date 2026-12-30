<?php

declare(strict_types=1);

namespace App\Support\Reporting;

use App\Support\Attendance\AttendanceRate;
use App\Support\Grading\PeriodAverage;

/**
 * The two aggregates a report is mostly made of, computed once.
 *
 * They are wanted twice: to decide whether the period is fit to report on, and then to write the
 * report. Computing them twice means reading the same attendance and grade rows twice, which on a
 * five-hundred-learner batch is the difference between a nightly run and a nightly problem
 * (SL-904). Passing them along is cheaper than asking again, and it also guarantees the two
 * answers agree — a readiness check that said the period was complete while the snapshot recorded
 * a gap would be the harder bug to find.
 */
final readonly class PeriodFigures
{
    public function __construct(
        public AttendanceRate $attendance,
        public PeriodAverage $average,
    ) {}
}
