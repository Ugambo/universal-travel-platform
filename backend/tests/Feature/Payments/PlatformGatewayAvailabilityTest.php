<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;

class PlatformGatewayAvailabilityTest extends PaymentsTestCase
{
    private User $admin;

    private function admin(): static
    {
        $this->reset();

        return $this->actingAs($this->admin);
    }

    public function test_a_gateway_the_platform_stops_offering_cannot_be_enabled_or_used_at_checkout(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$reference, $customer] = $this->acceptedBooking();
        $this->admin = $this->platformAdmin();

        $this->admin()->getJson('/api/v1/admin/payment-gateways')->assertOk()
            ->assertJsonFragment(['gateway' => 'paystack', 'offered' => true, 'agencies_configured' => 1, 'agencies_enabled_test' => 1, 'agencies_enabled_live' => 0]);

        $this->admin()->putJson('/api/v1/admin/settings', ['payment_gateways' => ['paystack' => false, 'unknown' => true]])->assertUnprocessable();
        $this->admin()->putJson('/api/v1/admin/settings', ['payment_gateways' => ['paystack' => false]])->assertOk()
            ->assertJsonPath('data.payment_gateways.paystack', false)->assertJsonPath('data.payment_gateways.stripe', true);
        $this->assertTrue(AuditLog::query()->where('action', 'platform.settings.updated')->exists());

        // Checkout no longer offers it, even though the agency still has it enabled.
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payment-options"))->assertOk()
            ->assertJsonPath('data.gateways', []);
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'full', 'gateway' => 'paystack'])
            ->assertUnprocessable()->assertJsonPath('code', 'gateway_unavailable');

        // The agency sees why, and cannot switch on another gateway the platform does not offer.
        $this->staff()->getJson('/api/v1/agency/payment-gateways')->assertOk()->assertJsonFragment(['gateway' => 'paystack', 'offered' => false]);
        $this->admin()->putJson('/api/v1/admin/settings', ['payment_gateways' => ['stripe' => false]])->assertOk()
            ->assertJsonPath('data.payment_gateways.paystack', false);
        $this->staff()->putJson('/api/v1/agency/payment-gateways/stripe', ['mode' => 'test', 'secret_key' => self::STRIPE_SECRET, 'is_enabled' => true])
            ->assertForbidden()->assertJsonPath('code', 'gateway_not_offered');
        // Keys can still be stored while it is off.
        $this->staff()->putJson('/api/v1/agency/payment-gateways/stripe', ['mode' => 'test', 'secret_key' => self::STRIPE_SECRET])->assertOk();

        $this->admin()->putJson('/api/v1/admin/settings', ['payment_gateways' => ['paystack' => true]])->assertOk();
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payment-options"))->assertOk()
            ->assertJsonPath('data.gateways.0.key', 'paystack');
    }
}
