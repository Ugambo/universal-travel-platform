<?php

namespace Tests\Feature\Platform;

use App\Modules\Platform\Models\AgencySubscription;
use App\Modules\Platform\Models\PlatformSetting;
use App\Modules\Platform\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;
use Tests\TestCase;

class PlatformCurrencyTest extends TestCase
{
    public function test_plans_are_seeded_in_naira_by_default(): void
    {
        $this->assertSame('NGN', config('platform.default_currency'));
        $this->assertSame(['NGN'], SubscriptionPlan::query()->distinct()->pluck('currency')->all());

        $this->getJson('/api/v1/plans')->assertOk()
            ->assertJsonFragment(['key' => 'starter', 'price_monthly' => '25000.00', 'price_annual' => '250000.00', 'currency' => 'NGN']);
        $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/settings')->assertOk()
            ->assertJsonPath('data.general.default_currency', 'NGN');
    }

    public function test_plans_follow_the_configured_platform_currency(): void
    {
        SubscriptionPlan::query()->delete();
        config(['platform.default_currency' => 'USD']);
        (new SubscriptionPlanSeeder)->run();

        $starter = SubscriptionPlan::query()->where('key', 'starter')->firstOrFail();
        $this->assertSame('USD', $starter->currency);
        $this->assertSame('29.00', (string) $starter->price_monthly);
    }

    public function test_a_new_plan_takes_the_platform_currency_unless_one_is_given(): void
    {
        $admin = $this->platformAdmin();
        $this->actingAs($admin)->postJson('/api/v1/admin/plans', ['key' => 'naira_plus', 'name' => 'Naira Plus', 'price_monthly' => 15000])
            ->assertCreated()->assertJsonPath('data.currency', 'NGN');

        PlatformSetting::put('default_currency', 'GHS');
        $this->actingAs($admin)->postJson('/api/v1/admin/plans', ['key' => 'cedi_plus', 'name' => 'Cedi Plus'])
            ->assertCreated()->assertJsonPath('data.currency', 'GHS');
        $this->actingAs($admin)->postJson('/api/v1/admin/plans', ['key' => 'pound_plus', 'name' => 'Pound Plus', 'currency' => 'gbp'])
            ->assertCreated()->assertJsonPath('data.currency', 'GBP');
    }

    public function test_a_renewal_takes_the_plans_current_currency_with_its_price(): void
    {
        $agency = $this->createAgency('alpha-travel', ['plan_key' => 'starter', 'billing_cycle' => 'monthly', 'services' => ['tour_packages']]);
        SubscriptionPlan::query()->where('key', 'starter')->update(['currency' => 'USD', 'price_monthly' => 30]);

        $this->actingAs($this->platformAdmin())->postJson("/api/v1/admin/agencies/{$agency->uuid}/subscription/renew")->assertOk();

        $sub = $this->tenant()->withoutTenancy(fn () => AgencySubscription::query()->where('agency_id', $agency->id)->latest('id')->firstOrFail());
        $this->assertSame('USD', $sub->currency);
        $this->assertSame('30.00', (string) $sub->price);
    }
}
