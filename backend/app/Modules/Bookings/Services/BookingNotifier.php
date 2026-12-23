<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\Quotation;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Messaging\Services\TextNotifier;
use App\Support\Locales;
use Closure;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Traits\Localizable;

/** Booking e-mails to the agency inbox and to the booking contact. */
class BookingNotifier
{
    use Localizable;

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

        $this->toContact($booking, fn () => new BookingMessage('booking.received',
            __('We received your booking request :reference', ['reference' => $booking->reference]),
            [
                __('Thank you for your request to :agency. Your reference is :reference.', ['agency' => $agency->name, 'reference' => $booking->reference]),
                __('This is not yet a confirmed booking. The agency will review your requirements and send you a quotation.'),
            ],
            __('View your request'), $this->portalUrl($agency, $booking),
        ));
    }

    public function quotationSent(Agency $agency, Booking $booking, Quotation $quotation): void
    {
        $this->toContact($booking, fn () => new BookingMessage('quotation.sent',
            __('Your quotation :quotation from :agency', ['quotation' => $quotation->reference, 'agency' => $agency->name]),
            array_values(array_filter([
                __('A quotation for booking :reference is ready.', ['reference' => $booking->reference]),
                __('Total: :amount', ['amount' => "{$quotation->currency} ".number_format((float) $quotation->total, 2)]),
                $quotation->valid_until ? __('Valid until: :date', ['date' => $quotation->valid_until->toDateString()]) : null,
                __('Sign in to your account with this e-mail address to review it and accept or decline.'),
            ])),
            __('Review quotation'), $this->portalUrl($agency, $booking),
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
        $this->toContact($booking, fn () => new BookingMessage("booking.{$to}",
            __('Booking :reference: :status', ['reference' => $booking->reference, 'status' => __(BookingStatus::LABELS[$to])]),
            array_values(array_filter([
                __('The status of your booking :reference with :agency is now: :status.', ['reference' => $booking->reference, 'agency' => $agency->name, 'status' => __(BookingStatus::LABELS[$to])]),
                $to === BookingStatus::AWAITING_CUSTOMER ? __('The agency needs more information from you. Please check your account or reply to the agency.') : null,
                $to === BookingStatus::CANCELLED && $booking->cancellation_reason ? __('Reason: :reason', ['reason' => $booking->cancellation_reason]) : null,
                $to === BookingStatus::CONFIRMED ? __('Your booking confirmation (PDF) is ready to download from your booking page.') : null,
            ])),
            __('View booking'), $this->portalUrl($agency, $booking),
        ));
    }

    public function toAgency(Agency $agency, BookingMessage $message): void
    {
        if ($agency->email) {
            Notification::route('mail', $agency->email)->notify($message->forAgency($agency));
        }
    }

    /**
     * Sends to the booking contact. A closure is built in the customer's language
     * (its text goes through __()), and the e-mail layout follows that language too.
     *
     * @param  BookingMessage|Closure(): BookingMessage  $message
     */
    public function toContact(Booking $booking, BookingMessage|Closure $message): void
    {
        $locale = Locales::forCustomer($booking->customer, $booking->agency);
        $message = $message instanceof Closure ? $this->withLocale($locale, $message) : $message;
        $message->locale($locale);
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
