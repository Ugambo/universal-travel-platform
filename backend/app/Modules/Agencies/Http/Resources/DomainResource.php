<?php

namespace App\Modules\Agencies\Http\Resources;

use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Agencies\Services\DomainService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AgencyDomain */
class DomainResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'domain' => $this->domain,
            'type' => $this->type,
            'is_primary' => $this->is_primary,
            'verified' => $this->isVerified(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'last_checked_at' => $this->last_checked_at?->toIso8601String(),
            'last_check_error' => $this->last_check_error,
            'verification' => $this->isVerified() || $this->type !== 'custom' ? null : app(DomainService::class)->verificationRecord($this->resource),
        ];
    }
}
