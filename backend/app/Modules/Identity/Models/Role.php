<?php

namespace App\Modules\Identity\Models;

use App\Modules\Agencies\Models\Agency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Roles are either platform roles (scope=platform, agency_id NULL), system agency
 * role templates shared by every agency (scope=agency, agency_id NULL), or custom
 * roles owned by one agency (scope=agency, agency_id set).
 */
class Role extends Model
{
    public const SCOPE_PLATFORM = 'platform';

    public const SCOPE_AGENCY = 'agency';

    protected $fillable = ['agency_id', 'scope', 'key', 'name', 'description', 'is_system'];

    protected $hidden = ['agency_scope'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** Roles an agency may assign: system agency roles + its own custom roles. */
    public function scopeAssignableInAgency(Builder $query, int $agencyId): Builder
    {
        return $query->where('scope', self::SCOPE_AGENCY)
            ->where(fn (Builder $q) => $q->whereNull('agency_id')->orWhere('agency_id', $agencyId));
    }

    public function scopePlatform(Builder $query): Builder
    {
        return $query->where('scope', self::SCOPE_PLATFORM)->whereNull('agency_id');
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        return $this->permissions->pluck('key')->values()->all();
    }
}
