<?php

namespace App\Modules\Identity\Notifications;

use App\Support\Mail\MailBrand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyCustomerEmail extends Notification implements ShouldQueue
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
            ->subject(__('Confirm your e-mail address for :brand', ['brand' => $this->brand]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('Please confirm that this e-mail address belongs to you. Your bookings and quotations become visible in your account once it is confirmed.'))
            ->action(__('Confirm e-mail address'), $this->url)
            ->line(__('This link expires in 48 hours. If you did not create an account, you can ignore this e-mail.'));
    }
}
