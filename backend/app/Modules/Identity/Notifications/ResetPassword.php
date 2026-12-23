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
            ->subject(__('Reset your :brand password', ['brand' => $this->brand]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('We received a request to reset your password.'))
            ->action(__('Reset password'), $this->url)
            ->line(__('This link expires in :minutes minutes. If you did not request a reset, you can ignore this e-mail.', ['minutes' => config('platform.password_reset_expire_minutes')]));
    }
}
