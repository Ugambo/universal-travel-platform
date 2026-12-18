<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Lists assignable roles; agencies may define custom roles from agency-scope permissions. */
class RoleController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly AccessControl $access, private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        $roles = Role::query()->assignableInAgency($this->context->require()->getKey())->with('permissions')->orderByDesc('is_system')->orderBy('id')->get();

        return response()->json([
            'data' => $roles->map(fn (Role $r) => $this->present($r))->values(),
            'meta' => ['permissions' => Permission::query()->where('scope', 'agency')->orderBy('group')->orderBy('key')->get(['key', 'group', 'description'])],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $agency = $this->context->require();
        $data = $this->validated($request);
        $role = new Role(['name' => $data['name'], 'description' => $data['description'] ?? null, 'scope' => Role::SCOPE_AGENCY, 'key' => 'custom_'.Str::lower(Str::random(10)), 'is_system' => false]);
        $role->agency_id = $agency->getKey();
        $role->save();
        $role->permissions()->sync(Permission::query()->whereIn('key', $data['permissions'])->pluck('id'));
        $this->audit->log('role.created', $role, [], ['name' => $role->name, 'permissions' => $data['permissions']]);

        return response()->json(['data' => $this->present($role->load('permissions'))], 201);
    }

    public function update(Request $request, int $role): JsonResponse
    {
        $model = $this->findCustom($role);
        $data = $this->validated($request);
        $old = $model->permissionKeys();
        $model->fill(['name' => $data['name'], 'description' => $data['description'] ?? null])->save();
        $model->permissions()->sync(Permission::query()->whereIn('key', $data['permissions'])->pluck('id'));
        $this->audit->log('role.updated', $model, ['permissions' => $old], ['name' => $model->name, 'permissions' => $data['permissions']]);
        $this->access->flush();

        return response()->json(['data' => $this->present($model->load('permissions'))]);
    }

    public function destroy(int $role): JsonResponse
    {
        $model = $this->findCustom($role);
        if ($model->newQuery()->getConnection()->table('agency_user')->where('role_id', $model->getKey())->exists()) {
            throw ApiException::conflict('Reassign staff using this role before deleting it.', 'role_in_use');
        }
        $model->delete();
        $this->audit->log('role.deleted', $model, ['name' => $model->name]);

        return response()->json(['message' => 'Role deleted.']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', 'distinct', 'exists:permissions,key,scope,agency'],
        ]);
        // No privilege escalation: a custom role can only contain permissions the creator holds.
        $mine = $this->access->agencyPermissions($request->user(), $this->context->require());
        if (array_diff($data['permissions'], $mine) !== []) {
            throw ApiException::forbidden('You cannot grant permissions you do not have.', 'privilege_escalation');
        }

        return $data;
    }

    private function findCustom(int $id): Role
    {
        return Role::query()->where('agency_id', $this->context->require()->getKey())->where('is_system', false)->with('permissions')->find($id)
            ?? throw ApiException::notFound('Role not found.');
    }

    private function present(Role $role): array
    {
        return ['id' => $role->id, 'key' => $role->key, 'name' => $role->name, 'description' => $role->description, 'is_system' => $role->is_system, 'permissions' => $role->permissionKeys()];
    }
}
