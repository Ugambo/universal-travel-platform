<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Visa\Models\VisaApplication;
use Illuminate\Support\Facades\Notification;

class VisaFeePaymentTest extends PaymentsTestCase
{
    /** @return array{0: string, 1: User} application reference and its customer */
    private function application(): array
    {
        $this->staff()->putJson('/api/v1/agency/services/visa_assistance', ['is_enabled' => true])->assertOk();
        $this->staff()->postJson('/api/v1/agency/visa-services', [
            'name' => 'UK Standard Visitor Visa', 'country_code' => 'gb', 'visa_category' => 'tourist',
            'short_description' => 'Help preparing a UK visitor visa application.', 'requirements' => [['label' => 'Passport bio page', 'required' => true]],
            'service_fee' => '150.00', 'government_fee' => '127.00', 'currency' => 'USD', 'status' => 'published',
        ])->assertCreated();
        $customer = $this->verifiedCustomer();
        $reference = $this->as($customer)->postJson($this->onAgency($this->agency, 'customer/visa-applications'), [
            'visa_service' => 'uk-standard-visitor-visa', 'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => 'amina@example.com',
            'date_of_birth' => '1990-04-12', 'nationality' => 'ng', 'passport_number' => 'A12345678', 'passport_expiry' => now()->addYears(3)->toDateString(),
            'travel_date' => now()->addMonths(2)->toDateString(), 'purpose' => 'Holiday in London.',
            'gender' => 'female', 'phone' => '+234 803 000 0000', 'home_address' => '12 Kofar Soro Road, Katsina', 'place_of_birth' => 'Katsina, Nigeria',
            'occupation' => 'Teacher', 'passport_issuing_country' => 'ng', 'passport_issue_date' => now()->subYears(2)->toDateString(),
            'funding_source' => 'self', 'previous_refusal' => false,
        ])->assertCreated()->json('data.reference');

        return [$reference, $customer];
    }

    public function test_staff_request_fees_and_the_customer_pays_them_online_with_server_verification(): void
    {
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        [$app, $customer] = $this->application();
        $url = "/api/v1/agency/visa-applications/{$app}/fee-request";

        $this->staff()->postJson($url, ['service_fee' => 0, 'government_fee' => 0])->assertUnprocessable()->assertJsonValidationErrors('service_fee');
        $this->staff($this->staffWithRole($this->agency, 'support_officer'))->postJson($url, ['service_fee' => 150])->assertForbidden();

        $fee = $this->staff()->postJson($url, ['service_fee' => '150', 'government_fee' => '130.00'])->assertOk()
            ->assertJsonPath('data.fee_booking.status', 'quotation_sent')->assertJsonPath('data.fee_booking.currency', 'USD')
            ->json('data.fee_booking.reference');
        $this->staff()->postJson($url, ['service_fee' => '150'])->assertConflict()->assertJsonPath('code', 'visa_fees_already_requested');
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'quotation.sent');
        $this->assertDatabaseHas('audit_logs', ['action' => 'visa.fees_requested']);

        // The customer reviews and accepts the quotation for their visa fees...
        $booking = $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$fee}"))->assertOk()
            ->assertJsonPath('data.service_key', 'visa_assistance')->assertJsonPath('data.destination_text', class_exists(\Locale::class) ? 'United Kingdom' : 'GB')->assertJsonPath('data.quotations.0.total', '280.00')->json('data');
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$fee}/quotations/{$booking['quotations'][0]['id']}/respond"), ['accept' => true])->assertOk();
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/visa-applications/{$app}"))->assertOk()
            ->assertJsonPath('data.fee_booking.status', 'awaiting_payment')->assertJsonPath('data.fee_booking.outstanding', '280.00');

        // ...and pays through the same verified checkout as any booking: only the gateway's answer counts.
        $this->fakePaystack([$this->paystackVerify('success', amount: 28000, currency: 'USD')]);
        $payRef = $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$fee}/payments"), ['purpose' => 'full', 'gateway' => 'paystack'])
            ->assertCreated()->json('data.reference');
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/visa-applications/{$app}"))->assertJsonPath('data.fee_booking.payment_status', 'unpaid');
        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$fee}/payments/{$payRef}/verify"))->assertOk()
            ->assertJsonPath('data.payment.status', 'succeeded');

        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/visa-applications/{$app}"))->assertOk()
            ->assertJsonPath('data.fee_booking.payment_status', 'paid')->assertJsonPath('data.fee_booking.outstanding', '0.00');
        $this->staff()->getJson("/api/v1/agency/visa-applications/{$app}")->assertJsonPath('data.fee_booking.amount_paid', '280.00');
    }

    public function test_fees_can_be_requested_again_only_after_the_fee_booking_is_cancelled_and_never_across_agencies(): void
    {
        [$app] = $this->application();
        $url = "/api/v1/agency/visa-applications/{$app}/fee-request";
        $fee = $this->staff()->postJson($url, ['service_fee' => '150'])->assertOk()->json('data.fee_booking.reference');
        $this->staff()->postJson("/api/v1/agency/bookings/{$fee}/status", ['status' => 'cancelled', 'note' => 'Wrong amount'])->assertOk();
        $second = $this->staff()->postJson($url, ['service_fee' => '175'])->assertOk()->json('data.fee_booking.reference');
        $this->assertNotSame($fee, $second);

        $other = $this->createAgency('beta-tours');
        $this->staff(agency: $other)->postJson($url, ['service_fee' => '1'])->assertNotFound();

        // Closed applications cannot get new fee requests.
        $this->tenant()->runAs($this->agency, fn () => VisaApplication::query()->where('reference', $app)->update(['status' => 'cancelled']));
        $this->staff()->postJson("/api/v1/agency/bookings/{$second}/status", ['status' => 'cancelled', 'note' => 'Withdrawn'])->assertOk();
        $this->staff()->postJson($url, ['service_fee' => '150'])->assertConflict()->assertJsonPath('code', 'visa_application_closed');
    }
}
