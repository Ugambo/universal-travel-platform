<?php

namespace App\Modules\Insurance\Http\Resources;

use App\Modules\Insurance\Models\InsurancePlan;
use App\Modules\Insurance\Support\InsuranceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InsurancePlan */
class InsurancePlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $staff = $request->is('api/v1/agency/*');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'insurer_name' => $this->insurer_name,
            'plan_type' => $this->plan_type,
            'plan_type_label' => InsuranceCatalog::PLAN_TYPES[$this->plan_type] ?? $this->plan_type,
            'regions' => $this->regions ?? [],
            'summary' => $this->summary,
            'description' => $this->description,
            'benefits' => array_values($this->benefits ?? []),
            'excess' => $this->excess,
            'exclusions' => $this->exclusions,
            'max_trip_days' => $this->max_trip_days,
            'min_age' => $this->min_age,
            'max_age' => $this->max_age,
            'price' => $this->price,
            'price_basis' => $this->price_basis,
            'price_basis_label' => InsuranceCatalog::PRICE_BASIS[$this->price_basis] ?? $this->price_basis,
            'currency' => $this->currency,
            'policy_wording_url' => $this->policy_wording_url,
            'is_featured' => $this->is_featured,
            $this->mergeWhen($staff, fn () => [
                'status' => $this->status,
                'sort_order' => $this->sort_order,
                'created_at' => $this->created_at?->toIso8601String(),
                'updated_at' => $this->updated_at?->toIso8601String(),
            ]),
        ];
    }
}
