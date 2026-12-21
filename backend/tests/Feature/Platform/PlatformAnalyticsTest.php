<?php

namespace Tests\Feature\Platform;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Customers\Models\Customer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\Refund;
use App\Modules\Platform\Models\AgencySubscription;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PlatformAnalyticsTest extends TestCase
{
    private int $seq = 0;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function booking(Agency $agency, Carbon $at, string $service = 'packages', string $currency = 'USD'): Booking
    {
        return $this->tenant()->runAs($agency, function () use ($agency, $at, $service, $currency) {
            $customer = Customer::factory()->create();
            $booking = (new Booking)->forceFill([
                'reference' => 'BK-T'.(++$this->seq), 'customer_id' => $customer->id, 'service_key' => $service, 'status' => 'enquiry',
                'currency' => $currency, 'contact_name' => 'Test Contact', 'contact_email' => "c{$this->seq}@example.com", 'agency_id' => $agency->id,
            ]);
            $booking->created_at = $at;
            $booking->save();

            return $booking;
        });
    }

    private function payment(Booking $booking, string $gateway, ?string $mode, string $amount, string $status = Payment::SUCCEEDED, ?Carbon $paidAt = null, ?string $currency = null): Payment
    {
        return $this->tenant()->runAs(Agency::query()->find($booking->agency_id), fn () => tap((new Payment)->forceFill([
            'booking_id' => $booking->id, 'reference' => 'PAY-T'.(++$this->seq), 'gateway' => $gateway, 'mode' => $mode, 'purpose' => 'full',
            'currency' => $currency ?? $booking->currency, 'amount' => $amount, 'status' => $status, 'actor_type' => 'staff',
            'paid_at' => $status === Payment::SUCCEEDED ? ($paidAt ?? now()->subDay()) : null,
        ]))->save());
    }

    private function refund(Payment $payment, string $amount): void
    {
        $this->tenant()->runAs(Agency::query()->find($payment->agency_id), fn () => (new Refund)->forceFill([
            'booking_id' => $payment->booking_id, 'payment_id' => $payment->id, 'reference' => 'RF-T'.(++$this->seq), 'currency' => $payment->currency,
            'amount' => $amount, 'status' => Refund::SUCCEEDED, 'reason' => 'Test', 'requested_via' => 'staff', 'completed_at' => now()->subHours(2),
        ])->save());
    }

    private function subscription(Agency $agency, array $values): void
    {
        $this->tenant()->runAs($agency, fn () => AgencySubscription::query()->whereIn('status', AgencySubscription::USABLE)->firstOrFail()->forceFill($values)->save());
    }

    public function test_overview_reports_live_figures_and_keeps_test_payments_apart(): void
    {
        Carbon::setTestNow('2026-12-21 12:00:00');
        $alpha = $this->createAgency('alpha-travel');
        $beta = $this->createAgency('beta-tours');
        $this->createAgency('gamma-trips', ['status' => Agency::STATUS_SUSPENDED]);

        $a1 = $this->booking($alpha, now()->subDays(2));
        $a2 = $this->booking($alpha, now()->subDays(10), 'flights');
        $this->booking($alpha, now()->subDays(10), 'flights');
        $old = $this->booking($alpha, now()->subDays(40));
        $b1 = $this->booking($beta, now()->subDays(1), 'hotels', 'NGN');

        $live = $this->payment($a1, 'paystack', 'live', '100.00');
        $this->payment($a2, Payment::MANUAL, null, '50.00');
        $this->payment($a2, 'stripe', 'test', '999.00');                         // sandbox: never counted as money
        $this->payment($a2, 'stripe', 'live', '75.00', Payment::FAILED);          // failed: not collected
        $this->payment($old, 'paystack', 'live', '400.00', paidAt: now()->subDays(40)); // outside the 30-day range
        $this->payment($b1, 'flutterwave', 'live', '20000.00');
        $this->refund($live, '30.00');

        $this->subscription($alpha, ['status' => AgencySubscription::STATUS_ACTIVE, 'billing_cycle' => 'monthly', 'price' => '49.00', 'currency' => 'USD', 'ends_at' => now()->addDays(5)]);
        $this->subscription($beta, ['status' => AgencySubscription::STATUS_ACTIVE, 'billing_cycle' => 'annual', 'price' => '120.00', 'currency' => 'USD', 'ends_at' => now()->addMonths(6), 'cancel_requested_at' => now()]);

        $this->asStaffOf($this->ownerOf($beta), $beta)->postJson('/api/v1/agency/support-requests', [
            'subject' => 'Checkout broken', 'category' => 'payments', 'priority' => 'urgent', 'message' => 'Customers cannot pay.',
        ])->assertCreated();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        $res = $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/overview?range=30d')->assertOk();

        $res->assertJsonPath('data.agencies.total', 3)
            ->assertJsonPath('data.agencies.active', 2)
            ->assertJsonPath('data.agencies.suspended', 1)
            ->assertJsonPath('data.agencies.new', 3)
            ->assertJsonPath('data.bookings.total', 5)
            ->assertJsonPath('data.bookings.new', 4)
            ->assertJsonPath('data.bookings.by_service.0', ['service_key' => 'flights', 'label' => 'Flight Reservations', 'count' => 2])
            ->assertJsonPath('data.customers.total', 5)
            ->assertJsonPath('data.payments.collected', [
                ['currency' => 'NGN', 'amount' => '20000.00', 'payments' => 1],
                ['currency' => 'USD', 'amount' => '150.00', 'payments' => 2],
            ])
            ->assertJsonPath('data.payments.test_mode', [['currency' => 'USD', 'amount' => '999.00', 'payments' => 1]])
            ->assertJsonPath('data.payments.refunded', [['currency' => 'USD', 'amount' => '30.00', 'payments' => 1]])
            ->assertJsonPath('data.subscriptions.renewals_due', 1)
            ->assertJsonPath('data.subscriptions.trials_ending', 1)
            ->assertJsonPath('data.subscriptions.cancelling', 1)
            ->assertJsonPath('data.subscriptions.recorded_monthly_value', [['currency' => 'USD', 'monthly_equivalent' => '59.00', 'subscriptions' => 2]])
            ->assertJsonPath('data.attention.support_unassigned', 1)
            ->assertJsonPath('data.attention.support_urgent', 1)
            ->assertJsonPath('data.top_agencies.0.name', 'Alpha Travel')
            ->assertJsonPath('data.top_agencies.0.bookings', 3)
            ->assertJsonPath('data.top_agencies.0.collected', [['currency' => 'USD', 'amount' => '150.00']])
            ->assertJsonPath('data.top_agencies.1.collected', [['currency' => 'NGN', 'amount' => '20000.00']]);

        $gateways = collect($res->json('data.payments.by_gateway'))->keyBy('gateway');
        $this->assertSame(['manual', 'flutterwave', 'paystack'], collect(['manual', 'flutterwave', 'paystack'])->filter(fn ($g) => $gateways->has($g))->values()->all());
        $this->assertFalse($gateways->has('stripe'));
        $trend = collect($res->json('data.bookings.trend'));
        $this->assertCount(30, $trend);
        $this->assertSame(4, $trend->sum('count'));
        $this->assertSame(2, $trend->firstWhere('start', '2026-12-11')['count']);

        // A year by month: twelve buckets, every booking counted once.
        $year = $this->getJson('/api/v1/admin/overview?range=12m')->assertOk();
        $this->assertCount(12, $year->json('data.bookings.trend'));
        $this->assertSame(5, collect($year->json('data.bookings.trend'))->sum('count'));
        $this->assertSame('month', $year->json('data.range.bucket'));
        $this->assertCount(13, $this->getJson('/api/v1/admin/overview?range=90d')->json('data.bookings.trend'));
        $this->getJson('/api/v1/admin/overview?range=all')->assertUnprocessable();
    }

    public function test_overview_needs_the_dashboard_permission_and_is_not_open_to_agencies(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $this->asStaffOf($this->ownerOf($agency), $agency)->getJson('/api/v1/admin/overview')->assertForbidden();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/overview')->assertOk()->assertJsonPath('data.range.key', '30d');
    }
}
