<?php

namespace App\Modules\Bookings\Http\Resources;

use App\Modules\Bookings\Models\Quotation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Quotation */
class QuotationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'version' => $this->version,
            'status' => $this->status,
            'is_expired' => $this->status === Quotation::SENT && $this->isExpired(),
            'currency' => $this->currency,
            'subtotal' => $this->subtotal,
            'taxes' => $this->taxes,
            'fees' => $this->fees,
            'discount' => $this->discount,
            'total' => $this->total,
            'valid_until' => $this->valid_until?->toDateString(),
            'notes' => $this->notes,
            'terms' => $this->terms,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'responded_at' => $this->responded_at?->toIso8601String(),
            'response_note' => $this->response_note,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => $i->only(['id', 'description', 'quantity', 'unit_price', 'amount']))->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
