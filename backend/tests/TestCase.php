<?php

namespace Tests;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyRegistrationService;
use App\Modules\Agencies\Services\DomainService;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Identity\Services\PermissionRegistrar;
use App\Modules\Tenancy\TenantContext;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Notification;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'Secret-Passw0rd';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        app(PermissionRegistrar::class)->sync();
        (new SubscriptionPlanSeeder)->run();
    }

    /**
     * Relative test URLs always target the central host. (Laravel's test client
     * otherwise reuses the host of the previous absolute-URL request.)
     */
    protected function prepareUrlForRequest($uri)
    {
        if (is_string($uri) && str_starts_with($uri, '/')) {
            $uri = 'http://localhost'.$uri;
        }

        return parent::prepareUrlForRequest($uri);
    }

    protected function tenant(): TenantContext
    {
        return app(TenantContext::class);
    }

    /** Registers a fully configured agency the same way production does. */
    protected function createAgency(string $slug, array $options = []): Agency
    {
        return app(AgencyRegistrationService::class)->register(
            ['slug' => $slug, 'name' => ucwords(str_replace('-', ' ', $slug)), 'default_currency' => 'USD', 'timezone' => 'UTC', 'country_code' => 'GB', 'email' => "info@{$slug}.test"],
            ['name' => "Owner {$slug}", 'email' => "owner@{$slug}.test", 'password' => self::PASSWORD],
            array_merge(['status' => Agency::STATUS_ACTIVE], $options),
        );
    }

    protected function ownerOf(Agency $agency): User
    {
        return User::query()->where('email', "owner@{$agency->slug}.test")->whereNull('agency_id')->firstOrFail();
    }

    protected function staffWithRole(Agency $agency, string $roleKey, ?string $email = null): User
    {
        $user = User::factory()->create(['email' => $email ?? "{$roleKey}@{$agency->slug}.test", 'password' => self::PASSWORD]);
        AgencyMembership::query()->create([
            'agency_id' => $agency->getKey(),
            'user_id' => $user->getKey(),
            'role_id' => app(PermissionRegistrar::class)->systemRole($roleKey)->getKey(),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return $user;
    }

    protected function platformAdmin(string $roleKey = 'platform_super_admin'): User
    {
        return User::factory()->platform(app(PermissionRegistrar::class)->systemRole($roleKey)->getKey())->create();
    }

    protected function hostOf(Agency $agency): string
    {
        return DomainService::subdomainFor($agency->slug);
    }

    /** Absolute URL on an agency's own (verified) subdomain. */
    protected function onAgency(Agency $agency, string $path): string
    {
        return 'http://'.$this->hostOf($agency).'/api/v1/'.ltrim($path, '/');
    }

    /** Agency admin request from the central host selecting the agency by header. */
    protected function asStaffOf(User $user, Agency $agency): static
    {
        return $this->actingAs($user)->withHeader('X-Agency-Id', $agency->uuid);
    }
}
