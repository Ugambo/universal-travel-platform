<?php

namespace App\Modules\Agencies\Http\Resources;

use App\Modules\Agencies\Models\Agency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Administrative view of an agency (staff of the agency / platform admins only).
 *
 * @mixin Agency
 */
class AgencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'slug' => $this->slug,
            'name' => $this->name,
            'legal_name' => $this->legal_name,
            'registration_number' => $this->registration_number,
            'status' => $this->status,
            'country_code' => $this->country_code,
            'default_currency' => $this->default_currency,
            'timezone' => $this->timezone,
            'locale' => $this->locale,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'address_line1' => $this->address_line1,
            'address_line2' => $this->address_line2,
            'city' => $this->city,
            'state' => $this->state,
            'postal_code' => $this->postal_code,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'suspension_reason' => $this->suspension_reason,
            'require_two_factor' => (bool) $this->require_two_factor,
            'primary_domain' => $this->whenLoaded('primaryDomain', fn () => $this->primaryDomain?->domain),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
