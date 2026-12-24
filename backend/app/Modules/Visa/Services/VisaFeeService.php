<?php

namespace App\Modules\Visa\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Bookings\Services\QuotationService;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Visa\Models\VisaApplication;
use App\Modules\Visa\Support\VisaStatus;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Visa fees are paid through a booking linked to the application, so they use
 * the same verified checkout, webhooks, receipts, refunds and exports as any
 * other booking. Staff set the amounts (the government fee on the service is
 * indicative), the customer gets a quotation to accept, then pays online.
 * Nothing here marks anything paid: only a verified gateway payment, or money
 * staff record as received, does.
 */
class VisaFeeService
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly QuotationService $quotations,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{service_fee: string|float|int, government_fee?: string|float|int|null, valid_until?: string|null, notes?: string|null}  $data
     */
    public function request(VisaApplication $application, array $data, User $actor): VisaApplication
    {
        if (! in_array($application->status, [...VisaStatus::OPEN, VisaStatus::APPROVED], true)) {
            throw ApiException::conflict('Fees can only be requested while the application is open.', 'visa_application_closed');
        }
        $existing = $application->feeBooking;
        if ($existing && $existing->status !== BookingStatus::CANCELLED) {
            throw ApiException::conflict("Fees were already requested through booking {$existing->reference}. Update or cancel that booking instead.", 'visa_fees_already_requested');
        }

        $snapshot = $application->service_snapshot ?? [];
        $currency = (string) ($snapshot['currency'] ?? '');
        $items = array_values(array_filter([
            ['description' => 'Visa service fee: '.($snapshot['name'] ?? 'visa assistance'), 'quantity' => 1, 'unit_price' => (string) $data['service_fee']],
            isset($data['government_fee']) && (float) $data['government_fee'] > 0
                ? ['description' => 'Government / embassy fee (paid on your behalf)', 'quantity' => 1, 'unit_price' => (string) $data['government_fee']] : null,
        ], fn ($i) => $i !== null && (float) $i['unit_price'] > 0));
        if ($items === []) {
            throw ValidationException::withMessages(['service_fee' => 'Enter the amount to charge.']);
        }

        $booking = DB::transaction(function () use ($application, $data, $actor, $currency, $items) {
            VisaApplication::query()->whereKey($application->getKey())->lockForUpdate()->first();
            $booking = $this->bookings->createByStaff([
                'customer_id' => $application->customer_id,
                'service_key' => 'visa_assistance',
                'destination_text' => self::countryName((string) $application->destination_country),
                'travel_date' => $application->travel_date?->toDateString(),
                'return_date' => $application->return_date?->toDateString(),
                'adults' => 1,
                'contact_name' => trim($application->first_name.' '.$application->last_name),
                'contact_email' => $application->email,
                'contact_phone' => $application->phone,
                'special_requests' => "Fees for visa application {$application->reference}",
                'assigned_to' => $application->assigned_to,
            ], $actor);
            if ($currency !== '') {
                $booking->forceFill(['currency' => strtoupper($currency)])->save();
            }
            $quotation = $this->quotations->create($booking, [
                'items' => $items,
                'valid_until' => $data['valid_until'] ?? now()->addDays(14)->toDateString(),
                'notes' => $data['notes'] ?? "Fees for your visa application {$application->reference}. The decision rests with the issuing authority; fees are not a guarantee of approval.",
            ], $actor);
            $application->forceFill(['fee_booking_id' => $booking->getKey()])->save();
            $this->audit->log('visa.fees_requested', $application, [], ['booking' => $booking->reference, 'total' => $quotation->total, 'currency' => $quotation->currency]);

            return [$booking, $quotation];
        });
        // Sent after the commit: this e-mails the customer a link to review and pay.
        $this->quotations->send($booking[1], $actor);

        return $application->refresh();
    }

    /** The country's English name for the booking ("United Arab Emirates"), or its code where intl is missing. */
    private static function countryName(string $code): string
    {
        if ($code === '' || ! class_exists(\Locale::class)) {
            return $code;
        }
        $name = \Locale::getDisplayRegion('-'.$code, 'en');

        return $name !== '' && $name !== $code ? $name : $code;
    }
}
