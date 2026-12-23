<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyRegistrationService;
use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Services\PermissionRegistrar;
use App\Modules\Platform\Models\PlatformSetting;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * DEVELOPMENT / DEMONSTRATION SEED ONLY. Refuses to run in production.
 *
 * Passwords are never hard-coded: set SEED_PASSWORD in .env for a known local
 * password, otherwise random passwords are generated and printed once.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DatabaseSeeder is for development only. Use `php artisan platform:install` in production.');
        }

        app(PermissionRegistrar::class)->sync();
        $this->call(SubscriptionPlanSeeder::class);

        $credentials = [];
        $password = fn () => config('platform.seed_password') ?: Str::password(16, symbols: false);

        // Platform super admin
        $adminPassword = $password();
        $admin = User::query()->firstOrNew(['agency_id' => null, 'email' => 'admin@platform.test']);
        $admin->fill(['name' => 'Platform Admin', 'password' => $adminPassword]);
        $admin->type = User::TYPE_PLATFORM;
        $admin->status = User::STATUS_ACTIVE;
        $admin->platform_role_id = app(PermissionRegistrar::class)->systemRole('platform_super_admin')->getKey();
        $admin->email_verified_at = now();
        $admin->save();
        $credentials[] = ['Platform super admin', 'admin@platform.test', $adminPassword, 'http://localhost:5173/platform'];

        PlatformSetting::put('app_name', config('platform.name'));
        PlatformSetting::put('allow_agency_self_registration', true);
        PlatformSetting::put('installed_at', now()->toIso8601String());

        // Initial agency (HJS GLOBAL BRIDGE LTD) from the data file
        $slug = InitialAgencySeeder::profile()['agency']['slug'];
        if (! Agency::query()->where('slug', $slug)->exists()) {
            $ownerPassword = $password();
            (new InitialAgencySeeder)->create('HJS Owner (demo)', 'owner@hjs.test', $ownerPassword);
            $credentials[] = ['HJS agency owner', 'owner@hjs.test', $ownerPassword, "http://{$slug}.localhost:5173/admin"];
        }

        // Second demo agency, to demonstrate tenant isolation
        if (! Agency::query()->where('slug', 'demo-voyages')->exists()) {
            $demoPassword = $password();
            app(AgencyRegistrationService::class)->register(
                ['slug' => 'demo-voyages', 'name' => 'Demo Voyages', 'country_code' => 'NG', 'default_currency' => 'NGN', 'timezone' => 'Africa/Lagos', 'email' => 'hello@demo-voyages.test', 'phone' => '+234 800 000 0000'],
                ['name' => 'Demo Owner', 'email' => 'owner@demo-voyages.test', 'password' => $demoPassword],
                ['status' => Agency::STATUS_ACTIVE, 'plan_key' => 'starter', 'billing_cycle' => 'monthly', 'services' => ['tour_packages', 'holiday_packages', 'visa_assistance'],
                    'settings' => ['branding' => ['primary_color' => '#7C3AED', 'secondary_color' => '#1E1B4B', 'accent_color' => '#F59E0B']]],
            );
            $credentials[] = ['Demo Voyages owner', 'owner@demo-voyages.test', $demoPassword, 'http://demo-voyages.localhost:5173/admin'];
        }

        // Demo customers (dev only)
        $context = app(TenantContext::class);
        foreach (Agency::query()->whereIn('slug', [$slug, 'demo-voyages'])->get() as $agency) {
            $context->runAs($agency, function () {
                if (Customer::query()->count() === 0) {
                    Customer::factory()->count(8)->create();
                }
            });
        }

        $this->command?->warn('Development credentials (shown once):');
        $this->command?->table(['Account', 'E-mail', 'Password', 'Sign in at'], $credentials);
    }
}
