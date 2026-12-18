<?php

namespace App\Modules\Bookings\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One queued e-mail type for every booking event. It carries plain strings
 * only (no models), so a queue worker never reloads tenant data outside an
 * agency context, and the message holds exactly what was decided at send time.
 */
class BookingMessage extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $lines */
    public function __construct(
        public readonly string $event,
        public readonly string $subject,
        public readonly array $lines,
        public readonly ?string $actionText = null,
        public readonly ?string $actionUrl = null,
        public readonly ?string $replyTo = null,
    ) {
        // Never mail about a change whose transaction was rolled back.
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }
        if ($this->actionText && $this->actionUrl) {
            $mail->action($this->actionText, $this->actionUrl);
        }
        if ($this->replyTo) {
            $mail->replyTo($this->replyTo);
        }

        return $mail;
    }
}
