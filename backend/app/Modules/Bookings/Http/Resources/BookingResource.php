<?php

namespace App\Modules\Bookings\Http\Resources;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingTraveller;
use App\Modules\Bookings\Models\Quotation;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Payments\Http\Resources\PaymentResource;
use App\Modules\Payments\Http\Resources\RefundResource;
use App\Modules\Payments\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One booking shape for two audiences. "staff" adds internal fields; "customer"
 * (portal) never includes internal notes, assignment, staff names or draft
 * quotations. Passport numbers are masked unless explicitly allowed.
 *
 * @mixin Booking
 */
class BookingResource extends JsonResource
{
    private string $audience = 'staff';

    private bool $sensitive = false;

    public function for(string $audience, bool $sensitive = false): static
    {
        $this->audience = $audience;
        $this->sensitive = $sensitive;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $staff = $this->audience === 'staff';

        return [
            'reference' => $this->reference,
            'id' => $this->when($staff, $this->id),
            'status' => $this->status,
            'status_label' => BookingStatus::LABELS[$this->status] ?? $this->status,
            'payment_status' => $this->payment_status,
            'service_key' => $this->service_key,
            'package_title' => $this->package_title,
            'package_slug' => $this->whenLoaded('package', fn () => $this->package?->slug),
            'package_id' => $this->when($staff, $this->package_id),
            'destination_text' => $this->destination_text,
            'travel_date' => $this->travel_date?->toDateString(),
            'return_date' => $this->return_date?->toDateString(),
            'adults' => $this->adults,
            'children' => $this->children,
            'infants' => $this->infants,
            'special_requests' => $this->special_requests,
            'service_details' => $this->service_details,
            'currency' => $this->currency,
            'subtotal' => $this->subtotal,
            'taxes' => $this->taxes,
            'fees' => $this->fees,
            'discount' => $this->discount,
            'total' => $this->total,
            'amount_paid' => $this->amount_paid,
            'amount_refunded' => $this->amount_refunded,
            'outstanding' => $this->outstanding(),
            'deposit_amount' => $this->deposit_amount,
            'deposit_met' => $this->resource->depositMet(),
            'invoice_number' => $this->invoice_number,
            'contact_name' => $this->contact_name,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'can_edit_travellers' => in_array($this->status, BookingStatus::EDITABLE, true),
            // Customers see supplier references once the agency has confirmed the booking.
            'supplier_references' => $staff || $this->resource->hasConfirmation() ? array_values($this->supplier_references ?? []) : [],
            'has_confirmation' => $this->resource->hasConfirmation(),
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            $this->mergeWhen($staff, fn () => [
                'source' => $this->source,
                'internal_notes' => $this->internal_notes,
                'accepted_quotation_id' => $this->accepted_quotation_id,
                'allowed_transitions' => $this->resource->manualTargets(),
                'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                    'id' => $this->customer->id, 'reference' => $this->customer->reference, 'full_name' => $this->customer->full_name,
                    'email' => $this->customer->email, 'phone' => $this->customer->phone, 'has_portal_account' => $this->customer->user_id !== null,
                ] : null),
                'assigned_to' => $this->assigned_to,
                'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? ['id' => $this->assignee->id, 'name' => $this->assignee->name] : null),
            ]),

            'travellers' => $this->whenLoaded('travellers', fn () => $this->travellers->map(fn (BookingTraveller $t) => [
                'id' => $t->id,
                'traveller_type' => $t->traveller_type,
                'title' => $t->title,
                'first_name' => $t->first_name,
                'last_name' => $t->last_name,
                'date_of_birth' => $t->date_of_birth?->toDateString(),
                'gender' => $t->gender,
                'nationality' => $t->nationality,
                /** Masked to the last 3 characters, also for the customer, unless the caller is staff holding customers.view_sensitive. */
                'passport_number' => $this->sensitive ? $t->passport_number : $t->maskedPassport(),
                'passport_expiry' => $t->passport_expiry?->toDateString(),
                'is_lead' => $t->is_lead,
            ])->values()),

            'history' => $this->whenLoaded('history', fn () => $this->history->map(fn ($h) => $staff ? [
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'actor_type' => $h->actor_type,
                'actor' => $h->actor?->name,
                'note' => $h->note,
                'created_at' => $h->created_at?->toIso8601String(),
            ] : [
                'to_status' => $h->to_status,
                'created_at' => $h->created_at?->toIso8601String(),
            ])->values()),

            'payments' => $this->whenLoaded('payments', fn () => $this->payments
                ->filter(fn ($p) => $staff || ! in_array($p->status, [Payment::PENDING, Payment::CANCELLED], true))
                ->map(fn ($p) => (new PaymentResource($p))->for($this->audience)->resolve($request))->values()),
            'refunds' => $this->whenLoaded('refunds', fn () => $this->refunds->map(fn ($r) => (new RefundResource($r))->for($this->audience)->resolve($request))->values()),

            'quotations' => $this->whenLoaded('quotations', fn () => QuotationResource::collection(
                $staff ? $this->quotations : $this->quotations->where('status', '!=', Quotation::DRAFT)->values()
            )),
        ];
    }
}
