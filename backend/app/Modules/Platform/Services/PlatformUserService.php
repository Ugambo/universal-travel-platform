<?php

namespace App\Modules\Platform\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Identity\Services\PasswordResetService;
use App\Modules\Platform\Support\PlatformSettings;
use App\Support\Http\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Platform administrators: invitation, role and status, with guards against lock-out and privilege escalation. */
class PlatformUserService
{
    public const SUPER_ADMIN = 'platform_super_admin';

    public function __construct(
        private readonly AccessControl $access,
        private readonly PasswordResetService $passwords,
        private readonly AuditLogger $audit,
    ) {}

    /** @return Collection<int, Role> */
    public function roles()
    {
        return Role::query()->whereNull('agency_id')->where('scope', 'platform')->with('permissions')->orderBy('id')->get();
    }

    /** @param array{name: string, email: string, role: string} $data */
    public function invite(User $actor, array $data): User
    {
        $role = $this->assignableRole($actor, $data['role']);
        $email = Str::lower(trim($data['email']));

        $user = DB::transaction(function () use ($data, $role, $email) {
            // Staff and platform accounts share one e-mail namespace (customers belong to an agency).
            if (User::query()->whereNull('agency_id')->where('email', $email)->lockForUpdate()->exists()) {
                throw ApiException::conflict('An account with this e-mail already exists.', 'email_taken');
            }
            $user = new User(['name' => $data['name'], 'email' => $email, 'password' => Str::random(64)]);
            $user->type = User::TYPE_PLATFORM;
            $user->status = User::STATUS_ACTIVE;
            $user->platform_role_id = $role->getKey();
            $user->save();

            return $user;
        });

        $this->audit->log('platform.user.invited', $user, [], ['email' => $email, 'role' => $role->key], userId: $actor->getKey());
        $this->passwords->sendPlatformInvitation($user, PlatformSettings::name());

        return $user->load('platformRole');
    }

    /** @param array{role?: string, status?: string, name?: string} $data */
    public function update(User $actor, User $user, array $data): User
    {
        $this->assertPlatformUser($user);
        if ($user->is($actor) && (isset($data['role']) || isset($data['status']))) {
            throw ApiException::forbidden('You cannot change your own role or status.', 'self_modification');
        }
        $this->assertCanManage($actor, $user->platformRole);

        return DB::transaction(function () use ($actor, $user, $data) {
            $before = ['role' => $user->platformRole?->key, 'status' => $user->status, 'name' => $user->name];
            $losingSuper = $user->platformRole?->key === self::SUPER_ADMIN && $user->status === User::STATUS_ACTIVE
                && ((isset($data['role']) && $data['role'] !== self::SUPER_ADMIN) || (isset($data['status']) && $data['status'] !== User::STATUS_ACTIVE));
            if ($losingSuper) {
                $others = User::query()->where('type', User::TYPE_PLATFORM)->where('status', User::STATUS_ACTIVE)
                    ->where('platform_role_id', $user->platform_role_id)->whereKeyNot($user->getKey())->lockForUpdate()->count();
                if ($others === 0) {
                    throw ApiException::conflict('The platform needs at least one active super administrator.', 'last_super_admin');
                }
            }
            if (isset($data['role'])) {
                $user->platform_role_id = $this->assignableRole($actor, $data['role'])->getKey();
            }
            if (isset($data['status'])) {
                $user->status = $data['status'];
            }
            if (isset($data['name'])) {
                $user->name = $data['name'];
            }
            $user->save();
            if ($user->status !== User::STATUS_ACTIVE) {
                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->getKey())->delete();
            }
            $user->load('platformRole');
            $after = ['role' => $user->platformRole?->key, 'status' => $user->status, 'name' => $user->name];
            if ($before !== $after) {
                $this->audit->log('platform.user.updated', $user, array_diff_assoc($before, $after), array_diff_assoc($after, $before), userId: $actor->getKey());
            }

            return $user;
        });
    }

    public function resendInvitation(User $actor, User $user): void
    {
        $this->assertPlatformUser($user);
        if ($user->email_verified_at !== null) {
            throw ApiException::conflict('This administrator has already set a password. They can use "Forgot password".', 'invitation_accepted');
        }
        if (! $user->isActive()) {
            throw ApiException::conflict('Reactivate the account first.', 'user_inactive');
        }
        $this->passwords->sendPlatformInvitation($user, PlatformSettings::name());
        $this->audit->log('platform.user.invitation_resent', $user, [], ['email' => $user->email], userId: $actor->getKey());
    }

    private function assignableRole(User $actor, string $key): Role
    {
        $role = Role::query()->whereNull('agency_id')->where('scope', 'platform')->where('key', $key)->with('permissions')->first()
            ?? throw ApiException::notFound('Role not found.');
        $this->assertCanManage($actor, $role);

        return $role;
    }

    private function assertCanManage(User $actor, ?Role $role): void
    {
        $missing = array_diff($role?->loadMissing('permissions')->permissionKeys() ?? [], $this->access->platformPermissions($actor));
        if ($missing !== []) {
            throw ApiException::forbidden('You cannot manage a role with more permissions than your own.', 'privilege_escalation');
        }
    }

    private function assertPlatformUser(User $user): void
    {
        if (! $user->isPlatformUser()) {
            throw ApiException::notFound('Administrator not found.');
        }
    }
}
