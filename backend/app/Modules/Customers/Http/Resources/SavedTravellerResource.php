<?php

namespace App\Modules\Customers\Http\Resources;

use App\Modules\Customers\Models\Traveller;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A saved traveller. The passport number is masked (last three characters)
 * unless the staff member may see sensitive data.
 *
 * @mixin Traveller
 */
class SavedTravellerResource extends JsonResource
{
    private bool $sensitive = false;

    public function sensitive(bool $sensitive = true): static
    {
        $this->sensitive = $sensitive;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $passport = $this->passport_number;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'relationship' => $this->relationship,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'gender' => $this->gender,
            'nationality' => $this->nationality,
            'has_passport' => $passport !== null && $passport !== '',
            /** Masked to the last 3 characters unless the caller is the customer or holds customers.view_sensitive. */
            'passport_number' => $passport ? ($this->sensitive ? $passport : str_repeat('•', max(0, strlen($passport) - 3)).substr($passport, -3)) : null,
            'passport_expiry' => $this->passport_expiry?->toDateString(),
        ];
    }
}
