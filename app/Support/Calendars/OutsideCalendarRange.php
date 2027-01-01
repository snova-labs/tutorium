<?php

declare(strict_types=1);

namespace App\Support\Calendars;

use RuntimeException;

/**
 * A date the Bikram Sambat table does not cover.
 *
 * Thrown rather than guessed. Extrapolating past the published table would produce a date that
 * looks right and is wrong by days, and a wrong date on a child's report is worse than a missing
 * one.
 */
final class OutsideCalendarRange extends RuntimeException {}
