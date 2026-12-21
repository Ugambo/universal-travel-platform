<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Http\Resources\BookingResource;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Payments\Http\Resources\PaymentResource;
use App\Modules\Payments\Http\Resources\RefundResource;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Services\RefundService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Agency-side payments: transaction history, manual records, verification, voids and refunds. */
class PaymentController extends Controller
{
    public const STATUSES = [Payment::PENDING, Payment::PROCESSING, Payment::SUCCEEDED, Payment::FAILED, Payment::CANCELLED, Payment::NEEDS_REVIEW, Payment::VOIDED];

    public function __construct(
        private readonly PaymentService $payments,
        private readonly RefundService $refunds,
        private readonly AccessControl $access,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'gateway' => ['nullable', Rule::in(['paystack', 'flutterwave', 'stripe', 'manual'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'booking' => ['nullable', 'string', 'max:30'],
        ]);
        $query = Payment::query()->with(['booking', 'customer', 'initiator'])->withRefundsInFlight();
        foreach (['status', 'gateway'] as $field) {
            if ($value = $filters[$field] ?? null) {
                $query->where($field, $value);
            }
        }
        if ($ref = $filters['booking'] ?? null) {
            $query->whereHas('booking', fn ($q) => $q->where('reference', $ref));
        }
        if ($from = $filters['from'] ?? null) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $filters['to'] ?? null) {
            $query->whereDate('created_at', '<=', $to);
        }

        return PaymentResource::collection(ListQuery::paginate($query, $request,
            searchable: ['reference', 'receipt_number', 'external_reference', 'gateway_transaction_id'],
            sortable: ['created_at', 'paid_at', 'amount'],
        ));
    }

    public function show(Payment $payment): PaymentResource
    {
        return new PaymentResource($payment->load(['booking', 'customer', 'initiator', 'refunds']));
    }

    /** Re-checks an open online payment with the gateway. */
    public function verify(Payment $payment): PaymentResource
    {
        return new PaymentResource($this->payments->verify($payment)->load(['booking', 'customer', 'initiator']));
    }

    public function void(Request $request, Payment $payment): PaymentResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return new PaymentResource($this->payments->void($payment, $data['reason'], $request->user())->load(['booking', 'initiator']));
    }

    public function refund(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'reason' => ['required', 'string', 'max:1000'],
            'external_reference' => [Rule::prohibitedIf(! $payment->isManual()), 'nullable', 'string', 'max:100'],
        ]);
        $refund = $this->refunds->refund($payment, (string) $data['amount'], $data['reason'], $request->user(), externalReference: $data['external_reference'] ?? null);

        return (new RefundResource($refund->load(['payment', 'booking'])))->response()->setStatusCode(201);
    }

    /** Records money received outside the platform. */
    public function record(Request $request, Booking $booking): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'method' => ['required', Rule::in(PaymentService::MANUAL_METHODS)],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $payment = $this->payments->recordManual($booking, $data, $request->user());

        return (new PaymentResource($payment->load(['booking', 'initiator'])))->response()->setStatusCode(201);
    }

    public function requestPayment(Request $request, Booking $booking): BookingResource
    {
        $data = $request->validate(['deposit_amount' => ['nullable', 'decimal:0,2', 'gte:0', 'max:9999999999']]);
        $booking = $this->payments->requestPayment($booking, isset($data['deposit_amount']) ? (string) $data['deposit_amount'] : null, $request->user());
        $booking->load(['customer', 'assignee', 'package', 'travellers', 'history.actor', 'quotations.items', 'payments.initiator', 'refunds.payment']);

        return (new BookingResource($booking))->for('staff', $this->access->agencyCan($request->user(), $this->context->require(), 'customers.view_sensitive'));
    }
}
