<?php

namespace Tests\Feature\Payments;

use App\Modules\Payments\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

class WebhookTest extends PaymentsTestCase
{
    private function postRaw(string $url, string $body, array $headers): TestResponse
    {
        $this->reset();

        return $this->call('POST', $url, [], [], [], $this->transformHeadersToServerVars($headers + ['Content-Type' => 'application/json']), $body);
    }

    private function startPayment(string $gateway, string $reference, $customer): string
    {
        return $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'full', 'gateway' => $gateway])
            ->assertCreated()->json('data.reference');
    }

    public function test_paystack_webhook_is_signature_checked_reverified_and_processed_once(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$reference, $customer] = $this->acceptedBooking();
        $this->fakePaystack([$this->paystackVerify('success')]);
        $payRef = $this->startPayment('paystack', $reference, $customer);

        $url = "/api/v1/webhooks/payments/paystack/{$this->agency->uuid}";
        // The body claims an amount of 1; it is ignored in favour of the API's answer.
        $body = json_encode(['event' => 'charge.success', 'data' => ['id' => 4099260516, 'reference' => $payRef, 'amount' => 1, 'status' => 'success']]);

        $this->postRaw($url, $body, [])->assertUnauthorized()->assertJsonPath('code', 'invalid_signature');
        $this->postRaw($url, $body, ['x-paystack-signature' => hash_hmac('sha512', $body, 'sk_test_someone_else')])->assertUnauthorized();
        $this->postRaw($url, $body.' ', ['x-paystack-signature' => hash_hmac('sha512', $body, self::PAYSTACK_SECRET)])->assertUnauthorized(); // tampered
        $this->assertSame(Payment::PENDING, $this->payment($payRef)->status);

        $signature = hash_hmac('sha512', $body, self::PAYSTACK_SECRET);
        $this->postRaw($url, $body, ['x-paystack-signature' => $signature])->assertOk()->assertJson(['status' => 'processed', 'outcome' => 'payment_succeeded']);
        $this->postRaw($url, $body, ['x-paystack-signature' => $signature])->assertOk()->assertJson(['status' => 'duplicate']);

        $this->assertSame('1060.58', $this->booking($reference)->amount_paid);
        $this->assertSame('paid', $this->booking($reference)->status);
        Http::assertSentCount(2); // initialize + one verification
        $this->assertSame(1, DB::table('payment_events')->where('agency_id', $this->agency->id)->count());
        $this->assertSame(1, DB::table('payments')->whereNotNull('receipt_number')->count());
    }

    public function test_a_webhook_cannot_touch_another_agencys_payment(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$reference, $customer] = $this->acceptedBooking();
        $this->fakePaystack([$this->paystackVerify('success')]);
        $payRef = $this->startPayment('paystack', $reference, $customer);

        $other = $this->createAgency('beta-travel');
        $this->gateway('paystack', 'sk_test_beta_secret', agency: $other);
        $body = json_encode(['event' => 'charge.success', 'data' => ['id' => 1, 'reference' => $payRef, 'status' => 'success']]);
        // Correctly signed for agency B, but the payment belongs to agency A.
        $this->postRaw("/api/v1/webhooks/payments/paystack/{$other->uuid}", $body, ['x-paystack-signature' => hash_hmac('sha512', $body, 'sk_test_beta_secret')])
            ->assertOk()->assertJson(['status' => 'processed', 'outcome' => 'unknown_subject']);
        $this->assertSame(Payment::PENDING, $this->payment($payRef)->status);

        $this->postRaw('/api/v1/webhooks/payments/paystack/00000000-0000-0000-0000-000000000000', $body, [])->assertNotFound();
        $this->postRaw("/api/v1/webhooks/payments/stripe/{$other->uuid}", $body, [])->assertNotFound(); // not configured there
        // On an agency domain the URL must name that agency.
        $this->postRaw($this->onAgency($this->agency, "webhooks/payments/paystack/{$other->uuid}"), $body, [])->assertNotFound();
    }

    public function test_stripe_signatures_use_the_signing_secret_and_reject_replays(): void
    {
        $this->gateway('stripe', self::STRIPE_SECRET, self::STRIPE_WHSEC);
        [$reference, $customer] = $this->acceptedBooking();
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_w1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_w1']),
            'https://api.stripe.com/v1/checkout/sessions/cs_test_w1' => Http::response(['id' => 'cs_test_w1', 'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 106058, 'currency' => 'usd', 'payment_intent' => 'pi_w1']),
        ]);
        $payRef = $this->startPayment('stripe', $reference, $customer);
        $url = "/api/v1/webhooks/payments/stripe/{$this->agency->uuid}";
        $body = json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_test_w1', 'client_reference_id' => $payRef]]]);
        $sign = fn (int $t, string $secret = self::STRIPE_WHSEC) => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$body}", $secret);

        $this->postRaw($url, $body, ['Stripe-Signature' => $sign(time(), 'whsec_wrong')])->assertUnauthorized();
        $this->postRaw($url, $body, ['Stripe-Signature' => $sign(time() - 600)])->assertUnauthorized(); // replayed / too old
        $this->postRaw($url, $body, ['Stripe-Signature' => 'v1=abc'])->assertUnauthorized();
        $this->postRaw($url, $body, ['Stripe-Signature' => $sign(time())])->assertOk()->assertJson(['outcome' => 'payment_succeeded']);
        $this->assertSame('paid', $this->booking($reference)->status);
    }

    public function test_flutterwave_webhooks_need_the_secret_hash(): void
    {
        $this->gateway('flutterwave', self::FLW_SECRET, self::FLW_HASH);
        [$reference, $customer] = $this->acceptedBooking();
        Http::fake([
            'https://api.flutterwave.com/v3/payments' => Http::response(['status' => 'success', 'data' => ['link' => 'https://checkout.flutterwave.com/pay/x']]),
            'https://api.flutterwave.com/v3/transactions/verify_by_reference*' => Http::response(['status' => 'success', 'data' => ['id' => 77, 'status' => 'successful', 'amount' => '1060.58', 'currency' => 'USD']]),
        ]);
        $payRef = $this->startPayment('flutterwave', $reference, $customer);
        $url = "/api/v1/webhooks/payments/flutterwave/{$this->agency->uuid}";
        $body = json_encode(['event' => 'charge.completed', 'data' => ['id' => 77, 'tx_ref' => $payRef, 'status' => 'successful']]);

        $this->postRaw($url, $body, ['verif-hash' => 'wrong'])->assertUnauthorized();
        $this->postRaw($url, $body, ['verif-hash' => self::FLW_HASH])->assertOk()->assertJson(['outcome' => 'payment_succeeded']);
        $this->assertSame('77', $this->payment($payRef)->gateway_transaction_id);
    }

    public function test_failed_processing_can_be_retried_by_the_gateway(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$reference, $customer] = $this->acceptedBooking();
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/r', 'access_code' => 'r']]),
            'https://api.paystack.co/transaction/verify/*' => Http::sequence()
                ->push(['status' => false, 'message' => 'Service unavailable'], 503)
                ->push($this->paystackVerify('success')),
        ]);
        $payRef = $this->startPayment('paystack', $reference, $customer);
        $body = json_encode(['event' => 'charge.success', 'data' => ['id' => 9, 'reference' => $payRef, 'status' => 'success']]);
        $headers = ['x-paystack-signature' => hash_hmac('sha512', $body, self::PAYSTACK_SECRET)];
        $url = "/api/v1/webhooks/payments/paystack/{$this->agency->uuid}";

        $this->postRaw($url, $body, $headers)->assertStatus(503)->assertJsonPath('code', 'webhook_processing_failed');
        $this->postRaw($url, $body, $headers)->assertOk()->assertJson(['status' => 'processed', 'outcome' => 'payment_succeeded']);
    }

    public function test_reconciliation_settles_missed_payments_and_closes_abandoned_checkouts(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$paidRef, $customer] = $this->acceptedBooking();
        [$abandonedRef] = $this->acceptedBooking($customer);
        $this->fakePaystack([$this->paystackVerify('success'), $this->paystackVerify('abandoned')]);
        $paid = $this->startPayment('paystack', $paidRef, $customer);
        $abandoned = $this->startPayment('paystack', $abandonedRef, $customer);

        $this->artisan('payments:reconcile')->assertSuccessful(); // too recent: left alone
        Http::assertSentCount(2);

        $this->travel(3)->days();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertSame(Payment::SUCCEEDED, $this->payment($paid)->status);
        $this->assertSame('paid', $this->booking($paidRef)->status);
        $this->assertSame(Payment::CANCELLED, $this->payment($abandoned)->status);
        $this->assertSame('awaiting_payment', $this->booking($abandonedRef)->status);
    }
}
