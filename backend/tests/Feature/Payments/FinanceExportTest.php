<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\AgencyMembership;
use Illuminate\Testing\TestResponse;

class FinanceExportTest extends PaymentsTestCase
{
    /** @return list<array<string, string>> rows keyed by header */
    private function csv(TestResponse $response): array
    {
        $body = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $lines = array_map(fn ($l) => str_getcsv($l, ',', '"', ''), preg_split('/\r?\n/', trim(substr($body, 3))));
        $headers = array_shift($lines);

        return array_map(fn ($l) => array_combine($headers, $l), $lines);
    }

    private function export(string $type, ?User $user = null, ?string $from = null, ?string $to = null): TestResponse
    {
        return $this->staff($user)->get('/api/v1/agency/exports/'.$type.'?from='.($from ?? now()->subDay()->toDateString()).'&to='.($to ?? now()->toDateString()), ['Accept' => 'text/csv, application/json']);
    }

    public function test_bookings_payments_and_refunds_export_for_the_agency_only(): void
    {
        [$reference, $customer] = $this->acceptedBooking();
        $payRef = $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/payments", [
            'amount' => '1060.58', 'method' => 'bank_transfer', 'external_reference' => '=cmd|calc', 'paid_at' => now()->toDateString(),
        ])->assertCreated()->json('data.reference');
        $refundId = $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/refund-requests"), ['reason' => '+Plans changed'])
            ->assertCreated()->json('data.id');
        $this->staff()->postJson("/api/v1/agency/refunds/{$refundId}/approve", ['payment' => $payRef, 'amount' => '60.58', 'note' => 'Part refund', 'external_reference' => 'REV-1'])->assertOk();
        // Another agency's records never appear.
        $other = $this->createAgency('beta-tours');
        [$otherReference] = $this->acceptedBooking(agency: $other);

        $response = $this->export('bookings')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('alpha-tours-bookings-', (string) $response->headers->get('Content-Disposition'));
        $bookings = $this->csv($response);
        $this->assertSame([$reference], array_column($bookings, 'Reference'));
        $this->assertSame(['1060.58', '1060.58', '60.58', 'Amina Bello'], [$bookings[0]['Total'], $bookings[0]['Paid'], $bookings[0]['Refunded'], $bookings[0]['Contact name']]);
        $this->assertNotContains($otherReference, array_column($bookings, 'Reference'));
        $this->assertArrayNotHasKey('Passport number', $bookings[0]);

        $payments = $this->csv($this->export('payments')->assertOk());
        $this->assertCount(1, $payments);
        $this->assertSame([$payRef, 'succeeded', '1060.58', '60.58', $reference, "'=cmd|calc"],
            [$payments[0]['Reference'], $payments[0]['Status'], $payments[0]['Amount'], $payments[0]['Refunded'], $payments[0]['Booking'], $payments[0]['Bank or other reference']]);
        $this->assertSame(['manual', ''], [$payments[0]['Gateway'], $payments[0]['Mode']]); // test/live applies to gateway payments

        $refunds = $this->csv($this->export('refunds')->assertOk());
        $this->assertSame(['succeeded', '60.58', $payRef, "'+Plans changed", 'REV-1'],
            [$refunds[0]['Status'], $refunds[0]['Amount'], $refunds[0]['Payment'], $refunds[0]['Reason'], $refunds[0]['Bank or other reference']]);

        $this->assertSame(3, AuditLog::query()->where('action', 'report.exported')->where('agency_id', $this->agency->id)->count());
        $this->assertEquals(['type' => 'refunds', 'from' => now()->subDay()->toDateString(), 'to' => now()->toDateString(), 'rows' => 1],
            AuditLog::query()->where('action', 'report.exported')->latest('id')->first()->context);
    }

    public function test_the_date_range_is_in_the_agency_time_zone_and_limited_to_a_year(): void
    {
        [$reference] = $this->acceptedBooking();
        $this->assertSame([], $this->csv($this->export('bookings', null, now()->subDays(10)->toDateString(), now()->subDays(5)->toDateString())->assertOk()));
        $this->assertCount(1, $this->csv($this->export('bookings', null, now()->toDateString(), now()->toDateString())->assertOk()));

        $this->staff()->getJson('/api/v1/agency/exports/bookings?from=2026-01-01&to=2025-01-01')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->staff()->getJson('/api/v1/agency/exports/bookings?from=2024-01-01&to=2025-06-01')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->staff()->getJson('/api/v1/agency/exports/bookings')->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
        $this->staff()->getJson('/api/v1/agency/exports/customers?from=2026-01-01&to=2026-01-02')->assertNotFound();
        $this->assertNotNull($reference);
    }

    public function test_exports_need_reports_and_the_matching_view_permission(): void
    {
        $this->acceptedBooking();
        // Booking officers can see bookings one by one but not bulk-export them.
        $this->export('bookings', $this->staffWithRole($this->agency, 'booking_officer'))->assertForbidden();
        $this->export('payments', $this->staffWithRole($this->agency, 'finance_officer'))->assertOk();

        $role = $this->staff()->postJson('/api/v1/agency/roles', ['name' => 'Reports only', 'permissions' => ['reports.view', 'bookings.view']])->assertCreated()->json('data.id');
        $analyst = User::factory()->create(['email' => 'analyst@alpha.test', 'password' => self::PASSWORD]);
        AgencyMembership::query()->create(['agency_id' => $this->agency->id, 'user_id' => $analyst->id, 'role_id' => $role, 'status' => 'active', 'joined_at' => now()]);
        $this->export('bookings', $analyst)->assertOk();
        $this->export('payments', $analyst)->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->export('refunds', $analyst)->assertForbidden();
        $this->assertSame(2, AuditLog::query()->where('action', 'report.exported')->count()); // refused exports are not logged as exports
    }
}
