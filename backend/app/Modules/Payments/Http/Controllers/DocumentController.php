<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Http\Controllers\CustomerBookingController;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\Quotation;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Services\DocumentService;
use App\Support\Http\ApiException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** PDF downloads for staff (route-bound, agency-scoped) and for the booking's own customer. */
class DocumentController extends Controller
{
    public function __construct(private readonly DocumentService $documents, private readonly CustomerBookingController $customerBookings) {}

    public function staffQuotation(Quotation $quotation): Response
    {
        return $this->documents->quotation($quotation);
    }

    public function staffInvoice(Booking $booking): Response
    {
        return $this->documents->invoice($booking);
    }

    public function staffConfirmation(Booking $booking): Response
    {
        return $this->documents->confirmation($booking);
    }

    public function customerConfirmation(Request $request, string $reference): Response
    {
        return $this->documents->confirmation($this->customerBookings->find($request, $reference));
    }

    public function staffReceipt(Payment $payment): Response
    {
        return $this->documents->receipt($payment);
    }

    public function customerQuotation(Request $request, string $reference, int $quotation): Response
    {
        $booking = $this->customerBookings->find($request, $reference);
        $q = Quotation::query()->where('booking_id', $booking->getKey())->whereKey($quotation)->where('status', '!=', Quotation::DRAFT)->first()
            ?? throw ApiException::notFound('Quotation not found.');

        return $this->documents->quotation($q);
    }

    public function customerInvoice(Request $request, string $reference): Response
    {
        return $this->documents->invoice($this->customerBookings->find($request, $reference));
    }

    public function customerReceipt(Request $request, string $reference, string $payment): Response
    {
        $booking = $this->customerBookings->find($request, $reference);
        $p = Payment::query()->where('booking_id', $booking->getKey())->where('reference', $payment)->first()
            ?? throw ApiException::notFound('Payment not found.');

        return $this->documents->receipt($p);
    }
}
