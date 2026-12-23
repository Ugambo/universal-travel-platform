<?php

namespace App\Modules\Customers\Notifications;

use App\Support\Mail\MailBrand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to the old address when agency staff change a customer's sign-in e-mail. */
class SignInEmailChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $brand,
        public readonly string $maskedNewEmail,
        public readonly ?string $agencyEmail = null,
        public readonly ?MailBrand $mailBrand = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = MailBrand::messageFor($this->mailBrand)
            ->subject("Your {$this->brand} sign-in e-mail was changed")
            ->line("The {$this->brand} team changed the e-mail address you use to sign in to your account to {$this->maskedNewEmail}.")
            ->line('From now on, sign in with the new address. Your account stays the same.');

        return $this->agencyEmail
            ? $message->replyTo($this->agencyEmail, $this->brand)->line("If you did not ask for this, contact {$this->brand} straight away at {$this->agencyEmail}.")
            : $message->line("If you did not ask for this, contact {$this->brand} straight away.");
    }
}
