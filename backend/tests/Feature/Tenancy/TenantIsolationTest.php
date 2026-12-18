<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Agencies\Models\AgencySetting;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\Traveller;
use App\Modules\Tenancy\Exceptions\CrossTenantWriteAttempt;
use App\Modules\Tenancy\Exceptions\TenantContextMissing;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Tests\TestCase;

/**
 * Proves that agency A can never read, modify or enumerate agency B's private
 * records — through the API (ids, URLs, headers, search, domains) or the model
 * layer (fail-closed scopes, write guards, DB constraints, queued jobs).
 */
class TenantIsolationTest extends TestCase
{
    private Agency $a;

    private Agency $b;

    private Customer $customerA;

    private Customer $customerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->createAgency('alpha-travel');
        $this->b = $this->createAgency('beta-tours');

        $this->customerA = $this->tenant()->runAs($this->a, fn () => Customer::factory()->create(['email' => 'ada@alpha.example', 'last_name' => 'Alpha', 'passport_number' => 'A1234567']));
        $this->customerB = $this->tenant()->runAs($this->b, fn () => Customer::factory()->create(['email' => 'bob@beta.example', 'last_name' => 'Beta', 'passport_number' => 'B7654321']));
    }

    // ---------------------------------------------------------------- API level

    public function test_staff_list_only_their_own_agencys_customers(): void
    {
        $this->asStaffOf($this->ownerOf($this->a), $this->a)->getJson('/api/v1/agency/customers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->customerA->id);

        // Same result when the tenant comes from the agency's own domain.
        $this->flushHeaders()->actingAs($this->ownerOf($this->b))->getJson($this->onAgency($this->b, 'agency/customers'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->customerB->id);
    }

    public function test_direct_record_ids_of_another_agency_return_404(): void
    {
        $ownerA = $this->ownerOf($this->a);
        $id = $this->customerB->id;

        $this->asStaffOf($ownerA, $this->a)->getJson("/api/v1/agency/customers/{$id}")->assertNotFound();
        $this->asStaffOf($ownerA, $this->a)->putJson("/api/v1/agency/customers/{$id}", ['first_name' => 'Hacked'])->assertNotFound();
        $this->asStaffOf($ownerA, $this->a)->deleteJson("/api/v1/agency/customers/{$id}")->assertNotFound();

        $fresh = $this->tenant()->runAs($this->b, fn () => Customer::query()->find($id));
        $this->assertNotNull($fresh);
        $this->assertNotSame('Hacked', $fresh->first_name);
    }

    public function test_selecting_another_agency_by_header_is_forbidden(): void
    {
        $this->asStaffOf($this->ownerOf($this->a), $this->b)->getJson('/api/v1/agency/customers')
            ->assertForbidden()->assertJsonPath('code', 'not_a_member');

        // A random/non-existent agency id gets the same answer (no enumeration).
        $this->actingAs($this->ownerOf($this->a))->withHeader('X-Agency-Id', '00000000-0000-0000-0000-000000000000')
            ->getJson('/api/v1/agency/customers')->assertForbidden()->assertJsonPath('code', 'not_a_member');
    }

    public function test_using_another_agencys_domain_is_forbidden(): void
    {
        $this->actingAs($this->ownerOf($this->a))->getJson($this->onAgency($this->b, 'agency/customers'))
            ->assertForbidden();

        // The header cannot override a domain-resolved tenant.
        $this->actingAs($this->ownerOf($this->a))->withHeader('X-Agency-Id', $this->a->uuid)
            ->getJson($this->onAgency($this->b, 'agency/customers'))->assertForbidden();

        // On its own domain, a header naming any other agency is refused, not ignored.
        $this->actingAs($this->ownerOf($this->a))->withHeader('X-Agency-Id', $this->b->uuid)
            ->getJson($this->onAgency($this->a, 'agency/customers'))->assertForbidden()->assertJsonPath('code', 'not_a_member');
        $this->actingAs($this->ownerOf($this->a))->withHeader('X-Agency-Id', $this->a->uuid)
            ->getJson($this->onAgency($this->a, 'agency/customers'))->assertOk();
    }

    public function test_search_filters_cannot_reach_other_agencies(): void
    {
        $this->asStaffOf($this->ownerOf($this->a), $this->a)->getJson('/api/v1/agency/customers?search=bob@beta.example')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->asStaffOf($this->ownerOf($this->a), $this->a)->getJson('/api/v1/agency/customers?search=Beta&sort=-last_name&per_page=100')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_domain_operations_cannot_target_another_agencys_domain(): void
    {
        $domainB = $this->tenant()->runAs($this->b, fn () => AgencyDomain::query()->firstOrFail());

        $this->asStaffOf($this->ownerOf($this->a), $this->a)->postJson("/api/v1/agency/domains/{$domainB->id}/primary")->assertNotFound();
        $this->asStaffOf($this->ownerOf($this->a), $this->a)->deleteJson("/api/v1/agency/domains/{$domainB->id}")->assertNotFound();
        $this->asStaffOf($this->ownerOf($this->a), $this->a)->getJson('/api/v1/agency/domains')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.domain', $this->hostOf($this->a));
    }

    public function test_settings_and_audit_logs_are_isolated(): void
    {
        $this->asStaffOf($this->ownerOf($this->a), $this->a)
            ->putJson('/api/v1/agency/settings', ['branding' => ['primary_color' => '#112233']])->assertOk();

        $this->getJson($this->onAgency($this->b, 'site'))->assertJsonPath('data.settings.branding.primary_color', '#0F4C81');
        $this->getJson($this->onAgency($this->a, 'site'))->assertJsonPath('data.settings.branding.primary_color', '#112233');

        $actions = collect($this->asStaffOf($this->ownerOf($this->b), $this->b)->getJson('/api/v1/agency/audit-logs?per_page=100')->assertOk()->json('data'));
        $this->assertTrue($actions->isNotEmpty());
        $this->assertFalse($actions->contains(fn ($row) => ($row['new_values']['branding.primary_color'] ?? null) === '#112233'));
        $this->assertSame(0, AuditLog::query()->where('agency_id', $this->b->id)->where('action', 'agency.settings.updated')->whereJsonContains('new_values->branding.primary_color', '#112233')->count());
    }

    public function test_customers_cannot_cross_agencies(): void
    {
        // Same e-mail registers independently at both agencies (white-label identities).
        $payload = ['first_name' => 'Sam', 'last_name' => 'Same', 'email' => 'sam@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->postJson($this->onAgency($this->a, 'auth/register'), $payload)->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->postJson($this->onAgency($this->b, 'auth/register'), $payload + ['first_name' => 'Samantha'])->assertCreated();

        $samA = User::query()->where('agency_id', $this->a->id)->where('email', 'sam@example.com')->firstOrFail();

        // Customer of A cannot use the portal on B's domain.
        $this->actingAs($samA)->getJson($this->onAgency($this->b, 'customer/profile'))->assertForbidden();
        $this->actingAs($samA)->getJson($this->onAgency($this->a, 'customer/profile'))->assertOk()->assertJsonPath('data.first_name', 'Sam');

        // Customers can never reach the agency admin API.
        $this->actingAs($samA)->getJson($this->onAgency($this->a, 'agency/customers'))->assertForbidden();
    }

    public function test_customer_credentials_only_work_on_their_agency(): void
    {
        $this->postJson($this->onAgency($this->a, 'auth/register'), ['first_name' => 'Only', 'last_name' => 'Alpha', 'email' => 'only@alpha.example', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertCreated();
        $this->app['auth']->forgetGuards();

        $this->postJson($this->onAgency($this->b, 'auth/login'), ['email' => 'only@alpha.example', 'password' => self::PASSWORD, 'portal' => 'customer'])
            ->assertUnprocessable();
        $this->postJson($this->onAgency($this->a, 'auth/login'), ['email' => 'only@alpha.example', 'password' => self::PASSWORD, 'portal' => 'customer'])
            ->assertOk();
    }

    public function test_sensitive_customer_fields_require_permission(): void
    {
        $support = $this->staffWithRole($this->a, 'support_officer');
        $this->asStaffOf($support, $this->a)->getJson("/api/v1/agency/customers/{$this->customerA->id}")
            ->assertOk()->assertJsonPath('data.passport_number', '••••567');

        $this->asStaffOf($this->ownerOf($this->a), $this->a)->getJson("/api/v1/agency/customers/{$this->customerA->id}")
            ->assertOk()->assertJsonPath('data.passport_number', 'A1234567');

        // Stored encrypted at rest.
        $raw = \DB::table('customers')->where('id', $this->customerA->id)->value('passport_number');
        $this->assertNotSame('A1234567', $raw);
    }

    // -------------------------------------------------------------- Model level

    public function test_tenant_scope_fails_closed_without_context(): void
    {
        $this->assertSame(0, Customer::query()->count());
        $this->assertNull(Customer::query()->find($this->customerA->id));
        $this->assertSame(0, AgencySetting::query()->count());

        $this->assertSame(2, app(TenantContext::class)->withoutTenancy(fn () => Customer::query()->count()));
        $this->assertSame(1, $this->tenant()->runAs($this->a, fn () => Customer::query()->count()));
    }

    public function test_writes_without_context_or_for_another_agency_are_refused(): void
    {
        $this->expectException(TenantContextMissing::class);
        Customer::factory()->create();
    }

    public function test_creating_a_record_for_another_agency_is_refused(): void
    {
        $this->expectException(CrossTenantWriteAttempt::class);
        $this->tenant()->runAs($this->a, fn () => Customer::factory()->create(['agency_id' => $this->b->id]));
    }

    public function test_agency_ownership_is_immutable(): void
    {
        $this->expectException(CrossTenantWriteAttempt::class);
        $this->tenant()->runAs($this->a, function () {
            $customer = Customer::query()->findOrFail($this->customerA->id);
            $customer->agency_id = $this->b->id;
            $customer->save();
        });
    }

    public function test_database_rejects_child_rows_pointing_at_another_agencys_parent(): void
    {
        $this->expectException(QueryException::class);
        // A traveller of agency A referencing agency B's customer violates the composite FK.
        $this->tenant()->runAs($this->a, fn () => Traveller::query()->create([
            'customer_id' => $this->customerB->id, 'first_name' => 'X', 'last_name' => 'Y',
        ]));
    }

    public function test_queued_jobs_run_in_the_dispatching_agencys_context(): void
    {
        RecordTenantJob::$seen = [];
        // Block bodies: PendingDispatch dispatches on destruction, which must happen inside runAs().
        $this->tenant()->runAs($this->a, function () {
            RecordTenantJob::dispatch();
        });
        $this->tenant()->runAs($this->b, function () {
            RecordTenantJob::dispatch();
        });
        RecordTenantJob::dispatch();

        $this->assertSame([[$this->a->id, 1], [$this->b->id, 1], [null, 0]], RecordTenantJob::$seen);
    }
}

class RecordTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** @var list<array{0: ?int, 1: int}> */
    public static array $seen = [];

    public function handle(TenantContext $context): void
    {
        self::$seen[] = [$context->id(), Customer::query()->count()];
    }
}
