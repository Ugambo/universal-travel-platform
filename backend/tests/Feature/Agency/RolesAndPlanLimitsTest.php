<?php

namespace Tests\Feature\Agency;

use App\Models\User;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Agencies\Services\DnsTxtLookup;
use App\Modules\Identity\Models\Role;
use Tests\TestCase;

class RolesAndPlanLimitsTest extends TestCase
{
    public function test_permissions_are_enforced_per_role(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $booking = $this->staffWithRole($agency, 'booking_officer');
        $content = $this->staffWithRole($agency, 'content_manager');

        $this->asStaffOf($booking, $agency)->getJson('/api/v1/agency/customers')->assertOk();
        $this->asStaffOf($booking, $agency)->postJson('/api/v1/agency/staff', ['name' => 'X', 'email' => 'x@x.test', 'role_id' => 1])->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->asStaffOf($booking, $agency)->getJson('/api/v1/agency/domains')->assertForbidden();
        $this->asStaffOf($content, $agency)->getJson('/api/v1/agency/customers')->assertForbidden();

        // Content managers may edit website content but not internal compliance settings.
        $this->asStaffOf($content, $agency)->putJson('/api/v1/agency/settings', ['website' => ['tagline' => 'Hi']])->assertOk();
        $this->asStaffOf($content, $agency)->putJson('/api/v1/agency/settings', ['compliance' => ['travel_services_authorised' => true]])->assertForbidden();
    }

    public function test_agency_staff_cannot_reach_platform_administration_and_vice_versa(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $this->actingAs($this->ownerOf($agency))->getJson('/api/v1/admin/agencies')->assertForbidden()->assertJsonPath('code', 'platform_required');
        $this->actingAs($this->platformAdmin())->withHeader('X-Agency-Id', $agency->uuid)->getJson('/api/v1/agency/customers')->assertForbidden()->assertJsonPath('code', 'staff_required');
    }

    public function test_staff_invitation_and_privilege_escalation_guards(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $owner = $this->ownerOf($agency);
        $admin = $this->staffWithRole($agency, 'agency_admin');
        $ownerRole = Role::query()->where('key', 'agency_owner')->firstOrFail();
        $bookingRole = Role::query()->where('key', 'booking_officer')->firstOrFail();

        // An administrator cannot create an owner (owner has subscription.manage, admin does not).
        $this->asStaffOf($admin, $agency)->postJson('/api/v1/agency/staff', ['name' => 'Eve', 'email' => 'eve@x.test', 'role_id' => $ownerRole->id])
            ->assertForbidden()->assertJsonPath('code', 'privilege_escalation');

        $created = $this->asStaffOf($admin, $agency)->postJson('/api/v1/agency/staff', ['name' => 'Bola', 'email' => 'bola@x.test', 'role_id' => $bookingRole->id])
            ->assertCreated()->assertJsonPath('data.role.key', 'booking_officer');

        // Nobody can change their own membership; the last owner cannot be demoted.
        $ownerMembership = collect($this->asStaffOf($owner, $agency)->getJson('/api/v1/agency/staff')->json('data'))->firstWhere('role.key', 'agency_owner');
        $this->asStaffOf($owner, $agency)->putJson("/api/v1/agency/staff/{$ownerMembership['id']}", ['status' => 'disabled'])->assertForbidden()->assertJsonPath('code', 'self_modification');
        $this->asStaffOf($admin, $agency)->deleteJson("/api/v1/agency/staff/{$ownerMembership['id']}")->assertForbidden()->assertJsonPath('code', 'privilege_escalation');

        // Disabling a member immediately revokes access.
        $this->asStaffOf($owner, $agency)->putJson('/api/v1/agency/staff/'.$created->json('data.id'), ['status' => 'disabled'])->assertOk();
        $bola = User::query()->where('email', 'bola@x.test')->firstOrFail();
        $this->asStaffOf($bola, $agency)->getJson('/api/v1/agency/customers')->assertForbidden();
    }

    public function test_custom_roles_cannot_grant_more_than_the_creator_has(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $manager = $this->staffWithRole($agency, 'agency_admin');

        $this->asStaffOf($manager, $agency)->postJson('/api/v1/agency/roles', ['name' => 'Super', 'permissions' => ['subscription.manage']])
            ->assertForbidden()->assertJsonPath('code', 'privilege_escalation');
        $this->asStaffOf($manager, $agency)->postJson('/api/v1/agency/roles', ['name' => 'Sneaky', 'permissions' => ['platform.agencies.manage']])
            ->assertUnprocessable();
        $role = $this->asStaffOf($manager, $agency)->postJson('/api/v1/agency/roles', ['name' => 'Viewer', 'permissions' => ['customers.view', 'dashboard.view']])
            ->assertCreated()->json('data');

        // Custom roles are private to the agency that created them.
        $other = $this->createAgency('beta-tours');
        $ids = collect($this->asStaffOf($this->ownerOf($other), $other)->getJson('/api/v1/agency/roles')->json('data'))->pluck('id');
        $this->assertNotContains($role['id'], $ids);
        $this->asStaffOf($this->ownerOf($other), $other)->postJson('/api/v1/agency/staff', ['name' => 'Z', 'email' => 'z@z.test', 'role_id' => $role['id']])->assertNotFound();
    }

