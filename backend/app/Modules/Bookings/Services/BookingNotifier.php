<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\Quotation;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Messaging\Services\TextNotifier;
use Illuminate\Support\Facades\Notification;

/** Booking e-mails to the agency inbox and to the booking contact. */
class BookingNotifier
{
    public function __construct(private readonly AgencyUrlService $urls) {}

    public function newRequest(Agency $agency, Booking $booking): void
    {
        $this->toAgency($agency, new BookingMessage('booking.requested',
            "New booking request {$booking->reference}",
            array_filter([
                "From: {$booking->contact_name} <{$booking->contact_email}>".($booking->contact_phone ? ", {$booking->contact_phone}" : ''),
                'Service: '.$booking->service_key.($booking->package_title ? " — {$booking->package_title}" : ''),
                $booking->travel_date ? 'Travel date: '.$booking->travel_date->toDateString() : null,
                "Travellers: {$booking->adults} adult(s), {$booking->children} child(ren), {$booking->infants} infant(s)",
            ]),
            'Open booking', $this->adminUrl($agency, $booking), $booking->contact_email,
        ));

        $this->toContact($booking, new BookingMessage('booking.received',
            "We received your booking request {$booking->reference}",
            [
                "Thank you for your request to {$agency->name}. Your reference is {$booking->reference}.",
                'This is not yet a confirmed booking. The agency will review your requirements and send you a quotation.',
            ],
            'View your request', $this->portalUrl($agency, $booking),
        ));
    }

    public function quotationSent(Agency $agency, Booking $booking, Quotation $quotation): void
    {
        $this->toContact($booking, new BookingMessage('quotation.sent',
            "Your quotation {$quotation->reference} from {$agency->name}",
            array_filter([
                "A quotation for booking {$booking->reference} is ready.",
                "Total: {$quotation->currency} ".number_format((float) $quotation->total, 2),
                $quotation->valid_until ? 'Valid until: '.$quotation->valid_until->toDateString() : null,
                'Sign in to your account with this e-mail address to review it and accept or decline.',
            ]),
            'Review quotation', $this->portalUrl($agency, $booking),
        ));
    }

    public function quotationAnswered(Agency $agency, Booking $booking, Quotation $quotation, bool $accepted): void
    {
        $verb = $accepted ? 'accepted' : 'declined';
        $this->toAgency($agency, new BookingMessage("quotation.{$verb}",
            "Quotation {$quotation->reference} {$verb}",
            array_filter(["{$booking->contact_name} {$verb} quotation {$quotation->reference} for booking {$booking->reference}.", $quotation->response_note ? "Note: {$quotation->response_note}" : null]),
            'Open booking', $this->adminUrl($agency, $booking),
        ));
    }

    public function statusChanged(Agency $agency, Booking $booking, string $to): void
    {
        if (! in_array($to, [BookingStatus::CANCELLED, BookingStatus::CONFIRMED, BookingStatus::AWAITING_CUSTOMER], true)) {
            return;
        }
        $label = BookingStatus::LABELS[$to];
        $this->toContact($booking, new BookingMessage("booking.{$to}",
            "Booking {$booking->reference}: {$label}",
            array_filter([
                "The status of your booking {$booking->reference} with {$agency->name} is now: {$label}.",
                $to === BookingStatus::AWAITING_CUSTOMER ? 'The agency needs more information from you. Please check your account or reply to the agency.' : null,
                $to === BookingStatus::CANCELLED && $booking->cancellation_reason ? "Reason: {$booking->cancellation_reason}" : null,
                $to === BookingStatus::CONFIRMED ? 'Your booking confirmation (PDF) is ready to download from your booking page.' : null,
            ]),
            'View booking', $this->portalUrl($agency, $booking),
        ));
    }

    public function toAgency(Agency $agency, BookingMessage $message): void
    {
        if ($agency->email) {
            Notification::route('mail', $agency->email)->notify($message->forAgency($agency));
        }
    }

    public function toContact(Booking $booking, BookingMessage $message): void
    {
        Notification::route('mail', $booking->contact_email)->notify($message->forAgency($booking->agency, replyToAgency: true));
        app(TextNotifier::class)->forBooking($booking, $message);
    }

    public function adminUrl(Agency $agency, Booking $booking): string
    {
        return $this->urls->frontendBase($agency).'/admin/bookings/'.$booking->reference;
    }

    public function portalUrl(Agency $agency, Booking $booking): string
    {
        return $this->urls->frontendBase($agency).'/account/bookings/'.$booking->reference;
    }
}
