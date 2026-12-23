<?php

namespace App\Modules\Identity\Notifications;

use App\Support\Mail\MailBrand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPassword extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url, public readonly string $brand, public readonly ?MailBrand $mailBrand = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MailBrand::messageFor($this->mailBrand)
            ->subject("Reset your {$this->brand} password")
            ->greeting("Hello {$notifiable->name},")
            ->line('We received a request to reset your password.')
            ->action('Reset password', $this->url)
            ->line('This link expires in '.config('platform.password_reset_expire_minutes').' minutes. If you did not request a reset, you can ignore this e-mail.');
    }
}
