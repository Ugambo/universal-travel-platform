<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Tenancy\TenantResolver;
use Tests\TestCase;

/** The TLS terminator's on-demand certificate check (Caddy `ask`). */
class CertificateCheckTest extends TestCase
{
    private function ask(string $domain, string $host = 'web')
    {
        // Caddy calls the endpoint on the internal service name, not a tenant host.
        return $this->getJson("http://{$host}/api/v1/tls/ask?domain=".urlencode($domain));
    }

    public function test_central_domain_and_verified_agency_domains_are_allowed(): void
    {
        config(['tenancy.central_domains' => ['platform.example.com'], 'tenancy.base_domain' => 'platform.example.com']);
        $agency = $this->createAgency('alpha-travel');
        $this->tenant()->runAs($agency, function () {
            $domain = new AgencyDomain(['domain' => 'www.alpha-travel.com', 'type' => 'custom', 'is_primary' => false]);
            $domain->verified_at = now();
            $domain->save();
        });

        $this->ask('platform.example.com')->assertOk()->assertJson(['allowed' => true]);
        $this->ask('alpha-travel.platform.example.com')->assertOk();
        $this->ask('WWW.Alpha-Travel.com.')->assertOk()->assertJson(['domain' => 'www.alpha-travel.com']);
    }

    public function test_unknown_unverified_and_malformed_hosts_are_refused(): void
    {
        config(['tenancy.central_domains' => ['platform.example.com'], 'tenancy.base_domain' => 'platform.example.com']);
        $agency = $this->createAgency('alpha-travel');
        $this->tenant()->runAs($agency, fn () => AgencyDomain::query()->create(['domain' => 'pending.example.org', 'type' => 'custom', 'is_primary' => false]));

        $this->ask('pending.example.org')->assertNotFound()->assertJson(['allowed' => false]);
        $this->ask('attacker.example.net')->assertNotFound();
        $this->ask('beta.platform.example.com')->assertNotFound();
        foreach (['', '203.0.113.7', '*.platform.example.com', 'bad host.com', 'localhost', str_repeat('a', 64).'.com'] as $bad) {
            $this->ask($bad)->assertNotFound();
        }
    }

    public function test_a_deleted_agency_loses_its_domains(): void
    {
        config(['tenancy.base_domain' => 'platform.example.com']);
        $agency = $this->createAgency('gone-travel');
        $this->ask('gone-travel.platform.example.com')->assertOk();

        $agency->delete();
        TenantResolver::forgetHost('gone-travel.platform.example.com');

        $this->ask('gone-travel.platform.example.com')->assertNotFound();
    }

    public function test_standalone_mode_allows_only_the_standalone_agency(): void
    {
        config(['tenancy.base_domain' => 'platform.example.com']);
        $this->createAgency('solo-travel');
        $this->createAgency('other-travel');
        config(['tenancy.mode' => 'single', 'tenancy.standalone_agency' => 'solo-travel']);

        $this->ask('solo-travel.platform.example.com')->assertOk();
        $this->ask('other-travel.platform.example.com')->assertNotFound();
    }

    public function test_health_answers_for_any_host_and_returns_a_request_id(): void
    {
        $this->getJson('http://web/api/v1/health')->assertOk()->assertHeader('X-Request-Id');
        $this->getJson('http://unknown.example.net/api/v1/site')->assertNotFound()->assertJsonPath('code', 'tenant_not_found');

        $id = 'abc12345-req';
        $this->withHeader('X-Request-Id', $id)->getJson('/api/v1/health')->assertHeader('X-Request-Id', $id);
        $generated = $this->withHeader('X-Request-Id', "bad id\nx")->getJson('/api/v1/health')->headers->get('X-Request-Id');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $generated);
    }
}