    public function test_plan_staff_limit_is_enforced_server_side(): void
    {
        $agency = $this->createAgency('alpha-travel'); // free trial: max 3 staff, owner included
        $owner = $this->ownerOf($agency);
        $roleId = Role::query()->where('key', 'booking_officer')->value('id');

        $this->asStaffOf($owner, $agency)->postJson('/api/v1/agency/staff', ['name' => 'A', 'email' => 'a@a.test', 'role_id' => $roleId])->assertCreated();
        $this->asStaffOf($owner, $agency)->postJson('/api/v1/agency/staff', ['name' => 'B', 'email' => 'b@b.test', 'role_id' => $roleId])->assertCreated();
        $this->asStaffOf($owner, $agency)->postJson('/api/v1/agency/staff', ['name' => 'C', 'email' => 'c@c.test', 'role_id' => $roleId])
            ->assertForbidden()->assertJsonPath('code', 'plan_limit_staff');
    }

    public function test_plan_service_and_custom_domain_limits(): void
    {
        $agency = $this->createAgency('alpha-travel', ['plan_key' => 'starter', 'services' => ['tour_packages']]);
        $owner = $this->ownerOf($agency);

        $this->asStaffOf($owner, $agency)->putJson('/api/v1/agency/services/flights', ['enabled' => true])->assertForbidden()->assertJsonPath('code', 'plan_limit_service');
        $this->asStaffOf($owner, $agency)->putJson('/api/v1/agency/services/visa_assistance', ['enabled' => true])->assertOk();
        $this->asStaffOf($owner, $agency)->putJson('/api/v1/agency/services/visa_assistance', ['booking_mode' => 'instant'])->assertUnprocessable()->assertJsonPath('code', 'instant_not_supported');
        $this->asStaffOf($owner, $agency)->putJson('/api/v1/agency/services/tour_packages', ['booking_mode' => 'instant'])->assertUnprocessable()->assertJsonPath('code', 'instant_requires_integration');
        $this->asStaffOf($owner, $agency)->putJson('/api/v1/agency/services/teleportation', ['enabled' => true])->assertNotFound();

        $this->asStaffOf($owner, $agency)->postJson('/api/v1/agency/domains', ['domain' => 'www.alpha.com'])->assertForbidden()->assertJsonPath('code', 'plan_limit_custom_domain');
    }

    public function test_custom_domain_is_verified_only_by_a_matching_dns_record(): void
    {
        $agency = $this->createAgency('alpha-travel', ['plan_key' => 'professional']);
        $owner = $this->ownerOf($agency);
        $records = [];
        $this->app->instance(DnsTxtLookup::class, new class($records) implements DnsTxtLookup
        {
            public function __construct(public array &$records) {}

            public function txtRecords(string $host): array
            {
                return $this->records[$host] ?? [];
            }
        });

        $this->asStaffOf($owner, $agency)->postJson('/api/v1/agency/domains', ['domain' => 'localhost'])->assertUnprocessable();
        $this->asStaffOf($owner, $agency)->postJson('/api/v1/agency/domains', ['domain' => 'evil.travel.test'])->assertUnprocessable()->assertJsonPath('code', 'domain_reserved');

        $domain = $this->asStaffOf($owner, $agency)->postJson('/api/v1/agency/domains', ['domain' => 'WWW.Alpha-Travel.com'])
            ->assertCreated()->assertJsonPath('data.domain', 'www.alpha-travel.com')->assertJsonPath('data.verified', false)->json('data');
        $this->assertSame('_utp-verification.www.alpha-travel.com', $domain['verification']['host']);

        // Not verifiable before DNS is set; the domain does not resolve.
        $this->asStaffOf($owner, $agency)->postJson("/api/v1/agency/domains/{$domain['id']}/verify")->assertOk()->assertJsonPath('data.verified', false);
        $this->getJson('http://www.alpha-travel.com/api/v1/site')->assertNotFound();
        $this->asStaffOf($owner, $agency)->postJson("/api/v1/agency/domains/{$domain['id']}/primary")->assertUnprocessable();

        $records['_utp-verification.www.alpha-travel.com'] = ['some-other-record', $domain['verification']['value']];
        $this->asStaffOf($owner, $agency)->postJson("/api/v1/agency/domains/{$domain['id']}/verify")->assertOk()->assertJsonPath('data.verified', true);
        $this->getJson('http://www.alpha-travel.com/api/v1/site')->assertOk()->assertJsonPath('data.agency.uuid', $agency->uuid);

        $this->asStaffOf($owner, $agency)->postJson("/api/v1/agency/domains/{$domain['id']}/primary")->assertOk()->assertJsonPath('data.is_primary', true);
        $this->assertSame(1, $this->tenant()->runAs($agency, fn () => AgencyDomain::query()->where('is_primary', true)->count()));

        // Duplicate across agencies is refused.
        $other = $this->createAgency('beta-tours', ['plan_key' => 'professional']);
        $this->asStaffOf($this->ownerOf($other), $other)->postJson('/api/v1/agency/domains', ['domain' => 'www.alpha-travel.com'])->assertStatus(409);
    }
}
