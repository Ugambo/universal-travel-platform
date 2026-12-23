<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** A staff user's membership of an agency (the agency_user pivot). */
class AgencyMembership extends Pivot
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INVITED = 'invited';

    public const STATUS_DISABLED = 'disabled';

    protected $table = 'agency_user';

    public $incrementing = true;

    protected $fillable = ['agency_id', 'user_id', 'role_id', 'status', 'job_title', 'joined_at'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
