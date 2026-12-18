<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Support\PermissionCatalog;
use Illuminate\Support\Facades\DB;

/** Writes the permission catalogue and system roles to the database (idempotent). */
class PermissionRegistrar
{
    public function sync(): void
    {
        DB::transaction(function () {
            foreach (PermissionCatalog::permissions() as $key => $def) {
                Permission::query()->updateOrCreate(['key' => $key], $def);
            }

            $ids = Permission::query()->pluck('id', 'key');

            foreach (PermissionCatalog::systemRoles() as $key => $def) {
                $role = Role::query()->firstOrNew(['agency_id' => null, 'scope' => $def['scope'], 'key' => $key]);
                $role->fill(['name' => $def['name'], 'description' => $def['description'], 'is_system' => true])->save();
                $role->permissions()->sync($ids->only($def['permissions'])->values()->all());
            }
        });
    }

    public function systemRole(string $key): Role
    {
        return Role::query()->whereNull('agency_id')->where('key', $key)->firstOrFail();
    }
}
