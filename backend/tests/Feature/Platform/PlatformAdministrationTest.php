<?php

namespace Tests\Feature\Platform;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Customers\Models\Customer;
use Tests\TestCase;

class PlatformAdministrationTest extends TestCase
{
    public function test_overview_counts_come_from_live_records(): void
    {
        $a = $this->createAgency('alpha-travel');
        $this->createAgency('beta-tours', ['status' => Agency::STATUS_PENDING]);
        $this->tenant()->runAs($a, fn () => Customer::factory()->count(3)->create());

        $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.agencies.total', 2)
            ->assertJsonPath('data.agencies.active', 1)
            ->assertJsonPath('data.agencies.pending_verification', 1)
            ->assertJsonPath('data.agencies.trialing', 2)
            ->assertJsonPath('data.customers.total', 3);
    }

    public function test_verify_suspend_and_reactivate_an_agency(): void
    {
        $admin = $this->platformAdmin();
        $agency = $this->createAgency('alpha-travel', ['status' => Agency::STATUS_PENDING]);
        $owner = $this->ownerOf($agency);

        $this->actingAs($admin)->postJson("/api/v1/admin/agencies/{$agency->uuid}/verify")->assertOk()->assertJsonPath('data.status', 'active');
        $this->getJson($this->onAgency($agency, 'site'))->assertOk();

        $this->actingAs($admin)->postJson("/api/v1/admin/agencies/{$agency->uuid}/suspend", ['reason' => 'Terms violation'])->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->getJson($this->onAgency($agency, 'site'))->assertStatus(503);
        $this->asStaffOf($owner, $agency)->getJson('/api/v1/agency/context')->assertForbidden()->assertJsonPath('code', 'agency_suspended');

        $this->actingAs($admin)->postJson("/api/v1/admin/agencies/{$agency->uuid}/reactivate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->asStaffOf($owner, $agency)->getJson('/api/v1/agency/context')->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'agency.suspended', 'agency_id' => $agency->id]);
    }

    public function test_subscription_changes_apply_new_limits(): void
    {
        $admin = $this->platformAdmin();
        $agency = $this->createAgency('alpha-travel');

        $this->actingAs($admin)->putJson("/api/v1/admin/agencies/{$agency->uuid}/subscription", ['plan_key' => 'professional', 'billing_cycle' => 'annual'])
            ->assertOk()->assertJsonPath('data.plan.key', 'professional')->assertJsonPath('data.status', 'active');
        $this->asStaffOf($this->ownerOf($agency), $agency)->postJson('/api/v1/agency/domains', ['domain' => 'www.alpha.com'])->assertCreated();
    }

    public function test_support_administrators_have_read_only_access(): void
    {
        $support = $this->platformAdmin('platform_support');
        $agency = $this->createAgency('alpha-travel');

        $this->actingAs($support)->getJson('/api/v1/admin/agencies')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($support)->postJson("/api/v1/admin/agencies/{$agency->uuid}/suspend", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($support)->postJson('/api/v1/admin/plans', ['key' => 'x', 'name' => 'X'])->assertForbidden();
    }

    public function test_plans_can_be_managed(): void
    {
        $admin = $this->platformAdmin();
        $this->actingAs($admin)->postJson('/api/v1/admin/plans', ['key' => 'agency_plus', 'name' => 'Agency Plus', 'price_monthly' => 49.5, 'max_staff' => 10, 'services' => ['flights', 'hotels']])
            ->assertCreated()->assertJsonPath('data.price_monthly', '49.50');
        $this->getJson('/api/v1/plans')->assertOk()->assertJsonFragment(['key' => 'agency_plus']);
        $this->actingAs($admin)->postJson('/api/v1/admin/plans', ['key' => 'agency_plus', 'name' => 'Dup'])->assertUnprocessable();
    }
}
