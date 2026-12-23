<?php

namespace App\Modules\Payments\Services;

use App\Modules\Agencies\Services\AgencySettingsService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\Quotation;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Bookings\Support\Money;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Support\DocumentNumbers;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Branded PDF quotations, invoices and receipts. Every figure comes from the
 * stored records; a document never states more than they show (an invoice
 * shows what is paid and outstanding; a receipt exists only for a completed
 * payment). Rendering never fetches remote resources.
 */
class DocumentService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AgencySettingsService $settings,
        private readonly DocumentNumbers $numbers,
        private readonly AuditLogger $audit,
    ) {}

    public function quotation(Quotation $quotation): Response
    {
        $booking = $quotation->booking;
        $quotation->loadMissing('items');

        return $this->render('quotation', "{$quotation->reference}.pdf", [
            'title' => $quotation->status === Quotation::DRAFT ? 'Quotation (draft)' : 'Quotation',
            'number' => $quotation->reference,
            'date' => ($quotation->sent_at ?? $quotation->created_at)->toDateString(),
            'booking' => $booking,
            'items' => $quotation->items->map(fn ($i) => ['description' => $i->description, 'quantity' => $i->quantity, 'unit_price' => $i->unit_price, 'amount' => $i->amount])->all(),
            'totals' => ['subtotal' => $quotation->subtotal, 'taxes' => $quotation->taxes, 'fees' => $quotation->fees, 'discount' => $quotation->discount, 'total' => $quotation->total],
            'currency' => $quotation->currency,
            'meta' => array_filter([
                'Valid until' => $quotation->valid_until?->toDateString(),
                'Status' => ucfirst($quotation->status),
            ]),
            'notes' => $quotation->notes,
            'terms' => $quotation->terms,
            'footnote' => 'This quotation is not a booking confirmation. Prices and availability are confirmed only when the booking is confirmed.',
        ]);
    }

    public function invoice(Booking $booking): Response
    {
        if ($booking->accepted_quotation_id === null || Money::toMinor($booking->total) <= 0 || in_array($booking->status, BookingStatus::QUOTABLE, true)) {
            throw ApiException::conflict('An invoice is available once a quotation has been accepted.', 'invoice_not_available');
        }
        if ($booking->invoice_number === null) {
            $agency = $this->context->require();
            $booking = DB::transaction(function () use ($booking, $agency) {
                $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
                if ($locked->invoice_number === null) {
                    $locked->forceFill(['invoice_number' => $this->numbers->next($agency, 'invoice', 'INV'), 'invoice_issued_at' => now()])->save();
                    $this->audit->log('invoice.issued', $locked, [], ['invoice_number' => $locked->invoice_number]);
                }

                return $locked;
            });
        }
        $quotation = Quotation::query()->with('items')->find($booking->accepted_quotation_id);
        $payments = $booking->payments()->where('status', Payment::SUCCEEDED)->orderBy('paid_at')->get();
        $settings = $this->settings->all($this->context->require());

        return $this->render('invoice', "{$booking->invoice_number}.pdf", [
            'title' => 'Invoice',
            'number' => $booking->invoice_number,
            'date' => $booking->invoice_issued_at->toDateString(),
            'booking' => $booking,
            'items' => $quotation?->items->map(fn ($i) => ['description' => $i->description, 'quantity' => $i->quantity, 'unit_price' => $i->unit_price, 'amount' => $i->amount])->all() ?? [],
            'totals' => ['subtotal' => $booking->subtotal, 'taxes' => $booking->taxes, 'fees' => $booking->fees, 'discount' => $booking->discount, 'total' => $booking->total],
            'currency' => $booking->currency,
            'meta' => array_filter(['Quotation' => $quotation?->reference, 'Payment status' => $this->paymentStatusLabel($booking->payment_status)]),
            'payments' => $payments->map(fn (Payment $p) => [
                'date' => $p->paid_at?->toDateString(), 'reference' => $p->receipt_number ?? $p->reference,
                'method' => $p->isManual() ? str_replace('_', ' ', (string) $p->method) : ucfirst($p->gateway), 'amount' => $p->amount,
            ])->all(),
            'paid' => $booking->amount_paid,
            'refunded' => Money::toMinor($booking->amount_refunded) > 0 ? $booking->amount_refunded : null,
            'outstanding' => $booking->outstanding(),
            'notes' => null,
            'terms' => $settings['payments']['invoice_terms'] ?? null,
            'bank' => Money::toMinor($booking->outstanding()) > 0 ? ($settings['payments']['bank_transfer_instructions'] ?? null) : null,
            'footnote' => $booking->status === BookingStatus::CONFIRMED || $booking->status === BookingStatus::COMPLETED ? null
                : 'This invoice is not a booking confirmation. The booking is confirmed only when the agency confirms it.',
        ]);
    }

    /**
     * The agency's confirmation of a booking, with the trip, travellers (names
     * only), itinerary, supplier references the agency recorded, and payments.
     * Only for confirmed or completed bookings.
     */
    public function confirmation(Booking $booking): Response
    {
        if (! $booking->hasConfirmation()) {
            throw ApiException::conflict('A confirmation is available once the agency has confirmed the booking.', 'confirmation_not_available');
        }
        $booking->loadMissing(['travellers', 'package.itinerary']);
        $references = array_values($booking->supplier_references ?? []);

        return $this->render('confirmation', "Confirmation-{$booking->reference}.pdf", [
            'title' => 'Booking confirmation',
            'number' => $booking->reference,
            'date' => ($booking->confirmed_at ?? $booking->updated_at)->toDateString(),
            'booking' => $booking,
            'items' => [],
            'totals' => ['total' => $booking->total],
            'currency' => $booking->currency,
            'meta' => array_filter([
                'Status' => BookingStatus::LABELS[$booking->status] ?? $booking->status,
                'Confirmed on' => $booking->confirmed_at?->setTimezone($this->context->require()->timezone ?: 'UTC')->format('j M Y'),
                'Invoice' => $booking->invoice_number,
            ]),
            'travellers' => $booking->travellers->map(fn ($t) => [
                'name' => trim(implode(' ', array_filter([$t->title, $t->first_name, $t->last_name]))),
                'type' => ucfirst((string) $t->traveller_type),
                'lead' => (bool) $t->is_lead,
            ])->all(),
            'itinerary' => $booking->package?->itinerary->map(fn ($d) => [
                'day' => $d->day_number, 'title' => $d->title, 'description' => $d->description, 'meals' => $d->meals, 'accommodation' => $d->accommodation,
            ])->all() ?? [],
            'supplierReferences' => $references,
            'paid' => $booking->amount_paid,
            'refunded' => Money::toMinor($booking->amount_refunded) > 0 ? $booking->amount_refunded : null,
            'outstanding' => $booking->outstanding(),
            'notes' => $booking->special_requests ? 'Your requests: '.$booking->special_requests : null,
            'terms' => null,
            'footnote' => $references === []
                ? 'Airline, hotel or other supplier references have not been added to this booking yet. Ask the agency if you need them.'
                : 'Supplier references are as recorded by the agency. For any change, contact the agency using the details above.',
        ]);
    }

    public function receipt(Payment $payment): Response
    {
        if ($payment->status !== Payment::SUCCEEDED || $payment->receipt_number === null) {
            throw ApiException::conflict('A receipt is only available for a completed payment.', 'receipt_not_available');
        }
        $booking = $payment->booking;
        $how = $payment->isManual()
            ? 'Recorded by the agency ('.str_replace('_', ' ', (string) $payment->method).($payment->external_reference ? ", ref. {$payment->external_reference}" : '').')'
            : ucfirst($payment->gateway).' ('.($payment->mode === 'live' ? 'verified with the gateway' : 'TEST MODE – no real money').')';

        return $this->render('receipt', "{$payment->receipt_number}.pdf", [
            'title' => $payment->mode === 'test' && ! $payment->isManual() ? 'Payment receipt (test mode)' : 'Payment receipt',
            'number' => $payment->receipt_number,
            'date' => ($payment->paid_at ?? $payment->created_at)->toDateString(),
            'booking' => $booking,
            'items' => [[
                'description' => 'Payment towards booking '.$booking->reference.($booking->package_title ? " – {$booking->package_title}" : '').' ('.$payment->purpose.')',
                'quantity' => 1, 'unit_price' => $payment->amount, 'amount' => $payment->amount,
            ]],
            'totals' => ['total' => $payment->amount],
            'currency' => $payment->currency,
            'meta' => array_filter([
                'Payment reference' => $payment->reference,
                'Paid with' => $how,
                'Refunded' => Money::toMinor($payment->refunded_amount) > 0 ? "{$payment->currency} ".number_format((float) $payment->refunded_amount, 2) : null,
                'Booking total' => "{$booking->currency} ".number_format((float) $booking->total, 2),
                'Outstanding after all payments' => "{$booking->currency} ".number_format((float) $booking->outstanding(), 2),
            ]),
            'notes' => null,
            'terms' => null,
            'footnote' => 'This receipt confirms a payment only. It is not a booking confirmation.',
        ]);
    }

    private function render(string $type, string $filename, array $data): Response
    {
        $agency = $this->context->require();
        $settings = $this->settings->all($agency);
        $color = $settings['branding']['primary_color'] ?? '#0F4C81';

        $pdf = Pdf::setOptions(['isRemoteEnabled' => false, 'isJavascriptEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->loadView('documents.document', $data + [
                'type' => $type,
                'agency' => $agency,
                'brandColor' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $color) ? $color : '#0F4C81',
                'logo' => $this->logoDataUri($settings['branding']['logo_url'] ?? null),
                'generatedAt' => now($agency->timezone ?: 'UTC'),
            ])->setPaper('a4');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]/', '', $filename).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Embeds an uploaded PNG/JPEG logo; remote or SVG logos are skipped rather than fetched. */
    private function logoDataUri(?string $url): ?string
    {
        if (! is_string($url) || ! str_starts_with($url, '/storage/')) {
            return null;
        }
        $path = substr($url, strlen('/storage/'));
        if (str_contains($path, '..') || ! preg_match('/\.(png|jpe?g)$/i', $path)) {
            return null;
        }
        $disk = Storage::disk(config('platform.media_disk', 'public'));
        if (! $disk->exists($path)) {
            return null;
        }
        $mime = str_ends_with(strtolower($path), '.png') ? 'image/png' : 'image/jpeg';

        return "data:{$mime};base64,".base64_encode($disk->get($path));
    }

    private function paymentStatusLabel(?string $status): string
    {
        return ['unpaid' => 'Unpaid', 'partially_paid' => 'Partly paid', 'paid' => 'Paid', 'overpaid' => 'Paid (overpaid)', 'partially_refunded' => 'Partly refunded', 'refunded' => 'Refunded'][$status] ?? (string) $status;
    }
}
