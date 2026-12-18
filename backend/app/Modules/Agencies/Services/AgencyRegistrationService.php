<?php

namespace App\Modules\Agencies\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Identity\Services\PasswordResetService;
use App\Modules\Identity\Services\PermissionRegistrar;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a fully configured agency in one transaction: profile, platform
 * subdomain, default settings, enabled services, subscription and owner.
 */
class AgencyRegistrationService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly DomainService $domains,
        private readonly AgencySettingsService $settings,
        private readonly AgencyServiceManager $services,
        private readonly SubscriptionService $subscriptions,
        private readonly PermissionRegistrar $roles,
        private readonly PasswordResetService $passwords,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $agencyData  Agency profile (validated).
     * @param  array{name: string, email: string, password?: ?string}  $ownerData
     * @param  array{status?: string, plan_key?: ?string, billing_cycle?: string, services?: list<string>, settings?: array}  $options
     */
    public function register(array $agencyData, array $ownerData, array $options = []): Agency
    {
        $slug = $this->assertSlugAvailable($agencyData['slug'] ?? Str::slug($agencyData['name']));
        $ownerEmail = Str::lower(trim($ownerData['email']));
        $sendInvite = empty($ownerData['password']);

        [$agency, $owner] = DB::transaction(function () use ($agencyData, $ownerData, $options, $slug, $ownerEmail) {
            $agency = new Agency(array_merge($agencyData, ['slug' => $slug]));
            $agency->status = $options['status'] ?? Agency::STATUS_PENDING;
            if ($agency->status === Agency::STATUS_ACTIVE) {
                $agency->verified_at = now();
            }
            $agency->save();

            $this->domains->createPlatformSubdomain($agency);

            $plan = isset($options['plan_key'])
                ? SubscriptionPlan::query()->where('key', $options['plan_key'])->where('is_active', true)->first() ?? throw new ApiException('Unknown subscription plan.', 'plan_missing')
                : null;
            $plan
                ? $this->subscriptions->subscribe($agency, $plan, $options['billing_cycle'] ?? ($plan->key === 'free_trial' ? 'trial' : 'monthly'))
                : $this->subscriptions->startTrial($agency);

            $this->settings->update($agency, array_replace_recursive([
                'website' => ['title' => $agency->name],
                'seo' => ['meta_title' => Str::limit($agency->name, 70, '')],
            ], $options['settings'] ?? []));

            $this->services->enableMany($agency, $options['services'] ?? ['tour_packages', 'flights', 'hotels', 'visa_assistance', 'travel_consultation']);

            $owner = $this->resolveOwner($ownerEmail, $ownerData);
            AgencyMembership::query()->create([
                'agency_id' => $agency->getKey(),
                'user_id' => $owner->getKey(),
                'role_id' => $this->roles->systemRole('agency_owner')->getKey(),
                'status' => AgencyMembership::STATUS_ACTIVE,
                'joined_at' => now(),
            ]);

            $this->audit->log('agency.registered', $agency, [], [
                'name' => $agency->name, 'slug' => $agency->slug, 'status' => $agency->status, 'owner' => $ownerEmail,
            ], agencyId: $agency->getKey());

            return [$agency, $owner];
        });

        if ($sendInvite) {
            $this->passwords->sendInvitation($owner, $agency);
        }

        return $agency->fresh();
    }

    public function assertSlugAvailable(string $slug): string
    {
        $slug = Str::lower($slug);
        if (! preg_match('/^[a-z0-9](?:[a-z0-9-]{1,61}[a-z0-9])$/', $slug)) {
            throw ApiException::conflict('The web address may contain lowercase letters, numbers and hyphens (3–63 characters).', 'invalid_slug');
        }
        if (in_array($slug, config('tenancy.reserved_slugs', []), true) || Agency::withTrashed()->where('slug', $slug)->exists()) {
            throw ApiException::conflict('This web address is not available.', 'slug_taken');
        }

        return $slug;
    }

    private function resolveOwner(string $email, array $ownerData): User
    {
        $existing = User::query()->whereNull('agency_id')->where('email', $email)->first();

        if ($existing) {
            if (! $existing->isStaff()) {
                throw ApiException::conflict('This e-mail belongs to a platform administrator account and cannot own an agency.', 'owner_not_staff');
            }

            return $existing;
        }

        $user = new User([
            'name' => $ownerData['name'],
            'email' => $email,
            // No default password: either the one chosen by the registrant, or an unusable
            // random one replaced through the invitation (set-password) link.
            'password' => $ownerData['password'] ?? Str::random(64),
        ]);
        $user->type = User::TYPE_STAFF;
        $user->status = User::STATUS_ACTIVE;
        $user->save();

        return $user;
    }
}
