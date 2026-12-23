<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Identity\Models\Role;
use App\Modules\Platform\Services\SubscriptionService;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StaffService
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly AccessControl $access,
        private readonly PasswordResetService $passwords,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{name: string, email: string, role_id: int, job_title?: ?string} $data */
    public function invite(Agency $agency, User $actor, array $data): AgencyMembership
    {
        $role = $this->assignableRole($agency, $actor, (int) $data['role_id']);
        $email = Str::lower(trim($data['email']));

        [$membership, $isNewUser] = DB::transaction(function () use ($agency, $data, $role, $email) {
            $this->subscriptions->assertCanAddStaff($agency);

            $user = User::query()->whereNull('agency_id')->where('email', $email)->lockForUpdate()->first();
            $isNewUser = $user === null;
            if ($user && ! $user->isStaff()) {
                throw ApiException::conflict('This e-mail belongs to a platform administrator account.', 'not_staff_account');
            }
            if ($user && AgencyMembership::query()->where('agency_id', $agency->getKey())->where('user_id', $user->getKey())->exists()) {
                throw ApiException::conflict('This person is already a member of the agency.', 'already_member');
            }
            if (! $user) {
                $user = new User(['name' => $data['name'], 'email' => $email, 'password' => Str::random(64)]);
                $user->type = User::TYPE_STAFF;
                $user->status = User::STATUS_ACTIVE;
                $user->save();
            }

            $membership = AgencyMembership::query()->create([
                'agency_id' => $agency->getKey(),
                'user_id' => $user->getKey(),
                'role_id' => $role->getKey(),
                'status' => AgencyMembership::STATUS_ACTIVE,
                'job_title' => $data['job_title'] ?? null,
                'joined_at' => now(),
            ]);

            return [$membership, $isNewUser];
        });

        $this->audit->log('staff.invited', $membership, [], ['email' => $email, 'role' => $role->key], agencyId: $agency->getKey());
        if ($isNewUser) {
            $this->passwords->sendInvitation($membership->user, $agency);
        }

        return $membership->load(['user', 'role']);
    }

    /** @param array{role_id?: int, status?: string, job_title?: ?string} $data */
    public function update(Agency $agency, User $actor, AgencyMembership $membership, array $data): AgencyMembership
    {
        $this->assertBelongs($agency, $membership);
        if ($membership->user_id === $actor->getKey()) {
            throw ApiException::forbidden('You cannot change your own role or status.', 'self_modification');
        }
        $this->assertCanManage($agency, $actor, $membership->role);

        if (isset($data['role_id'])) {
            $role = $this->assignableRole($agency, $actor, (int) $data['role_id']);
            if ($membership->role->key === 'agency_owner' && $role->key !== 'agency_owner') {
                $this->assertNotLastOwner($agency, $membership);
            }
            $membership->role_id = $role->getKey();
        }
        if (isset($data['status'])) {
            if ($data['status'] === AgencyMembership::STATUS_DISABLED && $membership->role->key === 'agency_owner') {
                $this->assertNotLastOwner($agency, $membership);
            }
            if ($data['status'] === AgencyMembership::STATUS_ACTIVE && $membership->status === AgencyMembership::STATUS_DISABLED) {
                $this->subscriptions->assertCanAddStaff($agency);
            }
            $membership->status = $data['status'];
        }
        if (array_key_exists('job_title', $data)) {
            $membership->job_title = $data['job_title'];
        }
        $membership->save();
        $this->audit->logChanges('staff.updated', $membership);

        return $membership->load(['user', 'role']);
    }

    public function remove(Agency $agency, User $actor, AgencyMembership $membership): void
    {
        $this->assertBelongs($agency, $membership);
        if ($membership->user_id === $actor->getKey()) {
            throw ApiException::forbidden('You cannot remove yourself.', 'self_modification');
        }
        $this->assertCanManage($agency, $actor, $membership->role);
        if ($membership->role->key === 'agency_owner') {
            $this->assertNotLastOwner($agency, $membership);
        }
        $membership->delete();
        $this->audit->log('staff.removed', $membership, ['user_id' => $membership->user_id], agencyId: $agency->getKey());
    }

    /** A role is assignable only if it belongs to this agency (or is a system agency role) and grants nothing the actor lacks. */
    public function assignableRole(Agency $agency, User $actor, int $roleId): Role
    {
        $role = Role::query()->assignableInAgency($agency->getKey())->with('permissions')->find($roleId)
            ?? throw ApiException::notFound('Role not found.');
        $this->assertCanManage($agency, $actor, $role);

        return $role;
    }

    /**
     * Turns off two-step sign-in for a member who lost their phone and recovery codes.
     * A staff account can belong to several agencies, so one agency may only reset it when
     * the person works for no other agency; otherwise a platform administrator does it.
     */
    public function resetTwoFactor(Agency $agency, User $actor, AgencyMembership $membership): void
    {
        $this->assertBelongs($agency, $membership);
        if ($membership->user_id === $actor->getKey()) {
            throw ApiException::forbidden('Use My account to change your own two-step sign-in.', 'self_modification');
        }
        $this->assertCanManage($agency, $actor, $membership->role);
        $user = $membership->user;
        if (! $user->hasTwoFactorEnabled()) {
            throw new ApiException('Two-step sign-in is already off for this person.', 'two_factor_not_enabled', 409);
        }
        $elsewhere = AgencyMembership::query()->where('user_id', $user->getKey())->where('agency_id', '!=', $agency->getKey())->exists();
        if ($elsewhere) {
            throw ApiException::forbidden('This person also works for another agency. Ask platform support to reset their two-step sign-in.', 'shared_account');
        }
        app(TwoFactorService::class)->disable($user, $actor, 'reset by agency staff manager');
    }

    private function assertCanManage(Agency $agency, User $actor, Role $role): void
    {
        $missing = array_diff($role->loadMissing('permissions')->permissionKeys(), $this->access->agencyPermissions($actor, $agency));
        if ($missing !== []) {
            throw ApiException::forbidden('You cannot manage a role with more permissions than your own.', 'privilege_escalation');
        }
    }

    private function assertBelongs(Agency $agency, AgencyMembership $membership): void
    {
        if ((int) $membership->agency_id !== $agency->getKey()) {
            throw ApiException::notFound();
        }
    }

    private function assertNotLastOwner(Agency $agency, AgencyMembership $membership): void
    {
        $owners = AgencyMembership::query()->where('agency_id', $agency->getKey())
            ->where('status', AgencyMembership::STATUS_ACTIVE)
            ->whereHas('role', fn ($q) => $q->where('key', 'agency_owner'))
            ->count();
        if ($owners <= 1) {
            throw ApiException::conflict('An agency must keep at least one active owner.', 'last_owner');
        }
    }
}
