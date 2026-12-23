<?php

namespace App\Modules\Customers\Http\Resources;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerDocument;
use App\Modules\Identity\Services\AvatarService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Customer */
class CustomerResource extends JsonResource
{
    private bool $withSensitive = false;

    public function withSensitive(bool $value = true): static
    {
        $this->withSensitive = $value;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $passport = $this->passport_number;

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'country_code' => $this->country_code,
            'city' => $this->city,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'nationality' => $this->nationality,
            'has_portal_account' => $this->user_id !== null,
            /** Masked to the last 3 characters unless the caller is the customer or holds customers.view_sensitive. */
            'passport_number' => $this->withSensitive ? $passport : ($passport ? '••••'.substr($passport, -3) : null),
            'passport_expiry' => $this->passport_expiry?->toDateString(),
            /** National Identification Number, never verified with NIMC. Masked like the passport number. */
            'nin' => $this->withSensitive ? $this->nin : ($this->nin ? '••••'.substr((string) $this->nin, -3) : null),
            'avatar_url' => $this->relationLoaded('user') && $this->user?->avatar_path ? AvatarService::url($this->user, "/api/v1/agency/customers/{$this->id}/avatar") : null,
            /**
             * Which identity documents are on file (never the files themselves). Present only when loaded.
             * Opening a file needs the customer's own session or customers.view_sensitive.
             */
            'documents' => $this->whenLoaded('documents', fn () => collect(CustomerDocument::TYPES)->mapWithKeys(function (string $type) {
                $doc = $this->documents->firstWhere('type', $type);

                return [$type => $doc ? [
                    'mime_type' => $doc->mime_type,
                    'size' => $doc->size,
                    'uploaded_by' => $doc->uploaded_by_type,
                    'uploaded_at' => $doc->updated_at?->toIso8601String(),
                    'version' => substr(hash('sha256', $doc->path), 0, 12),
                ] : null];
            })->all()),
            'source' => $this->source,
            'status' => $this->status,
            'notes' => $this->notes,
            'marketing_opt_in' => $this->marketing_opt_in,
            // Consent to booking updates by SMS / WhatsApp: set by the customer only.
            'text_updates' => (bool) $this->text_updates,
            'locale' => $this->locale,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
