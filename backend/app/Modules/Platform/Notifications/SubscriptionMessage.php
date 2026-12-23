<?php

namespace App\Modules\Platform\Notifications;

use App\Support\Mail\MailBrand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Queued subscription e-mail carrying plain strings only. */
class SubscriptionMessage extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $lines */
    public function __construct(
        public readonly string $event,
        public readonly string $subject,
        public readonly array $lines,
        public readonly ?string $actionUrl = null,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Sent by the platform operator, so it carries the platform's own name.
        $mail = MailBrand::platform()->message()->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }
        if ($this->actionUrl) {
            $mail->action('View your subscription', $this->actionUrl);
        }

        return $mail;
    }
}
