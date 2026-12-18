<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Identity\Services\EmailVerificationService;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentGateway;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Shared set-up for payment tests. Gateway HTTP calls are faked with the
 * response shapes documented by each provider; stray requests fail the test,
 * so nothing here can reach a real gateway.
 */
abstract class PaymentsTestCase extends TestCase
{
    protected Agency $agency;

    protected const PAYSTACK_SECRET = 'sk_test_'.'paystack0000000000001234';

    protected const STRIPE_SECRET = 'sk_test_'.'stripe00000000000005678';

    protected const STRIPE_WHSEC = 'whsec_'.'test_signing_secret_9999';

    protected const FLW_SECRET = 'FLWSECK_TEST-'.'flutterwave000000-X';

    protected const FLW_HASH = 'my-flutterwave-secret-hash';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->agency = $this->createAgency('alpha-tours');
        $this->staff()->postJson('/api/v1/agency/packages', [
            'title' => 'Dubai City Break', 'price' => '1500', 'duration_days' => 5, 'status' => 'published',
        ])->assertCreated();
        $this->reset();
    }

    protected function reset(): void
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    protected function staff(?User $user = null, ?Agency $agency = null): static
    {
        $this->reset();

        return $this->asStaffOf($user ?? $this->ownerOf($agency ?? $this->agency), $agency ?? $this->agency);
    }

    protected function as(User $customer): static
    {
        $this->reset();

        return $this->actingAs($customer);
    }

    protected function gateway(string $key, string $secret, ?string $webhookSecret = null, ?Agency $agency = null): PaymentGateway
    {
        return $this->tenant()->runAs($agency ?? $this->agency, fn () => tap((new PaymentGateway)->forceFill([
            'gateway' => $key, 'mode' => 'test', 'is_enabled' => true, 'secret_key' => $secret, 'webhook_secret' => $webhookSecret,
        ]))->save());
    }

    protected function verifiedCustomer(string $email = 'amina@example.com', ?Agency $agency = null): User
    {
        $agency ??= $this->agency;
        $this->reset();
        $this->postJson($this->onAgency($agency, 'auth/register'), [
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => $email,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $this->reset();
        $user = User::query()->where('agency_id', $agency->id)->where('email', $email)->firstOrFail();
        $this->postJson($this->onAgency($agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($user)])->assertOk();
        $this->reset();

        return $user->refresh();
    }

    /**
     * A booking whose quotation (total 1060.58) the customer accepted: status awaiting_payment.
     *
     * @return array{0: string, 1: User}
     */
    protected function acceptedBooking(?User $customer = null, ?Agency $agency = null): array
    {
        $agency ??= $this->agency;
        $customer ??= $this->verifiedCustomer(agency: $agency);
        if ($agency->isNot($this->agency)) {
            $this->staff(agency: $agency)->postJson('/api/v1/agency/packages', ['title' => 'Dubai City Break', 'price' => '1500', 'duration_days' => 5, 'status' => 'published']);
        }
        $reference = $this->as($customer)->postJson($this->onAgency($agency, 'bookings'), [
            'package_slug' => 'dubai-city-break', 'adults' => 2, 'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => $customer->email,
        ])->assertCreated()->json('data.reference');
        $quotation = $this->staff(agency: $agency)->postJson("/api/v1/agency/bookings/{$reference}/quotations", [
            'items' => [
                ['description' => 'Flights and hotel', 'quantity' => 3, 'unit_price' => '333.33'],
                ['description' => 'Airport transfer', 'quantity' => 1, 'unit_price' => '50.10'],
            ],
            'taxes' => '10.01', 'fees' => '0.50', 'discount' => '0.02', 'valid_until' => now()->addDays(7)->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->staff(agency: $agency)->postJson("/api/v1/agency/quotations/{$quotation}/send")->assertOk();
        $this->as($customer)->postJson($this->onAgency($agency, "customer/bookings/{$reference}/quotations/{$quotation}/respond"), ['accept' => true])
            ->assertOk()->assertJsonPath('data.status', 'awaiting_payment')->assertJsonPath('data.total', '1060.58');
        $this->reset();

        return [$reference, $customer];
    }

    protected function booking(string $reference, ?Agency $agency = null): Booking
    {
        return $this->tenant()->runAs($agency ?? $this->agency, fn () => Booking::query()->where('reference', $reference)->firstOrFail());
    }

    protected function payment(string $reference, ?Agency $agency = null): Payment
    {
        return $this->tenant()->runAs($agency ?? $this->agency, fn () => Payment::query()->where('reference', $reference)->firstOrFail());
    }

    protected function paystackVerify(string $status, int $amount = 106058, string $currency = 'USD', int $id = 4099260516): array
    {
        return ['status' => true, 'message' => 'Verification successful', 'data' => [
            'id' => $id, 'status' => $status, 'reference' => 'ignored', 'amount' => $amount, 'currency' => $currency,
            'gateway_response' => $status === 'success' ? 'Successful' : 'Declined', 'channel' => 'card', 'paid_at' => '2026-12-18T10:00:00.000Z',
        ]];
    }

    protected function fakePaystack(array $verifyResponses, array $extra = []): void
    {
        $sequence = Http::sequence();
        foreach ($verifyResponses as $r) {
            $sequence->push($r);
        }
        Http::fake($extra + [
            'https://api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'message' => 'Authorization URL created', 'data' => [
                'authorization_url' => 'https://checkout.paystack.com/0peioxfhpn', 'access_code' => '0peioxfhpn', 'reference' => 'x',
            ]]),
            'https://api.paystack.co/transaction/verify/*' => $sequence,
        ]);
    }
}
