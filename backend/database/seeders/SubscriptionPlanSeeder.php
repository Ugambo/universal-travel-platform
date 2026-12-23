<?php

namespace Database\Seeders;

use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Support\PlatformSettings;
use Illuminate\Database\Seeder;

/**
 * Default plan catalogue. Idempotent (keyed by plan key) and safe for production:
 * prices are starting values the super admin is expected to adjust.
 *
 * Plans are priced in the platform currency (PLATFORM_DEFAULT_CURRENCY, Naira by
 * default). Starting prices exist for NGN and USD; any other currency starts from
 * the USD figures, to be set in Platform → Plans.
 */
class SubscriptionPlanSeeder extends Seeder
{
    /** Starting [monthly, annual] prices per plan key, by currency. */
    private const PRICES = [
        'NGN' => ['starter' => [25000, 250000], 'professional' => [70000, 700000], 'enterprise' => [200000, 2000000]],
        'USD' => ['starter' => [29, 290], 'professional' => [79, 790], 'enterprise' => [249, 2490]],
    ];

    public function run(): void
    {
        $currency = PlatformSettings::defaultCurrency();
        $prices = self::PRICES[$currency] ?? self::PRICES['USD'];
        $basic = ['tour_packages', 'holiday_packages', 'travel_consultation', 'visa_assistance'];
        $plans = [
            ['key' => 'free_trial', 'name' => 'Free Trial', 'description' => 'Try the platform with core features.', 'price_monthly' => 0, 'price_annual' => 0, 'trial_days' => 14, 'max_staff' => 3, 'max_bookings_per_month' => 50, 'storage_mb' => 500, 'custom_domain_allowed' => false, 'services' => null, 'features' => ['online_payments' => true, 'integrations' => true], 'sort_order' => 1],
            ['key' => 'starter', 'name' => 'Starter', 'description' => 'For small agencies getting online.', 'price_monthly' => $prices['starter'][0], 'price_annual' => $prices['starter'][1], 'trial_days' => 0, 'max_staff' => 5, 'max_bookings_per_month' => 200, 'storage_mb' => 2048, 'custom_domain_allowed' => false, 'services' => $basic, 'features' => ['online_payments' => true, 'integrations' => false], 'sort_order' => 2],
            ['key' => 'professional', 'name' => 'Professional', 'description' => 'Full travel service catalogue and custom domain.', 'price_monthly' => $prices['professional'][0], 'price_annual' => $prices['professional'][1], 'trial_days' => 0, 'max_staff' => 20, 'max_bookings_per_month' => 2000, 'storage_mb' => 10240, 'custom_domain_allowed' => true, 'services' => null, 'features' => ['online_payments' => true, 'integrations' => true], 'sort_order' => 3],
            ['key' => 'enterprise', 'name' => 'Enterprise', 'description' => 'Unlimited staff and bookings.', 'price_monthly' => $prices['enterprise'][0], 'price_annual' => $prices['enterprise'][1], 'trial_days' => 0, 'max_staff' => null, 'max_bookings_per_month' => null, 'storage_mb' => 102400, 'custom_domain_allowed' => true, 'services' => null, 'features' => ['online_payments' => true, 'integrations' => true], 'sort_order' => 4],
            ['key' => 'custom', 'name' => 'Custom Plan', 'description' => 'Negotiated terms configured by the platform.', 'price_monthly' => 0, 'price_annual' => 0, 'trial_days' => 0, 'max_staff' => null, 'max_bookings_per_month' => null, 'storage_mb' => null, 'custom_domain_allowed' => true, 'services' => null, 'features' => ['online_payments' => true, 'integrations' => true], 'is_public' => false, 'sort_order' => 5],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->firstOrCreate(['key' => $plan['key']], $plan + ['currency' => $currency, 'is_active' => true, 'is_public' => $plan['is_public'] ?? true]);
        }
    }
}
