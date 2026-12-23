<?php

namespace App\Modules\Messaging\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Customers\Models\Customer;
use App\Modules\Integrations\Contracts\MessagingProvider;
use App\Modules\Integrations\Services\IntegrationService;
use App\Modules\Messaging\Jobs\SendTextMessage;
use App\Modules\Messaging\Models\TextMessage;
use App\Modules\Messaging\Support\PhoneNumber;
use App\Modules\Visa\Models\VisaApplication;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A short SMS / WhatsApp copy of the customer e-mails, sent only when the
 * agency has a messaging provider enabled and the customer opted in. In
 * sandbox mode messages are logged and never sent. A failure here never
 * stops the e-mail or the change that caused it.
 */
class TextNotifier
{
    private const MAX_LENGTH = 306; // two SMS segments

    public function __construct(private readonly IntegrationService $integrations) {}

    public function forBooking(Booking $booking, BookingMessage $message): void
    {
        $this->notify($booking->agency, $booking->customer, $booking->contact_phone, $message, $booking);
    }

    public function forVisa(VisaApplication $application, BookingMessage $message): void
    {
        $this->notify($application->agency, $application->customer, $application->phone, $message, $application);
    }

    private function notify(?Agency $agency, ?Customer $customer, ?string $phone, BookingMessage $message, Model $subject): void
    {
        try {
            if (! $agency || ! $customer || ! $customer->text_updates) {
                return;
            }
            $connection = $this->integrations->active('messaging');
            $provider = $connection ? $this->integrations->provider($connection) : null;
            if (! $connection || ! $provider instanceof MessagingProvider) {
                return;
            }
            $to = PhoneNumber::international($phone ?: $customer->phone, $agency->country_code);
            if ($to === null) {
                return;
            }
            $sandbox = $connection->isSandbox();
            $text = TextMessage::query()->forceCreate([
                'agency_id' => $agency->getKey(),
                'provider' => $connection->provider,
                'channel' => $provider->channel($connection),
                'mode' => $connection->mode,
                'to' => $to,
                'event' => $message->event,
                'body' => $this->body($agency, $message),
                'status' => $sandbox ? TextMessage::SANDBOX : TextMessage::QUEUED,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
            ]);
            if (! $sandbox) {
                SendTextMessage::dispatch($agency->getKey(), $text->getKey());
            }
        } catch (Throwable $e) {
            Log::warning('messaging.not_queued', ['event' => $message->event, 'error' => $e->getMessage()]);
        }
    }

    private function body(Agency $agency, BookingMessage $message): string
    {
        $text = "{$agency->name}: {$message->subject}.";
        $link = $message->actionUrl ? ' '.$message->actionUrl : '';
        $room = self::MAX_LENGTH - mb_strlen($link);

        return (mb_strlen($text) > $room ? mb_substr($text, 0, $room - 1).'…' : $text).$link;
    }
}
