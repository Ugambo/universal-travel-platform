<?php

namespace App\Modules\Agencies\Models;

use App\Models\User;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Platform\Models\AgencySubscription;
use Database\Factories\AgencyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Agency extends Model
{
    /** @use HasFactory<AgencyFactory> */
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending_verification';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUSES = [self::STATUS_PENDING, self::STATUS_ACTIVE, self::STATUS_SUSPENDED];

    protected $fillable = [
        'slug', 'name', 'legal_name', 'registration_number', 'country_code', 'default_currency',
        'timezone', 'locale', 'email', 'phone', 'whatsapp', 'address_line1', 'address_line2',
        'city', 'state', 'postal_code',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'require_two_factor' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Agency $agency) {
            $agency->uuid ??= (string) Str::uuid();
        });
    }

    protected static function newFactory(): AgencyFactory
    {
        return AgencyFactory::new();
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    /** Public website is served only for verified, active agencies. */
    public function isPubliclyVisible(): bool
    {
        return $this->isActive();
    }

    /** @return HasMany<AgencyDomain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(AgencyDomain::class);
    }

    /** @return HasOne<AgencyDomain, $this> */
    public function primaryDomain(): HasOne
    {
        return $this->hasOne(AgencyDomain::class)->where('is_primary', true);
    }

    /** @return HasMany<AgencyMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(AgencyMembership::class);
    }

    /** @return BelongsToMany<User, $this, AgencyMembership, 'pivot'> */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'agency_user')
            ->using(AgencyMembership::class)
            ->withPivot(['id', 'role_id', 'status', 'job_title', 'joined_at'])
            ->withTimestamps();
    }

    /** @return HasMany<AgencySubscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(AgencySubscription::class);
    }
}
