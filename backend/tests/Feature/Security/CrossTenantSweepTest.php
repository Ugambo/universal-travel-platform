<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Every agency route that names a record is called by another agency's owner with the
 * first agency's real identifiers. Each must answer 404 (the record does not exist for
 * the caller), and none of the first agency's rows may change.
 */
class CrossTenantSweepTest extends TestCase
{
    /** Route parameters that are configuration keys, not records (the caller's own settings). */
    private const KEYS = ['gateway', 'provider', 'service'];

    /** Tables holding agency A's records, compared before and after the sweep. */
    private const TABLES = ['bookings', 'customers', 'destinations', 'package_categories', 'tour_packages', 'hotels', 'visa_services', 'insurance_plans',
        'contact_enquiries', 'quotations', 'payments', 'refunds', 'support_tickets', 'visa_applications', 'visa_application_documents', 'agency_domains', 'agency_user', 'roles'];

    private function insert(string $table, array $row): int
    {
        foreach (['created_at', 'updated_at'] as $column) {
            if (Schema::hasColumn($table, $column)) {
                $row[$column] = now();
            }
        }

        return (int) DB::table($table)->insertGetId($row);
    }

    /** @return array<string, string> route parameter => agency A's identifier */
    private function fixtures(Agency $a): array
    {
        $id = $a->id;
        $customer = $this->insert('customers', ['agency_id' => $id, 'reference' => 'CU-A0001', 'first_name' => 'Ada', 'last_name' => 'A']);
        $booking = $this->insert('bookings', ['agency_id' => $id, 'reference' => 'BK-A0001', 'customer_id' => $customer, 'service_key' => 'packages', 'currency' => 'USD', 'contact_name' => 'Ada A', 'contact_email' => 'ada@a.test']);
        $role = $this->insert('roles', ['agency_id' => $id, 'scope' => 'agency', 'key' => 'custom-a', 'name' => 'Custom A']);
        $staff = User::factory()->create(['email' => 'staff@alpha.test']);
        $membership = $this->insert('agency_user', ['agency_id' => $id, 'user_id' => $staff->id, 'role_id' => $role, 'status' => 'active']);
        $payment = $this->insert('payments', ['agency_id' => $id, 'booking_id' => $booking, 'reference' => 'PAY-A0001', 'gateway' => 'manual', 'purpose' => 'full', 'currency' => 'USD', 'amount' => '100.00', 'status' => 'succeeded', 'actor_type' => 'staff', 'paid_at' => now()]);
        $application = $this->insert('visa_applications', ['agency_id' => $id, 'reference' => 'VA-A0001', 'customer_id' => $customer, 'service_snapshot' => '{}', 'destination_country' => 'AE', 'visa_category' => 'tourist',
            'first_name' => 'Ada', 'last_name' => 'A', 'email' => 'ada@a.test', 'date_of_birth' => '1990-01-01', 'nationality' => 'NG', 'passport_number' => encrypt('A1234567'), 'passport_expiry' => '2030-01-01']);

        return [
            'booking' => 'BK-A0001',
            'customer' => (string) $customer,
            'destination' => (string) $this->insert('destinations', ['agency_id' => $id, 'name' => 'Dubai', 'slug' => 'dubai', 'country_code' => 'AE', 'scope' => 'international']),
            'domain' => (string) DB::table('agency_domains')->where('agency_id', $id)->value('id'),
            'enquiry' => (string) $this->insert('contact_enquiries', ['agency_id' => $id, 'reference' => 'EQ-A0001', 'name' => 'Ada', 'email' => 'ada@a.test', 'message' => 'Hello']),
            'hotel' => (string) $this->insert('hotels', ['agency_id' => $id, 'name' => 'Hotel A', 'slug' => 'hotel-a', 'city' => 'Dubai', 'country_code' => 'AE', 'currency' => 'USD']),
            'insurancePlan' => (string) $this->insert('insurance_plans', ['agency_id' => $id, 'name' => 'Plan A', 'slug' => 'plan-a', 'insurer_name' => 'Insurer', 'currency' => 'USD']),
            'category' => (string) $this->insert('package_categories', ['agency_id' => $id, 'name' => 'City', 'slug' => 'city']),
            'package' => (string) $this->insert('tour_packages', ['agency_id' => $id, 'title' => 'Dubai break', 'slug' => 'dubai-break', 'currency' => 'USD', 'price' => '900.00', 'duration_days' => 4]),
            'payment' => 'PAY-A0001',
            'quotation' => (string) $this->insert('quotations', ['agency_id' => $id, 'booking_id' => $booking, 'reference' => 'QT-A0001', 'version' => 1, 'currency' => 'USD']),
            'refund' => (string) $this->insert('refunds', ['agency_id' => $id, 'booking_id' => $booking, 'payment_id' => $payment, 'reference' => 'RF-A0001', 'currency' => 'USD', 'amount' => '10.00', 'status' => 'requested', 'reason' => 'Test', 'requested_via' => 'staff']),
            'role' => (string) $role,
            'membership' => (string) $membership,
            'reference' => (string) DB::table('support_tickets')->where('id', $this->insert('support_tickets', ['agency_id' => $id, 'reference' => 'SR-A0001', 'subject' => 'Help', 'category' => 'other']))->value('reference'),
            'application' => 'VA-A0001',
            'document' => (string) $this->insert('visa_application_documents', ['agency_id' => $id, 'visa_application_id' => $application, 'original_name' => 'p.pdf', 'disk' => 'local', 'path' => 'x/p.pdf', 'mime_type' => 'application/pdf', 'size' => 10, 'uploaded_by_type' => 'staff']),
            'visaService' => (string) $this->insert('visa_services', ['agency_id' => $id, 'country_code' => 'AE', 'visa_category' => 'tourist', 'name' => 'UAE tourist', 'slug' => 'uae-tourist', 'currency' => 'USD']),
        ];
    }

