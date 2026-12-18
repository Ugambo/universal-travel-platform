<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Tenancy\TenantContext;

/** Builds the "who am I" payload the SPA uses to render navigation. Not an authorization source. */
class SessionPayload
{
    public function __construct(private readonly AccessControl $access, private readonly TenantContext $context) {}

    public function for(User $user): array
    {
        $memberships = [];
        if ($user->isStaff()) {
            $memberships = $user->memberships()->with(['agency', 'role.permissions'])->get()
                ->filter(fn (AgencyMembership $m) => $m->isActive() && $m->agency !== null)
                ->map(fn (AgencyMembership $m) => [
                    'agency' => ['uuid' => $m->agency->uuid, 'name' => $m->agency->name, 'slug' => $m->agency->slug, 'status' => $m->agency->status],
                    'role' => ['key' => $m->role->key, 'name' => $m->role->name],
                    'permissions' => $m->role->permissionKeys(),
                ])->values()->all();
        }

        return [
            'user' => (new UserResource($user))->resolve(),
            'platform_permissions' => $this->access->platformPermissions($user),
            'memberships' => $memberships,
            'customer_agency' => $user->isCustomer() ? $user->customerAgency?->only(['uuid', 'name', 'slug']) : null,
        ];
    }
}
