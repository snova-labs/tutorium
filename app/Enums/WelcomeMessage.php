<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The messages in the welcome sequence.
 *
 * There is no "day 3" here, and that is the point (SL-405). Each message answers a question about
 * what the academy has actually done — have they started, have they stopped, can they take a
 * register yet, are they finished — so the one they receive is decided by their data on the
 * morning it is sent, not by a schedule fixed when they signed up.
 */
enum WelcomeMessage: string
{
    /** First contact: here is the one thing to do next. */
    case Welcome = 'welcome';

    /** They started and then stopped. Named for the step they stopped on. */
    case Stalled = 'stalled';

    /** The moment a teacher could take a register — the first point the product earns its keep. */
    case ReadyToTeach = 'ready_to_teach';

    /** Everything on the checklist is done. */
    case Finished = 'finished';

    /**
     * The key this message is recorded under once sent.
     *
     * A nudge carries the step it was about, so finishing a step retires its nudge for good
     * rather than leaving one queued to arrive after the work is done.
     */
    public function keyFor(?string $step = null): string
    {
        return $this === self::Stalled && $step !== null
            ? $this->value.':'.$step
            : $this->value;
    }

    /** Sent at most once per academy, however long they take over the step. */
    public function isOnceOnly(): bool
    {
        return $this !== self::Stalled;
    }
}