    private function snapshot(Agency $a): string
    {
        $data = [];
        foreach (self::TABLES as $table) {
            $data[$table] = DB::table($table)->where('agency_id', $a->id)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        }

        return md5(serialize($data));
    }

    public function test_another_agency_cannot_reach_any_record_by_its_identifier(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $alpha = $this->createAgency('alpha-travel');
        $beta = $this->createAgency('beta-tours');
        $ids = $this->fixtures($alpha);
        $before = $this->snapshot($alpha);
        $owner = $this->ownerOf($beta);

        $checked = 0;
        $failures = [];
        foreach (Router::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/agency/') || ! str_contains($route->uri(), '{')) {
                continue;
            }
            $params = $route->parameterNames();
            if (array_intersect($params, self::KEYS)) {
                continue;
            }
            $build = fn (bool $real) => '/'.preg_replace_callback('/\{(\w+)\}/', function ($m) use ($ids, $real, &$failures, $route) {
                if (! isset($ids[$m[1]])) {
                    $failures[] = "{$route->uri()}: no fixture for {{$m[1]}}";
                }

                return $real ? ($ids[$m[1]] ?? 'missing') : (ctype_digit($ids[$m[1]] ?? '') ? '987654' : 'XX-NOPE99');
            }, $route->uri());
            $body = ['status' => 'cancelled', 'note' => 'x', 'reason' => 'x', 'body' => 'x'];

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $call = function (string $path) use ($owner, $beta, $method, $body) {
                    $this->flushHeaders();
                    $this->app['auth']->forgetGuards();

                    return $this->asStaffOf($owner, $beta)->json($method, $path, $body)->status();
                };
                $real = $call($build(true));
                $missing = $call($build(false));
                $checked++;
                // The other agency's record must look exactly like one that does not exist:
                // not found, or refused by validation before any lookup (same for every id).
                if (! in_array($real, [404, 422], true) || $real !== $missing) {
                    $failures[] = "{$method} {$route->uri()}: got {$real} for agency A's record, {$missing} for an unknown one";
                }
            }
        }

        $this->assertSame([], $failures);
        $this->assertGreaterThanOrEqual(55, $checked);
        $this->assertSame($before, $this->snapshot($alpha), "Agency A's records changed during the sweep");
    }

    public function test_a_nested_record_of_another_agency_is_not_reachable_through_an_own_parent(): void
    {
        $alpha = $this->createAgency('alpha-travel');
        $beta = $this->createAgency('beta-tours');
        $ids = $this->fixtures($alpha);
        $betaCustomer = $this->insert('customers', ['agency_id' => $beta->id, 'reference' => 'CU-B0001', 'first_name' => 'Bo', 'last_name' => 'B']);
        $this->insert('visa_applications', ['agency_id' => $beta->id, 'reference' => 'VA-B0001', 'customer_id' => $betaCustomer, 'service_snapshot' => '{}', 'destination_country' => 'AE', 'visa_category' => 'tourist',
            'first_name' => 'Bo', 'last_name' => 'B', 'email' => 'bo@b.test', 'date_of_birth' => '1990-01-01', 'nationality' => 'NG', 'passport_number' => encrypt('B7654321'), 'passport_expiry' => '2030-01-01']);

        $this->asStaffOf($this->ownerOf($beta), $beta)->getJson("/api/v1/agency/visa-applications/VA-B0001/documents/{$ids['document']}")->assertNotFound();
        $this->asStaffOf($this->ownerOf($beta), $beta)->putJson("/api/v1/agency/visa-applications/VA-B0001/documents/{$ids['document']}", ['status' => 'accepted'])->assertNotFound();
    }
}
