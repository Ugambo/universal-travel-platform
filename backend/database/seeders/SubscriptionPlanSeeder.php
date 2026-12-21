<?php

namespace Database\Seeders;

use App\Modules\Platform\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/**
 * Default plan catalogue. Idempotent (keyed by plan key) and safe for production:
 * prices are starting values the super admin is expected to adjust.
 */
class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $basic = ['tour_packages', 'holiday_packages', 'travel_consultation', 'visa_assistance'];
        $plans = [
            ['key' => 'free_trial', 'name' => 'Free Trial', 'description' => 'Try the platform with core features.', 'price_monthly' => 0, 'price_annual' => 0, 'trial_days' => 14, 'max_staff' => 3, 'max_bookings_per_month' => 50, 'storage_mb' => 500, 'custom_domain_allowed' => false, 'services' => null, 'features' => ['online_payments' => true, 'integrations' => true], 'sort_order' => 1],
            ['key' => 'starter', 'name' => 'Starter', 'description' => 'For small agencies getting online.', 'price_monthly' => 29, 'price_annual' => 290, 'trial_days' => 0, 'max_staff' => 5, 'max_bookings_per_month' => 200, 'storage_mb' => 2048, 'custom_domain_allowed' => false, 'services' => $basic, 'features' => ['online_payments' => true, 'integrations' => false], 'sort_order' => 2],
            ['key' => 'professional', 'name' => 'Professional', 'description' => 'Full travel service catalogue and custom domain.', 'price_monthly' => 79, 'price_annual' => 790, 'trial_days' => 0, 'max_staff' => 20, 'max_bookings_per_month' => 2000, 'storage_mb' => 10240, 'custom_domain_allowed' => true, 'services' => null, 'features' => ['online_payments' => true, 'integrations' => true], 'sort_order' => 3],
            ['key' => 'enterprise', 'name' => 'Enterprise', 'description' => 'Unlimited staff and bookings.', 'price_monthly' => 249, 'price_annual' => 2490, 'trial_days' => 0, 'max_staff' => null, 'max_bookings_per_month' => null, 'storage_mb' => 102400, 'custom_domain_allowed' => true, 'services' => null, 'features' => ['online_payments' => true, 'integrations' => true], 'sort_order' => 4],
            ['key' => 'custom', 'name' => 'Custom Plan', 'description' => 'Negotiated terms configured by the platform.', 'price_monthly' => 0, 'price_annual' => 0, 'trial_days' => 0, 'max_staff' => null, 'max_bookings_per_month' => null, 'storage_mb' => null, 'custom_domain_allowed' => true, 'services' => null, 'features' => ['online_payments' => true, 'integrations' => true], 'is_public' => false, 'sort_order' => 5],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->firstOrCreate(['key' => $plan['key']], $plan + ['currency' => 'USD', 'is_active' => true, 'is_public' => $plan['is_public'] ?? true]);
        }
    }
}
