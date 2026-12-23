<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Platform\Services\PlatformUserService;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformUserController extends Controller
{
    public function __construct(private readonly PlatformUserService $users) {}

    public function index(Request $request): JsonResponse
    {
        $users = User::query()->where('type', User::TYPE_PLATFORM)->with('platformRole')->orderBy('name')->get();

        return response()->json([
            'data' => $users->map(fn (User $u) => $this->present($u, $request->user()))->all(),
            'meta' => ['roles' => $this->users->roles()->map(fn (Role $r) => ['key' => $r->key, 'name' => $r->name, 'description' => $r->description, 'permissions' => $r->permissionKeys()])->all()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'role' => ['required', 'string', 'max:60'],
        ]);
        $user = $this->users->invite($request->user(), $data);

        return response()->json(['message' => "Invitation sent to {$user->email}.", 'data' => $this->present($user, $request->user())], 201);
    }

    public function update(Request $request, int $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'role' => ['sometimes', 'string', 'max:60'],
            'status' => ['sometimes', 'in:'.User::STATUS_ACTIVE.','.User::STATUS_SUSPENDED],
        ]);
        $updated = $this->users->update($request->user(), $this->find($user), $data);

        return response()->json(['message' => 'Saved.', 'data' => $this->present($updated, $request->user())]);
    }

    public function resend(Request $request, int $user): JsonResponse
    {
        $this->users->resendInvitation($request->user(), $this->find($user));

        return response()->json(['message' => 'Invitation sent again.']);
    }

    public function resetTwoFactor(Request $request, int $user, TwoFactorService $twoFactor): JsonResponse
    {
        $target = $this->find($user);
        if ($target->is($request->user())) {
            throw ApiException::forbidden('Use My account to change your own two-step sign-in.', 'self_modification');
        }
        if (! $target->hasTwoFactorEnabled()) {
            throw new ApiException('Two-step sign-in is already off for this administrator.', 'two_factor_not_enabled', 409);
        }
        $twoFactor->disable($target, $request->user(), 'reset by platform administrator');

        return response()->json(['message' => 'Two-step sign-in was turned off.', 'data' => $this->present($target, $request->user())]);
    }

    private function find(int $id): User
    {
        return User::query()->where('type', User::TYPE_PLATFORM)->with('platformRole')->find($id) ?? throw ApiException::notFound('Administrator not found.');
    }

    private function present(User $u, User $actor): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'status' => $u->status,
            'role' => $u->platformRole ? ['key' => $u->platformRole->key, 'name' => $u->platformRole->name] : null,
            'invitation_pending' => $u->email_verified_at === null,
            'last_login_at' => $u->last_login_at?->toIso8601String(),
            'created_at' => $u->created_at?->toIso8601String(),
            'two_factor_enabled' => $u->hasTwoFactorEnabled(),
            'is_you' => $u->is($actor),
        ];
    }
}
