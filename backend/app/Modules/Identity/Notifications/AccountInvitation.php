<?php

namespace App\Modules\Identity\Notifications;

use App\Support\Mail\MailBrand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url, public readonly string $agencyName, public readonly ?MailBrand $mailBrand = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MailBrand::messageFor($this->mailBrand)
            ->subject("You have been invited to {$this->agencyName}")
            ->greeting("Hello {$notifiable->name},")
            ->line("An account has been created for you on the {$this->agencyName} administration dashboard.")
            ->action('Set your password', $this->url)
            ->line('This link expires in '.config('platform.password_reset_expire_minutes').' minutes. You can request a new one from the "Forgot password" page.');
    }
}
