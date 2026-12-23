<?php

namespace App\Modules\Bookings\Notifications;

use App\Modules\Agencies\Models\Agency;
use App\Support\Mail\MailBrand;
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

    /** Set by the notifiers: the agency whose name the e-mail carries. */
    public ?MailBrand $brand = null;

    /** Reply-To used when the message names none (customer e-mails reply to the agency). */
    public ?string $fallbackReplyTo = null;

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

    /** Brands the e-mail for the agency; customer e-mails also reply to the agency's address. */
    public function forAgency(Agency $agency, bool $replyToAgency = false): static
    {
        $this->brand = MailBrand::forAgency($agency);
        if ($replyToAgency && $agency->email) {
            $this->fallbackReplyTo = $agency->email;
        }

        return $this;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = MailBrand::messageFor($this->brand)->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }
        if ($this->actionText && $this->actionUrl) {
            $mail->action($this->actionText, $this->actionUrl);
        }
        if ($this->replyTo ?? $this->fallbackReplyTo) {
            $mail->replyTo($this->replyTo ?? $this->fallbackReplyTo);
        }

        return $mail;
    }
}
