<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Http\Controllers\CustomerBookingController;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Http\Resources\PaymentResource;
use App\Modules\Payments\Http\Resources\RefundResource;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Services\RefundService;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Customer portal payments. The browser only chooses what to pay (purpose) and
 * where (gateway); the amount comes from the booking, and the outcome only from
 * the gateway's API.
 */
class CustomerPaymentController extends Controller
{
    public function __construct(
        private readonly CustomerBookingController $bookings,
        private readonly PaymentService $payments,
        private readonly RefundService $refunds,
    ) {}

    public function options(Request $request, string $reference): JsonResponse
    {
        return response()->json(['data' => $this->payments->checkoutOptions($this->bookings->find($request, $reference))]);
    }

    public function store(Request $request, string $reference): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['required', Rule::in(['full', 'deposit', 'balance'])],
            'gateway' => ['required', Rule::in(GatewayRegistry::keys())],
        ]);
        $payment = $this->payments->initiate($this->bookings->find($request, $reference), $data['purpose'], $data['gateway'], $request->user(), 'customer');

        return response()->json(['data' => [
            'reference' => $payment->reference,
            'checkout_url' => $payment->checkout_url,
        ]], 201);
    }

    /** Called when the customer returns from the gateway: the server asks the gateway what happened. */
    public function verify(Request $request, string $reference, string $payment): JsonResponse
    {
        $booking = $this->bookings->find($request, $reference);
        $record = Payment::query()->where('booking_id', $booking->getKey())->where('reference', $payment)->first()
            ?? throw ApiException::notFound('Payment not found.');
        $record = $this->payments->verify($record);

        return response()->json(['data' => [
            'payment' => (new PaymentResource($record))->for('customer')->resolve($request),
            'booking' => $this->bookings->present($booking->refresh())->resolve($request),
        ]]);
    }

    public function requestRefund(Request $request, string $reference): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['nullable', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $refund = $this->refunds->requestByCustomer($this->bookings->find($request, $reference),
            isset($data['amount']) ? (string) $data['amount'] : null, $data['reason'], $request->user());

        return (new RefundResource($refund))->for('customer')->response()->setStatusCode(201);
    }
}
