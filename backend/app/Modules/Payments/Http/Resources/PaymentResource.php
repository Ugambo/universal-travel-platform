<?php

namespace App\Modules\Payments\Http\Resources;

use App\Modules\Bookings\Support\Money;
use App\Modules\Payments\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    public const GATEWAY_LABELS = ['paystack' => 'Paystack', 'flutterwave' => 'Flutterwave', 'stripe' => 'Stripe', 'manual' => 'Recorded by the agency'];

    private string $audience = 'staff';

    public function for(string $audience): static
    {
        $this->audience = $audience;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $staff = $this->audience === 'staff';

        return [
            'reference' => $this->reference,
            'booking_reference' => $this->whenLoaded('booking', fn () => $this->booking?->reference),
            'gateway' => $this->gateway,
            'gateway_label' => self::GATEWAY_LABELS[$this->gateway] ?? $this->gateway,
            'method' => $this->method,
            'purpose' => $this->purpose,
            'currency' => $this->currency,
            'amount' => $this->amount,
            'refunded_amount' => $this->refunded_amount,
            'status' => $this->status,
            'receipt_number' => $this->receipt_number,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            $this->mergeWhen($staff, fn () => [
                'mode' => $this->mode,
                'gateway_transaction_id' => $this->gateway_transaction_id,
                'gateway_status' => $this->gateway_status,
                'gateway_message' => $this->gateway_message,
                'external_reference' => $this->external_reference,
                'note' => $this->note,
                'failure_reason' => $this->failure_reason,
                'actor_type' => $this->actor_type,
                'initiated_by' => $this->whenLoaded('initiator', fn () => $this->initiator?->name),
                'verified_at' => $this->verified_at?->toIso8601String(),
                'last_checked_at' => $this->last_checked_at?->toIso8601String(),
                'voided_at' => $this->voided_at?->toIso8601String(),
                'void_reason' => $this->void_reason,
                'refundable' => $this->status === Payment::SUCCEEDED ? Money::format($this->resource->refundableMinor()) : '0.00',
                'customer' => $this->whenLoaded('customer', fn () => $this->customer ? ['id' => $this->customer->id, 'full_name' => $this->customer->full_name] : null),
            ]),
        ];
    }
}
