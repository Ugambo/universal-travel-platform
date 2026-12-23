<?php

namespace App\Modules\Enquiries\Notifications;

use App\Modules\Enquiries\Models\ContactEnquiry;
use App\Support\Mail\MailBrand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewEnquiryReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ContactEnquiry $enquiry, public readonly string $agencyName, public readonly string $adminUrl, public readonly ?MailBrand $mailBrand = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $e = $this->enquiry;

        return MailBrand::messageFor($this->mailBrand)
            ->subject("New website enquiry {$e->reference} — {$this->agencyName}")
            ->replyTo($e->email, $e->name)
            ->line("From: {$e->name} <{$e->email}>".($e->phone ? ", {$e->phone}" : ''))
            ->line('Subject: '.($e->subject ?: '—'))
            ->line(str($e->message)->limit(500)->toString())
            ->action('Open enquiries', $this->adminUrl);
    }
}
