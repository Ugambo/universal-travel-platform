<?php

namespace Tests\Feature\Payments;

use App\Modules\Bookings\Notifications\BookingMessage;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

class OnlinePaymentTest extends PaymentsTestCase
{
    public function test_customer_pays_with_paystack_and_only_the_gateways_answer_counts(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$reference, $customer] = $this->acceptedBooking();
        $this->fakePaystack([$this->paystackVerify('abandoned'), $this->paystackVerify('success')]);

        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payment-options"))->assertOk()
            ->assertJsonPath('data.payable', true)
            ->assertJsonPath('data.options', [['purpose' => 'full', 'amount' => '1060.58']])
            ->assertJsonPath('data.gateways.0.key', 'paystack')
            ->assertJsonPath('data.gateways.0.test_mode', true);

        // The browser cannot choose the amount.
        $start = $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'full', 'gateway' => 'paystack', 'amount' => '1.00'])
            ->assertCreated()->assertJsonPath('data.checkout_url', 'https://checkout.paystack.com/0peioxfhpn');
        $payRef = $start->json('data.reference');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.paystack.co/transaction/initialize'
            && $r['amount'] === 106058 && $r['currency'] === 'USD' && $r['reference'] === $payRef && $r['email'] === 'amina@example.com'
            && str_contains($r['callback_url'], "/account/bookings/{$reference}/payment?payment={$payRef}")
            && $r->hasHeader('Authorization', 'Bearer '.self::PAYSTACK_SECRET));

        // Starting again reuses the open checkout instead of creating a second charge.
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'full', 'gateway' => 'paystack'])
            ->assertCreated()->assertJsonPath('data.reference', $payRef);
        Http::assertSentCount(1);

        // Customer comes back before paying: still pending, nothing counted.
        $verify = $this->onAgency($this->agency, "customer/bookings/{$reference}/payments/{$payRef}/verify");
        $this->as($customer)->postJson($verify)->assertOk()->assertJsonPath('data.payment.status', 'pending')->assertJsonPath('data.booking.status', 'awaiting_payment');

        // After paying, the server's verification marks it paid.
        $this->as($customer)->postJson($verify)->assertOk()
            ->assertJsonPath('data.payment.status', 'succeeded')
            ->assertJsonPath('data.payment.receipt_number', 'RCT-'.now()->year.'-000001')
            ->assertJsonMissingPath('data.payment.gateway_transaction_id')
            ->assertJsonPath('data.booking.status', 'paid')
            ->assertJsonPath('data.booking.payment_status', 'paid')
            ->assertJsonPath('data.booking.amount_paid', '1060.58')
            ->assertJsonPath('data.booking.outstanding', '0.00');
        $payment = $this->payment($payRef);
        $this->assertSame('4099260516', $payment->gateway_transaction_id);
        $this->assertSame('card', $payment->method);

        // Verifying a settled payment does not call the gateway again or issue a second receipt.
        $this->as($customer)->postJson($verify)->assertOk()->assertJsonPath('data.payment.receipt_number', 'RCT-'.now()->year.'-000001');
        Http::assertSentCount(3);

        $history = $this->tenant()->runAs($this->agency, fn () => $this->booking($reference)->history()->get());
        $this->assertSame(['paid', 'system'], [$history->last()->to_status, $history->last()->actor_type]);
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n, $c, AnonymousNotifiable $to) => $n->event === 'payment.succeeded' && $to->routes['mail'] === 'amina@example.com');
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n, $c, AnonymousNotifiable $to) => $n->event === 'payment.succeeded' && $to->routes['mail'] === 'info@alpha-tours.test');
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.succeeded', 'agency_id' => $this->agency->id]);

        // Paid, not confirmed: staff confirm it.
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'confirmed'])->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payment-options"))->assertOk()->assertJsonPath('data.payable', false);
    }

    public function test_a_mismatched_or_failed_gateway_answer_is_never_counted(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$reference, $customer] = $this->acceptedBooking();
        $this->fakePaystack([$this->paystackVerify('success', amount: 100), $this->paystackVerify('failed')]);

        $start = fn () => $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'full', 'gateway' => 'paystack'])->json('data.reference');
        $first = $start();
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments/{$first}/verify"))->assertOk()
            ->assertJsonPath('data.payment.status', 'needs_review')
            ->assertJsonPath('data.booking.status', 'awaiting_payment')
            ->assertJsonPath('data.booking.amount_paid', '0.00');
        $this->assertStringContainsString('amount 1.00 instead of 1060.58', $this->payment($first)->failure_reason);
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'payment.needs_review');

        $second = $start();
        $this->assertNotSame($first, $second);
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments/{$second}/verify"))->assertOk()
            ->assertJsonPath('data.payment.status', 'failed');
        $this->assertNull($this->payment($second)->receipt_number);
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'payment.failed');
        $this->assertSame('unpaid', $this->booking($reference)->payment_status);
    }

    public function test_deposit_then_balance_with_stripe_and_the_confirmation_rule(): void
    {
        $this->gateway('stripe', self::STRIPE_SECRET, self::STRIPE_WHSEC);
        [$reference, $customer] = $this->acceptedBooking();

        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/payment-request", ['deposit_amount' => '1060.58'])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_deposit');
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/payment-request", ['deposit_amount' => '300'])
            ->assertOk()->assertJsonPath('data.deposit_amount', '300.00')->assertJsonPath('data.allowed_transitions', ['cancelled']);
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'payment.requested');
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'confirmed'])->assertConflict()->assertJsonPath('code', 'deposit_not_received');

        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payment-options"))->assertOk()
            ->assertJsonPath('data.options', [['purpose' => 'deposit', 'amount' => '300.00'], ['purpose' => 'full', 'amount' => '1060.58']]);

        // The deposit arrives by bank transfer and is recorded by the agency.
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/payments", ['amount' => '300', 'method' => 'bank_transfer', 'external_reference' => 'TRF-889', 'paid_at' => now()->toDateString()])
            ->assertCreated()->assertJsonPath('data.gateway', 'manual')->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.purpose', 'deposit');
        $this->staff()->getJson("/api/v1/agency/bookings/{$reference}")->assertOk()
            ->assertJsonPath('data.status', 'awaiting_payment')->assertJsonPath('data.payment_status', 'partially_paid')
            ->assertJsonPath('data.deposit_met', true)->assertJsonPath('data.outstanding', '760.58');
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'confirmed'])->assertOk()->assertJsonPath('data.status', 'confirmed');

        // Balance online through Stripe Checkout.
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_a1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_a1', 'payment_status' => 'unpaid', 'status' => 'open']),
            'https://api.stripe.com/v1/checkout/sessions/cs_test_a1' => Http::response(['id' => 'cs_test_a1', 'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 76058, 'currency' => 'usd', 'payment_intent' => 'pi_3Abc']),
        ]);
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payment-options"))->assertJsonPath('data.options', [['purpose' => 'balance', 'amount' => '760.58']]);
        $payRef = $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'balance', 'gateway' => 'stripe'])
            ->assertCreated()->assertJsonPath('data.checkout_url', 'https://checkout.stripe.com/c/pay/cs_test_a1')->json('data.reference');
        Http::assertSent(function (HttpRequest $r) use ($payRef) {
            parse_str($r->body(), $form);

            return $r->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && $r->hasHeader('Idempotency-Key', "checkout-{$payRef}")
                && $r->hasHeader('Content-Type', 'application/x-www-form-urlencoded')
                && $form['line_items'][0]['price_data']['unit_amount'] === '76058'
                && $form['line_items'][0]['price_data']['currency'] === 'usd'
                && $form['client_reference_id'] === $payRef;
        });

        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments/{$payRef}/verify"))->assertOk()
            ->assertJsonPath('data.payment.status', 'succeeded')
            ->assertJsonPath('data.booking.status', 'confirmed')
            ->assertJsonPath('data.booking.payment_status', 'paid')
            ->assertJsonPath('data.booking.outstanding', '0.00');
        $this->assertSame('pi_3Abc', $this->payment($payRef)->gateway_transaction_id);

        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/payments", ['amount' => '1', 'method' => 'cash', 'paid_at' => now()->toDateString()])
            ->assertUnprocessable()->assertJsonPath('code', 'amount_exceeds_outstanding');
    }

    public function test_flutterwave_checkout_and_verification_by_reference(): void
    {
        $this->gateway('flutterwave', self::FLW_SECRET, self::FLW_HASH);
        [$reference, $customer] = $this->acceptedBooking();
        Http::fake([
            'https://api.flutterwave.com/v3/payments' => Http::response(['status' => 'success', 'message' => 'Hosted Link', 'data' => ['link' => 'https://checkout.flutterwave.com/v3/hosted/pay/f8a1']]),
            'https://api.flutterwave.com/v3/transactions/verify_by_reference*' => Http::response(['status' => 'success', 'data' => [
                'id' => 288200108, 'tx_ref' => 'x', 'status' => 'successful', 'amount' => 1060.58, 'currency' => 'USD', 'payment_type' => 'card', 'processor_response' => 'Approved', 'created_at' => '2026-12-18T10:00:00.000Z',
            ]]),
        ]);
        $payRef = $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'full', 'gateway' => 'flutterwave'])
            ->assertCreated()->json('data.reference');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.flutterwave.com/v3/payments' && $r['amount'] === '1060.58' && $r['tx_ref'] === $payRef);
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments/{$payRef}/verify"))
            ->assertOk()->assertJsonPath('data.payment.status', 'succeeded')->assertJsonPath('data.booking.status', 'paid');
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api.flutterwave.com/v3/transactions/verify_by_reference?tx_ref='.$payRef));
    }

    public function test_gateway_errors_are_reported_without_leaking_keys_and_nothing_is_marked_paid(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$reference, $customer] = $this->acceptedBooking();
        Http::fake(['https://api.paystack.co/*' => Http::response(['status' => false, 'message' => 'Currency not supported by merchant'], 400)]);

        $response = $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'full', 'gateway' => 'paystack'])
            ->assertStatus(502)->assertJsonPath('code', 'gateway_error')->assertJsonPath('message', 'Paystack returned an error: Currency not supported by merchant');
        $this->assertStringNotContainsString(self::PAYSTACK_SECRET, $response->getContent());
        $this->assertSame('awaiting_payment', $this->booking($reference)->status);
        $this->assertDatabaseHas('payments', ['status' => 'failed', 'agency_id' => $this->agency->id]);

        // Gateways that are not enabled, or not configured, are not offered.
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'full', 'gateway' => 'stripe'])
            ->assertUnprocessable()->assertJsonPath('code', 'gateway_unavailable');
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'deposit', 'gateway' => 'paystack'])
            ->assertUnprocessable()->assertJsonPath('code', 'payment_option_unavailable');
    }

    public function test_bookings_that_are_not_awaiting_payment_cannot_be_paid(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        $customer = $this->verifiedCustomer();
        $reference = $this->as($customer)->postJson($this->onAgency($this->agency, 'bookings'), [
            'package_slug' => 'dubai-city-break', 'adults' => 1, 'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => $customer->email,
        ])->assertCreated()->json('data.reference');
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payment-options"))->assertOk()
            ->assertJsonPath('data.payable', false)->assertJsonPath('data.gateways', []);
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'full', 'gateway' => 'paystack'])
            ->assertConflict()->assertJsonPath('code', 'booking_not_payable');
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/payments", ['amount' => '10', 'method' => 'cash', 'paid_at' => now()->toDateString()])
            ->assertConflict()->assertJsonPath('code', 'booking_not_payable');
    }
}
