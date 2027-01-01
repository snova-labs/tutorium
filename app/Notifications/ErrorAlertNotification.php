<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ErrorEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One fault, told to the operators (SL-414).
 *
 * Deliberately not queued. The queue is one of the things that breaks, and an alert about a
 * broken queue that waits in that queue is no alert at all.
 */
final class ErrorAlertNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly ErrorEvent $event) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $new = $this->event->occurrences === 1;

        $message = (new MailMessage)
            ->error()
            ->subject(sprintf(
                '[%s] %s%s',
                config('platform.name'),
                $new ? '' : 'Still failing: ',
                class_basename($this->event->exception),
            ))
            ->line($this->event->message);

        if ($this->event->file !== null) {
            $message->line(sprintf('At %s:%d', $this->event->file, (int) $this->event->line));
        }

        if ($this->event->origin !== null) {
            $message->line(($this->event->kind === ErrorEvent::FAILED_JOB ? 'Job: ' : 'Request: ').$this->event->origin);
        }

        if (! $new) {
            $message->line(sprintf(
                '%d times since %s UTC.',
                $this->event->occurrences,
                $this->event->first_seen_at->utc()->format('Y-m-d H:i'),
            ));
        }

        if ($this->event->tenant_id !== null) {
            // The id alone: an operator can look the academy up, and an alert that travels by
            // email does not need to carry a customer's name.
            $message->line('Academy #'.$this->event->tenant_id);
        }

        return $message->line('See `php artisan platform:errors`, or the operator console.');
    }
}
