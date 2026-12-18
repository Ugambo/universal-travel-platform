<?php

namespace App\Modules\Payments\Http\Resources;

use App\Modules\Payments\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Refund
 */
class RefundResource extends JsonResource
{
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
            'id' => $this->id,
            'reference' => $this->reference,
            'booking_reference' => $this->whenLoaded('booking', fn () => $this->booking?->reference),
            'payment_reference' => $this->whenLoaded('payment', fn () => $this->payment?->reference),
            'currency' => $this->currency,
            'amount' => $this->amount,
            'status' => $this->status,
            'reason' => $this->reason,
            'requested_via' => $this->requested_via,
            'decision_note' => $this->decision_note,
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            $this->mergeWhen($staff, fn () => [
                'payment_id' => $this->payment_id,
                'gateway_refund_id' => $this->gateway_refund_id,
                'gateway_status' => $this->gateway_status,
                'external_reference' => $this->external_reference,
                'failure_reason' => $this->failure_reason,
                'requested_by' => $this->whenLoaded('requester', fn () => $this->requester?->name),
                'processed_by' => $this->whenLoaded('processor', fn () => $this->processor?->name),
                'processed_at' => $this->processed_at?->toIso8601String(),
                'last_checked_at' => $this->last_checked_at?->toIso8601String(),
            ]),
        ];
    }
}
