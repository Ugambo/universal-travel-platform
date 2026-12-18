<?php

namespace App\Modules\Agencies\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Services\AuditLogger;
use App\Support\Http\ApiException;

class AgencyLifecycleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function verify(Agency $agency): Agency
    {
        if ($agency->isSuspended()) {
            throw ApiException::conflict('Reactivate the agency instead of verifying it.', 'agency_suspended');
        }
        $old = $agency->status;
        $agency->forceFill(['status' => Agency::STATUS_ACTIVE, 'verified_at' => $agency->verified_at ?? now()])->save();
        $this->audit->log('agency.verified', $agency, ['status' => $old], ['status' => $agency->status], agencyId: $agency->getKey());

        return $agency;
    }

    public function suspend(Agency $agency, string $reason): Agency
    {
        $old = $agency->status;
        $agency->forceFill(['status' => Agency::STATUS_SUSPENDED, 'suspended_at' => now(), 'suspension_reason' => $reason])->save();
        $this->audit->log('agency.suspended', $agency, ['status' => $old], ['status' => $agency->status, 'reason' => $reason], agencyId: $agency->getKey());

        return $agency;
    }

    public function reactivate(Agency $agency): Agency
    {
        $agency->forceFill([
            'status' => $agency->verified_at ? Agency::STATUS_ACTIVE : Agency::STATUS_PENDING,
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();
        $this->audit->log('agency.reactivated', $agency, ['status' => Agency::STATUS_SUSPENDED], ['status' => $agency->status], agencyId: $agency->getKey());

        return $agency;
    }
}
