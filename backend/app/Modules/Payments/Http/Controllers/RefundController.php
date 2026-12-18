<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Http\Resources\RefundResource;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Services\RefundService;
use App\Support\Http\ApiException;
use App\Support\Query\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class RefundController extends Controller
{
    public function __construct(private readonly RefundService $refunds) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(['requested', 'processing', 'succeeded', 'failed', 'rejected'])]]);
        $query = Refund::query()->with(['booking', 'payment', 'requester', 'processor']);
        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        return RefundResource::collection(ListQuery::paginate($query, $request, searchable: ['reference'], sortable: ['created_at', 'amount']));
    }

    /** Fulfils a customer's refund request from one of the booking's payments. */
    public function approve(Request $request, Refund $refund): RefundResource
    {
        $data = $request->validate([
            'payment' => ['required', 'string', 'max:30'],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'note' => ['required', 'string', 'max:500'],
            'external_reference' => ['nullable', 'string', 'max:100'],
        ]);
        $payment = Payment::query()->where('reference', $data['payment'])->where('booking_id', $refund->booking_id)->first()
            ?? throw new ApiException('Choose a payment of this booking.', 'payment_not_found', 422);
        $result = $this->refunds->refund($payment, (string) $data['amount'], $data['note'], $request->user(), $refund,
            $payment->isManual() ? ($data['external_reference'] ?? null) : null);

        return new RefundResource($result->load(['booking', 'payment', 'requester', 'processor']));
    }

    public function reject(Request $request, Refund $refund): RefundResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        return new RefundResource($this->refunds->reject($refund, $data['note'], $request->user())->load(['booking', 'payment', 'requester', 'processor']));
    }

    public function refresh(Refund $refund): RefundResource
    {
        return new RefundResource($this->refunds->refresh($refund)->load(['booking', 'payment', 'requester', 'processor']));
    }
}
