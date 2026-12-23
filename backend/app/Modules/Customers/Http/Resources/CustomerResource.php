<?php

namespace App\Modules\Customers\Http\Resources;

use App\Modules\Customers\Models\Customer;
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
