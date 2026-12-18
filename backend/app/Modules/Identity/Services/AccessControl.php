<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Identity\Models\AgencyMembership;

/**
 * Central permission checks. Agency permissions come ONLY from an active
 * membership of that agency; platform permissions only from the platform role.
 * Agency owners therefore never gain platform permissions and vice versa.
 */
class AccessControl
{
    /** @var array<string, list<string>> */
    private array $cache = [];

    /** @return list<string> */
    public function platformPermissions(User $user): array
    {
        if (! $user->isPlatformUser() || ! $user->isActive() || $user->platform_role_id === null) {
            return [];
        }

        return $this->cache['p:'.$user->getKey()] ??= $user->platformRole()->with('permissions')->first()?->permissionKeys() ?? [];
    }

    public function platformCan(User $user, string $permission): bool
    {
        return in_array($permission, $this->platformPermissions($user), true);
    }

    public function activeMembership(User $user, Agency $agency): ?AgencyMembership
    {
        if (! $user->isStaff() || ! $user->isActive()) {
            return null;
        }

        $membership = $user->membershipFor($agency);

        return $membership?->isActive() ? $membership : null;
    }

    /** @return list<string> */
    public function agencyPermissions(User $user, Agency $agency): array
    {
        return $this->cache['a:'.$user->getKey().':'.$agency->getKey()] ??= $this->activeMembership($user, $agency)?->role?->permissionKeys() ?? [];
    }

    public function agencyCan(User $user, Agency $agency, string $permission): bool
    {
        return in_array($permission, $this->agencyPermissions($user, $agency), true);
    }

    public function flush(): void
    {
        $this->cache = [];
    }
}
