<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\WelcomeMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One message from the welcome sequence.
 *
 * Which one arrives is decided by WelcomeSequence from the academy's own data; this class only
 * writes it. Every message names the step they are actually on, so none of them can tell somebody
 * to do something they finished last week (SL-405).
 */
final class WelcomeSequenceNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly WelcomeMessage $message,
        private readonly ?string $stepTitle,
        private readonly ?string $stepHint,
        private readonly int $done,
        private readonly int $total,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return match ($this->message) {
            WelcomeMessage::Welcome => $this->welcome(),
            WelcomeMessage::Stalled => $this->stalled(),
            WelcomeMessage::ReadyToTeach => $this->readyToTeach(),
            WelcomeMessage::Finished => $this->finished(),
        };
    }

    private function welcome(): MailMessage
    {
        return $this->base('Getting your academy ready')
            ->line('Your academy is set up and waiting for you.')
            ->line($this->nextStepLine())
            ->action('Pick up where you are', $this->url())
            ->line('There is no rush and nothing expires. Reply to this message if something is in the way.');
    }

    private function stalled(): MailMessage
    {
        return $this->base($this->stepTitle === null ? 'Picking up your setup' : 'Next: '.$this->stepTitle)
            ->line(sprintf('You are %d of %d steps through setting up your academy.', $this->done, $this->total))
            ->line($this->nextStepLine())
            ->action('Carry on', $this->url())
            ->line('If this step is the problem rather than the time, reply and tell us what is awkward '
                .'about it — that is more useful to us than you might think.');
    }

    private function readyToTeach(): MailMessage
    {
        // The first message with news rather than instructions: they can now do the thing they
        // came for, whatever is left on the checklist.
        return $this->base('You can take a register now')
            ->line('Your timetable has produced sessions, so a teacher can open one and mark who is there.')
            ->line($this->done === $this->total
                ? 'Everything on the checklist is done.'
                : $this->nextStepLine().' It can wait until after the first class.')
            ->action('Open today', $this->url())
            ->line('Attendance is what everything else is built on: grades, reports and what you are billed for.');
    }

    private function finished(): MailMessage
    {
        return $this->base('Your academy is set up')
            ->line(sprintf('All %d steps are done, and the checklist is out of your way.', $this->total))
            ->line('From here the things most academies reach for next are reports at the end of a '
                .'period, and inviting the rest of your staff.')
            ->action('Go to your academy', $this->url())
            ->line('This is the last of these messages. Nothing further is scheduled.');
    }

    /**
     * Named rather than spliced into a sentence.
     *
     * Step titles are a mix of noun phrases ("A course") and instructions ("Add your learners"),
     * and no single sentence frame fits both: "the next step is add your learners" is the sort of
     * thing nobody notices until it is in somebody's inbox.
     */
    private function nextStepLine(): string
    {
        if ($this->stepTitle === null) {
            return 'There is nothing left on the checklist.';
        }

        return $this->stepHint === null
            ? 'Next: '.$this->stepTitle.'.'
            : sprintf('Next: %s — %s', $this->stepTitle, lcfirst($this->stepHint));
    }

    private function base(string $subject): MailMessage
    {
        return (new MailMessage)->subject($subject)->greeting('Hello.');
    }

    private function url(): string
    {
        return rtrim((string) config('platform.web_url'), '/').'/';
    }
}
