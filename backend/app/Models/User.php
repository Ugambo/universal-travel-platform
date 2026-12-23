<?php

namespace App\Models;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Identity\Models\Role;
use App\Modules\Tenancy\TenantContext;
use App\Support\Locales;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * An authenticatable identity.
 *
 *  - platform: operates the SaaS platform (super admin / support).
 *  - staff:    works for one or more agencies through agency_user memberships.
 *  - customer: belongs to exactly one agency (agency_id) and uses its portal.
 */
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    public const TYPE_PLATFORM = 'platform';

    public const TYPE_STAFF = 'staff';

    public const TYPE_CUSTOMER = 'customer';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['name', 'email', 'phone', 'password', 'date_of_birth', 'nin'];

    protected $hidden = ['password', 'remember_token', 'agency_scope', 'two_factor_secret', 'two_factor_recovery_codes', 'avatar_path', 'nin'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            'date_of_birth' => 'date',
            'nin' => 'encrypted',
        ];
    }

    public function isPlatformUser(): bool
    {
        return $this->type === self::TYPE_PLATFORM;
    }

    public function isStaff(): bool
    {
        return $this->type === self::TYPE_STAFF;
    }

    public function isCustomer(): bool
    {
        return $this->type === self::TYPE_CUSTOMER;
    }

    /** Two-step sign-in is on: an authenticator app was set up and confirmed with a code. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * The agency a customer account belongs to.
     *
     * @return BelongsTo<Agency, $this>
     */
    public function customerAgency(): BelongsTo
    {
        return $this->belongsTo(Agency::class, 'agency_id');
    }

    /** @return BelongsTo<Role, $this> */
    public function platformRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'platform_role_id');
    }

    /** @return HasMany<AgencyMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(AgencyMembership::class);
    }

    /** @return BelongsToMany<Agency, $this, AgencyMembership, 'pivot'> */
    public function agencies(): BelongsToMany
    {
        return $this->belongsToMany(Agency::class, 'agency_user')
            ->using(AgencyMembership::class)
            ->withPivot(['id', 'role_id', 'status', 'job_title', 'joined_at'])
            ->withTimestamps();
    }

    public function membershipFor(Agency|int $agency): ?AgencyMembership
    {
        $agencyId = $agency instanceof Agency ? $agency->getKey() : $agency;

        return $this->memberships()->where('agency_id', $agencyId)->with('role.permissions')->first();
    }

    /** Customers get account e-mails (confirm address, reset password) in the language they chose. */
    public function preferredLocale(): ?string
    {
        $agency = $this->isCustomer() && $this->agency_id !== null ? Agency::query()->find($this->agency_id) : null;
        if (! $agency) {
            return null;
        }
        $customer = app(TenantContext::class)->runAs($agency, fn () => Customer::query()->where('user_id', $this->getKey())->first());

        return $customer ? Locales::forCustomer($customer, $agency) : null;
    }
}
