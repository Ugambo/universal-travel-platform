<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Agencies\Services\AgencyLifecycleService;
use Tests\TestCase;

class TenantResolutionTest extends TestCase
{
    public function test_central_host_resolves_to_the_platform(): void
    {
        $this->getJson('http://platform.test/api/v1/site')
            ->assertOk()->assertJsonPath('data.kind', 'platform');
    }

    public function test_agency_subdomain_resolves_to_that_agency(): void
    {
        $a = $this->createAgency('alpha-travel');
        $b = $this->createAgency('beta-tours');

        $this->getJson($this->onAgency($a, 'site'))->assertOk()->assertJsonPath('data.agency.uuid', $a->uuid);
        $this->getJson($this->onAgency($b, 'site'))->assertOk()->assertJsonPath('data.agency.uuid', $b->uuid);
    }

    public function test_unknown_host_is_rejected_not_treated_as_platform(): void
    {
        $this->getJson('http://unknown.example.com/api/v1/site')
            ->assertNotFound()->assertJsonPath('code', 'tenant_not_found');
    }

    public function test_unverified_custom_domain_does_not_resolve(): void
    {
        $a = $this->createAgency('alpha-travel', ['plan_key' => 'professional']);
        $this->tenant()->runAs($a, function () {
            AgencyDomain::query()->create(['domain' => 'www.alpha-travel.com', 'type' => 'custom', 'is_primary' => false]);
        });

        $this->getJson('http://www.alpha-travel.com/api/v1/site')->assertNotFound();
    }

    public function test_verified_custom_domain_resolves(): void
    {
        $a = $this->createAgency('alpha-travel', ['plan_key' => 'professional']);
        $this->tenant()->runAs($a, function () {
            $d = new AgencyDomain(['domain' => 'www.alpha-travel.com', 'type' => 'custom', 'is_primary' => false]);
            $d->verified_at = now();
            $d->save();
        });

        $this->getJson('http://www.alpha-travel.com/api/v1/site')->assertOk()->assertJsonPath('data.agency.uuid', $a->uuid);
    }

    public function test_tenant_header_is_ignored_unless_explicitly_trusted(): void
    {
        $a = $this->createAgency('alpha-travel');

        $this->withHeader('X-Tenant-Domain', $this->hostOf($a))->getJson('http://platform.test/api/v1/site')
            ->assertJsonPath('data.kind', 'platform');

        config(['tenancy.trust_tenant_header' => true]);
        $this->withHeader('X-Tenant-Domain', $this->hostOf($a))->getJson('http://platform.test/api/v1/site')
            ->assertJsonPath('data.agency.uuid', $a->uuid);

        // Even when trusted, the header only matches verified domains.
        $this->withHeader('X-Tenant-Domain', 'not-registered.example.com')->getJson('http://platform.test/api/v1/site')
            ->assertNotFound();
    }

    public function test_standalone_mode_always_serves_the_configured_agency(): void
    {
        $a = $this->createAgency('alpha-travel');
        $this->createAgency('beta-tours');
        config(['tenancy.mode' => 'single', 'tenancy.standalone_agency' => 'alpha-travel']);

        $this->getJson('http://anything.example.org/api/v1/site')->assertOk()->assertJsonPath('data.agency.uuid', $a->uuid);
    }

    public function test_pending_and_suspended_agencies_have_no_public_website(): void
    {
        $pending = $this->createAgency('pending-agency', ['status' => Agency::STATUS_PENDING]);
        $this->getJson($this->onAgency($pending, 'site'))->assertStatus(503)->assertJsonPath('data.kind', 'agency_unavailable');

        $active = $this->createAgency('alpha-travel');
        app(AgencyLifecycleService::class)->suspend($active, 'Unpaid invoice');
        $this->getJson($this->onAgency($active, 'site'))->assertStatus(503);
        $this->postJson($this->onAgency($active, 'auth/register'), [])->assertStatus(503);
    }

    public function test_public_site_never_exposes_internal_settings(): void
    {
        $a = $this->createAgency('alpha-travel', ['settings' => ['compliance' => ['notes' => 'internal only']]]);

        $response = $this->getJson($this->onAgency($a, 'site'))->assertOk();
        $this->assertArrayNotHasKey('compliance', $response->json('data.settings'));
        $this->assertStringNotContainsString('internal only', $response->getContent());
    }
}
