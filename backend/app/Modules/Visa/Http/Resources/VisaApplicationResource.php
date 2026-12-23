<?php

namespace App\Modules\Visa\Http\Resources;

use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Customers\Models\CustomerDocument;
use App\Modules\Visa\Models\VisaApplication;
use App\Modules\Visa\Models\VisaApplicationDocument;
use App\Modules\Visa\Models\VisaApplicationStatusHistory;
use App\Modules\Visa\Support\VisaCatalog;
use App\Modules\Visa\Support\VisaStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A visa application for staff or for the applicant. The passport number is
 * masked unless the viewer is the applicant or holds customers.view_sensitive.
 * Internal notes and staff names never reach the applicant.
 *
 * @mixin VisaApplication
 */
class VisaApplicationResource extends JsonResource
{
    private string $audience = 'customer';

    private bool $sensitive = false;

    public function for(string $audience, bool $sensitive = false): self
    {
        $this->audience = $audience;
        $this->sensitive = $sensitive;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $staff = $this->audience === 'staff';
        $service = $this->service_snapshot ?? [];
        $open = VisaStatus::isOpen($this->status);

        return [
            'reference' => $this->reference,
            'status' => $this->status,
            'status_label' => VisaStatus::LABELS[$this->status] ?? $this->status,
            'destination_country' => $this->destination_country,
            'visa_category' => $this->visa_category,
            'visa_category_label' => VisaCatalog::CATEGORIES[$this->visa_category] ?? $this->visa_category,
            'service' => $service + [
                // Current slug, if the service is still published, for linking back to it.
                'current_slug' => $this->relationLoaded('service') && $this->service && ! $this->service->trashed() ? $this->service->slug : null,
            ],
            'applicant' => [
                'first_name' => $this->first_name,
                'last_name' => $this->last_name,
                'gender' => $this->gender,
                'gender_label' => $this->gender ? (VisaCatalog::GENDERS[$this->gender] ?? $this->gender) : null,
                'email' => $this->email,
                'phone' => $this->phone,
                'home_address' => $this->home_address,
                'occupation' => $this->occupation,
                'employer' => $this->employer,
                'date_of_birth' => $this->date_of_birth?->toDateString(),
                'place_of_birth' => $this->place_of_birth,
                'marital_status' => $this->marital_status,
                'marital_status_label' => $this->marital_status ? (VisaCatalog::MARITAL_STATUSES[$this->marital_status] ?? $this->marital_status) : null,
                'nationality' => $this->nationality,
                /** Masked to the last 3 characters unless the caller is the customer or holds customers.view_sensitive. */
                'passport_number' => $this->sensitive ? $this->passport_number : $this->maskedPassport(),
                'passport_issuing_country' => $this->passport_issuing_country,
                'passport_issue_date' => $this->passport_issue_date?->toDateString(),
                'passport_expiry' => $this->passport_expiry?->toDateString(),
                'emergency_contact_name' => $this->emergency_contact_name,
                'emergency_contact_phone' => $this->emergency_contact_phone,
            ],
            'travel_date' => $this->travel_date?->toDateString(),
            'return_date' => $this->return_date?->toDateString(),
            'purpose' => $this->purpose,
            'accommodation' => $this->accommodation,
            'funding_source' => $this->funding_source,
            'funding_source_label' => $this->funding_source ? (VisaCatalog::FUNDING_SOURCES[$this->funding_source] ?? $this->funding_source) : null,
            'sponsor_details' => $this->sponsor_details,
            'previous_refusal' => $this->previous_refusal,
            'refusal_details' => $this->refusal_details,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'disclaimer' => VisaCatalog::DISCLAIMER,
            // Fees are paid through this booking (the same verified checkout as any booking).
            'fee_booking' => $this->whenLoaded('feeBooking', fn () => $this->feeBooking ? [
                'reference' => $this->feeBooking->reference,
                'status' => $this->feeBooking->status,
                'status_label' => BookingStatus::LABELS[$this->feeBooking->status] ?? $this->feeBooking->status,
                'payment_status' => $this->feeBooking->payment_status,
                'currency' => $this->feeBooking->currency,
                'total' => $this->feeBooking->total,
                'amount_paid' => $this->feeBooking->amount_paid,
                'outstanding' => $this->feeBooking->outstanding(),
            ] : null),
            'documents_count' => $this->documents_count ?? ($this->relationLoaded('documents') ? $this->documents->count() : null),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn (VisaApplicationDocument $d) => $this->document($d, $staff, $open))->all()),
            // Each requirement of the service (as applied for) and how far it is.
            'checklist' => $this->whenLoaded('documents', fn () => $this->checklist()),
            // Whether the customer's profile holds a passport photo / data page that can be copied in.
            'profile_documents' => $this->when(
                $this->relationLoaded('customer') && $this->customer?->relationLoaded('documents') && (! $staff || $this->sensitive),
                fn () => collect(CustomerDocument::TYPES)->mapWithKeys(fn (string $type) => [$type => $this->customer->documents->contains('type', $type)])->all(),
            ),
            'history' => $this->whenLoaded('history', fn () => $this->history->map(fn (VisaApplicationStatusHistory $h) => [
                'id' => $h->id,
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'to_label' => VisaStatus::LABELS[$h->to_status] ?? $h->to_status,
                'actor_type' => $h->actor_type,
                'actor_name' => $staff ? $h->actor?->name : null,
                'note' => $h->note,
                'created_at' => $h->created_at?->toIso8601String(),
            ])->all()),
            'can_upload' => $open,
            $this->mergeWhen(! $staff, fn () => [
                'can_withdraw' => in_array($this->status, VisaStatus::CUSTOMER_CANCELLABLE, true),
                'can_resubmit' => $this->status === VisaStatus::DOCUMENTS_REQUIRED,
            ]),
            $this->mergeWhen($staff, fn () => [
                'id' => $this->id,
                'next_statuses' => VisaStatus::TRANSITIONS[$this->status] ?? [],
                'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                    'id' => $this->customer->id, 'reference' => $this->customer->reference, 'full_name' => $this->customer->full_name,
                ] : null),
                'assigned_to' => $this->assigned_to,
                'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? ['id' => $this->assignee->id, 'name' => $this->assignee->name] : null),
                'internal_notes' => $this->internal_notes,
                'passport_visible' => $this->sensitive,
            ]),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function checklist(): array
    {
        $documents = $this->documents->groupBy('requirement');

        return collect($this->service_snapshot['requirements'] ?? [])->map(function (array $r) use ($documents) {
            $statuses = ($documents->get($r['label']) ?? collect())->pluck('status');
            $status = match (true) {
                $statuses->contains(VisaApplicationDocument::ACCEPTED) => 'accepted',
                $statuses->contains(VisaApplicationDocument::PENDING) => 'pending_review',
                $statuses->contains(VisaApplicationDocument::REJECTED) => 'rejected',
                default => 'missing',
            };

            return [
                'label' => $r['label'],
                'description' => $r['description'] ?? null,
                'required' => (bool) ($r['required'] ?? true),
                'kind' => VisaCatalog::requirementKind($r),
                'status' => $status,
                'documents_count' => $statuses->count(),
            ];
        })->values()->all();
    }

    private function document(VisaApplicationDocument $d, bool $staff, bool $open): array
    {
        return [
            'id' => $d->id,
            'requirement' => $d->requirement,
            'source' => $d->source,
            'original_name' => $d->original_name,
            'mime_type' => $d->mime_type,
            'size' => $d->size,
            'uploaded_by_type' => $d->uploaded_by_type,
            'uploaded_by_name' => $staff ? $d->uploader?->name : null,
            'status' => $d->status,
            'review_note' => $d->review_note,
            'reviewed_at' => $d->reviewed_at?->toIso8601String(),
            'reviewed_by_name' => $staff ? $d->reviewer?->name : null,
            'created_at' => $d->created_at?->toIso8601String(),
            'can_remove' => ! $staff && $open && $d->uploaded_by_type === 'customer' && $d->status === VisaApplicationDocument::PENDING,
        ];
    }
}
