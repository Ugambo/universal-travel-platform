<?php

namespace App\Modules\Visa\Http\Resources;

use App\Modules\Visa\Models\VisaService;
use App\Modules\Visa\Support\VisaCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VisaService */
class VisaServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $staff = $request->is('api/v1/agency/*');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'country_code' => $this->country_code,
            'visa_category' => $this->visa_category,
            'visa_category_label' => VisaCatalog::CATEGORIES[$this->visa_category] ?? $this->visa_category,
            'short_description' => $this->short_description,
            'description' => $this->description,
            // Each with its kind; older requirements without one are recognised by their wording.
            'requirements' => array_map(fn (array $r) => ['kind' => VisaCatalog::requirementKind($r)] + $r, array_values($this->requirements ?? [])),
            'processing_time' => $this->processing_time,
            'validity' => $this->validity,
            'entry_type' => $this->entry_type,
            'entry_type_label' => $this->entry_type ? (VisaCatalog::ENTRY_TYPES[$this->entry_type] ?? $this->entry_type) : null,
            'max_stay' => $this->max_stay,
            'passport_validity_months' => $this->passport_validity_months,
            'service_fee' => $this->service_fee,
            'government_fee' => $this->government_fee,
            'currency' => $this->currency,
            'important_notes' => $this->important_notes,
            'is_featured' => $this->is_featured,
            'disclaimer' => VisaCatalog::DISCLAIMER,
            $this->mergeWhen($staff, fn () => [
                'status' => $this->status,
                'sort_order' => $this->sort_order,
                'applications_count' => $this->applications_count ?? null,
                'created_at' => $this->created_at?->toIso8601String(),
                'updated_at' => $this->updated_at?->toIso8601String(),
            ]),
        ];
    }
}
