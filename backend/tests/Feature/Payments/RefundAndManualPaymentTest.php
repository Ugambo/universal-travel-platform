<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Payments\Models\Payment;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

class RefundAndManualPaymentTest extends PaymentsTestCase
{
    private function recordFull(string $reference, ?User $staff = null): string
    {
        return $this->staff($staff)->postJson("/api/v1/agency/bookings/{$reference}/payments", [
            'amount' => '1060.58', 'method' => 'bank_transfer', 'external_reference' => 'TRF-1', 'paid_at' => now()->toDateString(),
        ])->assertCreated()->json('data.reference');
    }

    public function test_manual_payments_need_permission_and_can_be_voided_but_gateway_payments_cannot(): void
    {
        [$reference] = $this->acceptedBooking();
        $officer = $this->staffWithRole($this->agency, 'booking_officer');
        $finance = $this->staffWithRole($this->agency, 'finance_officer');

        $this->staff($officer)->postJson("/api/v1/agency/bookings/{$reference}/payments", ['amount' => '10', 'method' => 'cash', 'paid_at' => now()->toDateString()])->assertForbidden();
        $this->staff($finance)->postJson("/api/v1/agency/bookings/{$reference}/payments", ['amount' => '10', 'method' => 'card', 'paid_at' => now()->addDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors(['method', 'paid_at']);
        $payRef = $this->recordFull($reference, $finance);
        $this->assertSame('paid', $this->booking($reference)->status);
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'payment.succeeded' && str_contains(implode(' ', $n->lines), 'recorded by the agency'));

        $this->staff($finance)->postJson("/api/v1/agency/payments/{$payRef}/void", [])->assertUnprocessable();
        $this->staff($finance)->postJson("/api/v1/agency/payments/{$payRef}/void", ['reason' => 'Entered twice'])->assertOk()->assertJsonPath('data.status', 'voided');
        $booking = $this->booking($reference);
        $this->assertSame(['awaiting_payment', 'unpaid', '0.00'], [$booking->status, $booking->payment_status, $booking->amount_paid]);
        $this->staff($finance)->postJson("/api/v1/agency/payments/{$payRef}/void", ['reason' => 'again'])->assertConflict()->assertJsonPath('code', 'payment_not_voidable');
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.voided']);

        // Gateway payments are refunded, never voided.
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$other, $customer] = $this->acceptedBooking($this->verifiedCustomer('second@example.com'));
        $this->fakePaystack([$this->paystackVerify('success')]);
        $gwRef = $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$other}/payments"), ['purpose' => 'full', 'gateway' => 'paystack'])->json('data.reference');
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$other}/payments/{$gwRef}/verify"))->assertOk();
        $this->staff($finance)->postJson("/api/v1/agency/payments/{$gwRef}/void", ['reason' => 'x'])->assertConflict()->assertJsonPath('code', 'payment_not_voidable');

        // Payment history is listed for finance staff only.
        $this->staff($finance)->getJson('/api/v1/agency/payments?gateway=paystack')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', $gwRef);
        $this->staff($this->staffWithRole($this->agency, 'content_manager'))->getJson('/api/v1/agency/payments')->assertForbidden();
    }

    public function test_customer_refund_request_and_cancellation_end_in_a_refunded_booking(): void
    {
        [$reference, $customer] = $this->acceptedBooking();
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/refund-requests"), ['reason' => 'Plans changed'])
            ->assertConflict()->assertJsonPath('code', 'nothing_to_refund');
        $payRef = $this->recordFull($reference);

        $requestId = $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/refund-requests"), ['reason' => 'Plans changed'])
            ->assertCreated()->assertJsonPath('data.status', 'requested')->assertJsonMissingPath('data.payment_id')->json('data.id');
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/refund-requests"), ['reason' => 'Again please'])
            ->assertConflict()->assertJsonPath('code', 'refund_request_open');
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'refund.requested');

        // Money taken stays recorded when the booking is cancelled.
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'cancelled'])->assertUnprocessable();
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'cancelled', 'note' => 'Customer cancelled'])->assertOk()
            ->assertJsonPath('data.amount_paid', '1060.58');
        $this->staff()->deleteJson("/api/v1/agency/bookings/{$reference}")->assertConflict()->assertJsonPath('code', 'booking_has_payments');

        $this->staff()->postJson("/api/v1/agency/refunds/{$requestId}/approve", ['payment' => $payRef, 'amount' => '1060.59', 'note' => 'Full refund'])
            ->assertUnprocessable()->assertJsonPath('code', 'refund_exceeds_payment');
        $this->staff()->postJson("/api/v1/agency/refunds/{$requestId}/approve", ['payment' => $payRef, 'amount' => '1060.58', 'note' => 'Full refund', 'external_reference' => 'REV-55'])
            ->assertOk()->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.reason', 'Plans changed');

        $booking = $this->booking($reference);
        $this->assertSame(['refunded', 'refunded', '1060.58'], [$booking->status, $booking->payment_status, $booking->amount_refunded]);
        $this->assertSame('1060.58', $this->payment($payRef)->refunded_amount);
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'refund.succeeded');
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}"))->assertOk()
            ->assertJsonPath('data.refunds.0.status', 'succeeded')->assertJsonMissingPath('data.refunds.0.external_reference');
    }

    public function test_gateway_refunds_are_only_complete_when_the_gateway_says_so(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$reference, $customer] = $this->acceptedBooking();
        $this->fakePaystack([$this->paystackVerify('success')], [
            'https://api.paystack.co/refund' => Http::sequence()
                ->push(['status' => true, 'message' => 'Refund has been queued for processing', 'data' => ['id' => 3018284, 'status' => 'pending', 'amount' => 6058]])
                ->push(['status' => false, 'message' => 'Transaction has been fully reversed'], 400),
            'https://api.paystack.co/refund/3018284' => Http::sequence()
                ->push(['status' => true, 'data' => ['id' => 3018284, 'status' => 'processing']])
                ->push(['status' => true, 'data' => ['id' => 3018284, 'status' => 'processed']]),
        ]);
        $payRef = $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments"), ['purpose' => 'full', 'gateway' => 'paystack'])->json('data.reference');
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments/{$payRef}/verify"))->assertOk();

        $officer = $this->staffWithRole($this->agency, 'booking_officer');
        $this->staff($officer)->postJson("/api/v1/agency/payments/{$payRef}/refunds", ['amount' => '60.58', 'reason' => 'Goodwill'])->assertForbidden();

        $refundId = $this->staff()->postJson("/api/v1/agency/payments/{$payRef}/refunds", ['amount' => '60.58', 'reason' => 'Goodwill'])
            ->assertCreated()->assertJsonPath('data.status', 'processing')->json('data.id');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.paystack.co/refund' && $r['amount'] === 6058 && $r['transaction'] === '4099260516');
        $this->assertSame('0.00', $this->booking($reference)->amount_refunded, 'nothing counted while the gateway is processing');

        // In-flight refunds reduce what can still be refunded.
        $this->staff()->postJson("/api/v1/agency/payments/{$payRef}/refunds", ['amount' => '1000.01', 'reason' => 'More'])
            ->assertUnprocessable()->assertJsonPath('code', 'refund_exceeds_payment');
        // A refund the gateway refuses is recorded as failed.
        $this->staff()->postJson("/api/v1/agency/payments/{$payRef}/refunds", ['amount' => '10', 'reason' => 'More'])
            ->assertStatus(502)->assertJsonPath('code', 'gateway_error');
        $this->assertDatabaseHas('refunds', ['status' => 'failed', 'failure_reason' => 'Paystack returned an error: Transaction has been fully reversed']);

        $this->staff()->postJson("/api/v1/agency/refunds/{$refundId}/refresh")->assertOk()->assertJsonPath('data.status', 'processing');
        $this->staff()->postJson("/api/v1/agency/refunds/{$refundId}/refresh")->assertOk()->assertJsonPath('data.status', 'succeeded');

        $booking = $this->booking($reference);
        // A goodwill refund does not create a new amount to pay.
        $this->assertSame(['paid', 'partially_refunded', '60.58', '0.00'], [$booking->status, $booking->payment_status, $booking->amount_refunded, $booking->outstanding()]);
    }

    public function test_refund_requests_can_be_declined(): void
    {
        [$reference, $customer] = $this->acceptedBooking();
        $this->recordFull($reference);
        $id = $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/refund-requests"), ['reason' => 'Changed my mind', 'amount' => '100'])->json('data.id');
        $this->staff()->postJson("/api/v1/agency/refunds/{$id}/reject", ['note' => 'Non-refundable fare'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->staff()->postJson("/api/v1/agency/refunds/{$id}/reject", ['note' => 'again'])->assertConflict()->assertJsonPath('code', 'refund_not_open');
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'refund.rejected');
        $this->staff()->getJson('/api/v1/agency/refunds?status=rejected')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_payments_are_isolated_between_agencies_and_customers(): void
    {
        [$reference, $customer] = $this->acceptedBooking();
        $payRef = $this->recordFull($reference);

        $other = $this->createAgency('beta-travel');
        $this->staff(agency: $other)->getJson("/api/v1/agency/payments/{$payRef}")->assertNotFound();
        $this->staff(agency: $other)->getJson('/api/v1/agency/payments')->assertOk()->assertJsonCount(0, 'data');
        $this->staff(agency: $other)->postJson("/api/v1/agency/payments/{$payRef}/refunds", ['amount' => '1', 'reason' => 'x'])->assertNotFound();

        // Another customer of the same agency cannot see or verify it.
        $intruder = $this->verifiedCustomer('intruder@example.com');
        $this->as($intruder)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments/{$payRef}/verify"))->assertNotFound();
        $this->as($intruder)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payment-options"))->assertNotFound();

        // The customer sees their payment without internal details.
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}"))->assertOk()
            ->assertJsonPath('data.payments.0.reference', $payRef)
            ->assertJsonPath('data.payments.0.gateway_label', 'Recorded by the agency')
            ->assertJsonMissingPath('data.payments.0.external_reference')
            ->assertJsonMissingPath('data.payments.0.note');
        $this->assertSame(Payment::SUCCEEDED, $this->payment($payRef)->status);
    }
}
