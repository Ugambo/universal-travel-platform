<?php

namespace Tests\Feature\Payments;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Payments\Models\PaymentGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class GatewaySettingsTest extends PaymentsTestCase
{
    public function test_credentials_are_validated_encrypted_and_never_returned(): void
    {
        $url = '/api/v1/agency/payment-gateways/paystack';
        $this->staff()->putJson($url, ['mode' => 'test', 'secret_key' => 'sk_live_wrongmode123'])
            ->assertUnprocessable()->assertJsonPath('code', 'secret_mode_mismatch');
        $this->staff()->putJson($url, ['is_enabled' => true])->assertUnprocessable()->assertJsonPath('code', 'gateway_not_configured');
        $this->staff()->putJson($url, ['currencies' => ['EUR']])->assertUnprocessable()->assertJsonPath('code', 'currency_not_supported');

        $response = $this->staff()->putJson($url, ['mode' => 'test', 'secret_key' => self::PAYSTACK_SECRET, 'public_key' => 'pk_test_abc', 'is_enabled' => true])
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.is_enabled', true)
            ->assertJsonPath('data.secret_key_hint', '…1234');
        $this->assertStringNotContainsString(self::PAYSTACK_SECRET, $response->getContent());
        $this->assertStringEndsWith("/api/v1/webhooks/payments/paystack/{$this->agency->uuid}", $response->json('data.webhook_url'));

        $raw = DB::table('payment_gateways')->where('agency_id', $this->agency->id)->value('secret_key');
        $this->assertStringNotContainsString(self::PAYSTACK_SECRET, $raw, 'stored encrypted');
        $this->assertSame(self::PAYSTACK_SECRET, $this->tenant()->runAs($this->agency, fn () => PaymentGateway::query()->first()->secret_key));

        // Saving other fields keeps the stored secret.
        $this->staff()->putJson($url, ['public_key' => 'pk_test_new'])->assertOk()->assertJsonPath('data.secret_key_hint', '…1234');
        // Switching to live with a test key is refused.
        $this->staff()->putJson($url, ['mode' => 'live'])->assertUnprocessable()->assertJsonPath('code', 'secret_mode_mismatch');

        $list = $this->staff()->getJson('/api/v1/agency/payment-gateways')->assertOk()->assertJsonCount(3, 'data');
        $this->assertStringNotContainsString(self::PAYSTACK_SECRET, $list->getContent());
        $audit = DB::table('audit_logs')->where('action', 'payment_gateway.updated')->get()->toJson();
        $this->assertStringNotContainsString(self::PAYSTACK_SECRET, $audit);
        $this->assertStringContainsString('secret_key', $audit, 'records that the secret changed, not its value');
    }

    public function test_only_gateway_managers_can_see_or_change_credentials(): void
    {
        foreach (['booking_officer', 'finance_officer', 'travel_manager'] as $role) {
            $user = $this->staffWithRole($this->agency, $role);
            $this->staff($user)->getJson('/api/v1/agency/payment-gateways')->assertForbidden();
            $this->staff($user)->putJson('/api/v1/agency/payment-gateways/stripe', ['secret_key' => self::STRIPE_SECRET])->assertForbidden();
        }
        $this->staff()->putJson('/api/v1/agency/payment-gateways/unknown', [])->assertNotFound();
    }

    public function test_live_mode_needs_a_verified_agency(): void
    {
        $pending = $this->createAgency('beta-travel', ['status' => Agency::STATUS_PENDING]);
        $this->staff(agency: $pending)->putJson('/api/v1/agency/payment-gateways/stripe', ['mode' => 'live', 'secret_key' => 'sk_live_abc123'])
            ->assertForbidden()->assertJsonPath('code', 'agency_not_verified');
        $this->staff()->putJson('/api/v1/agency/payment-gateways/stripe', ['mode' => 'live', 'secret_key' => 'sk_live_abc123'])->assertOk()->assertJsonPath('data.mode', 'live');
    }

    public function test_connection_check_calls_the_gateway_with_the_agencys_own_key(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        Http::fake(['https://api.paystack.co/transaction*' => Http::sequence()
            ->push(['status' => true, 'data' => []])
            ->push(['status' => false, 'message' => 'Invalid key'], 401)]);

        $this->staff()->postJson('/api/v1/agency/payment-gateways/paystack/check')->assertOk()->assertJsonPath('data.last_check_ok', true);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer '.self::PAYSTACK_SECRET));
        $this->staff()->postJson('/api/v1/agency/payment-gateways/paystack/check')->assertOk()
            ->assertJsonPath('data.last_check_ok', false)
            ->assertJsonPath('data.last_check_message', "Paystack rejected the agency's API key. Check the payment gateway settings.");
    }

    public function test_bank_transfer_instructions_are_a_payments_setting(): void
    {
        $finance = $this->staffWithRole($this->agency, 'finance_officer');
        $this->staff($finance)->putJson('/api/v1/agency/settings', ['payments' => ['bank_transfer_instructions' => 'Pay into Example Bank 0123456789']])->assertForbidden();
        $this->staff()->putJson('/api/v1/agency/settings', ['payments' => ['bank_transfer_instructions' => 'Pay into Example Bank 0123456789']])
            ->assertOk()->assertJsonPath('data.payments.bank_transfer_instructions', 'Pay into Example Bank 0123456789');
        // Not part of the public site payload.
        $this->getJson($this->onAgency($this->agency, 'site'))->assertOk()->assertJsonMissingPath('data.settings.payments');
    }
}
