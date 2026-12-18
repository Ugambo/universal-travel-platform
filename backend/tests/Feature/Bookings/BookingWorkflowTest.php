<?php

namespace Tests\Feature\Bookings;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Notifications\VerifyCustomerEmail;
use App\Modules\Identity\Services\EmailVerificationService;
use App\Modules\Platform\Services\SubscriptionService;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BookingWorkflowTest extends TestCase
{
    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = $this->createAgency('alpha-tours');
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->postJson('/api/v1/agency/packages', [
            'title' => 'Dubai City Break', 'price' => '1500', 'duration_days' => 5, 'status' => 'published',
        ])->assertCreated();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    private function guestRequest(array $overrides = [], ?Agency $agency = null): TestResponse
    {
        return $this->postJson($this->onAgency($agency ?? $this->agency, 'bookings'), array_merge([
            'package_slug' => 'dubai-city-break', 'travel_date' => now()->addMonth()->toDateString(), 'adults' => 2, 'children' => 1,
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => 'Amina@Example.com', 'phone' => '+2348000000000',
            'special_requests' => 'Halal meals',
        ], $overrides));
    }

    private function booking(string $reference): Booking
    {
        return $this->tenant()->runAs($this->agency, fn () => Booking::query()->where('reference', $reference)->firstOrFail());
    }

    /** Registers a portal customer and confirms their address through the mailed link. */
    private function verifiedCustomer(string $email = 'amina@example.com', ?Agency $agency = null): User
    {
        $agency ??= $this->agency;
        $this->postJson($this->onAgency($agency, 'auth/register'), [
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => $email,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $this->app['auth']->forgetGuards();
        $user = User::query()->where('agency_id', $agency->id)->where('email', $email)->firstOrFail();
        $token = app(EmailVerificationService::class)->token($user);
        $this->postJson($this->onAgency($agency, 'auth/verify-email'), ['token' => $token])->assertOk();

        return $user->refresh();
    }

    private function quote(string $reference, array $data = []): array
    {
        return $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->postJson("/api/v1/agency/bookings/{$reference}/quotations", array_merge([
            'items' => [
                ['description' => 'Flights and hotel', 'quantity' => 3, 'unit_price' => '333.33'],
                ['description' => 'Airport transfer', 'quantity' => 1, 'unit_price' => '50.10'],
            ],
            'taxes' => '10.01', 'fees' => '0.50', 'discount' => '0.02', 'valid_until' => now()->addDays(7)->toDateString(),
        ], $data))->assertCreated()->json('data');
    }

    private function send(int $quotationId): void
    {
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->postJson("/api/v1/agency/quotations/{$quotationId}/send")->assertOk();
        $this->flushHeaders();
    }

    public function test_guest_website_request_creates_an_enquiry_with_history_and_notifications(): void
    {
        $response = $this->guestRequest()->assertCreated()->assertJsonPath('data.status', 'enquiry');
        $reference = $response->json('data.reference');
        $this->assertMatchesRegularExpression('/^BK-\d{4}-[A-Z2-9]{6}$/', $reference);
        $this->assertStringContainsString('not yet a confirmed booking', $response->json('message'));

        $booking = $this->booking($reference);
        $this->assertSame('Dubai City Break', $booking->package_title);
        $this->assertSame('USD', $booking->currency);
        $this->assertSame('0.00', $booking->total, 'no price until a quotation is accepted');
        $this->assertSame('amina@example.com', $booking->contact_email);
        $this->assertSame(1, $this->tenant()->runAs($this->agency, fn () => $booking->history()->count()));
        $customer = $this->tenant()->runAs($this->agency, fn () => Customer::query()->where('email', 'amina@example.com')->firstOrFail());
        $this->assertSame($customer->id, $booking->customer_id);
        $this->assertSame('website', $customer->source);

        Notification::assertSentOnDemand(BookingMessage::class, fn ($n, $channels, AnonymousNotifiable $to) => $n->event === 'booking.requested' && $to->routes['mail'] === 'info@alpha-tours.test');
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n, $channels, AnonymousNotifiable $to) => $n->event === 'booking.received' && $to->routes['mail'] === 'amina@example.com');
        $this->assertDatabaseHas('audit_logs', ['action' => 'booking.requested', 'agency_id' => $this->agency->id]);
    }

    public function test_website_requests_are_validated_and_limited_to_available_services(): void
    {
        $this->guestRequest(['package_slug' => 'no-such-trip'])->assertNotFound()->assertJsonPath('code', 'package_unavailable');
        $this->guestRequest(['package_slug' => null, 'service_key' => 'pilgrimage_travel'])->assertUnprocessable()->assertJsonPath('code', 'service_unavailable');
        $this->guestRequest(['package_slug' => null, 'service_key' => 'visa_assistance'])->assertCreated();
        $this->guestRequest(['travel_date' => now()->subDay()->toDateString(), 'infants' => 3, 'adults' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors(['travel_date', 'infants']);
        $this->guestRequest(['website' => 'http://spam'])->assertUnprocessable()->assertJsonValidationErrors('website');
        $this->postJson('/api/v1/bookings', [])->assertNotFound(); // central host: no agency
    }

    public function test_a_guest_cannot_overwrite_an_existing_customer_record(): void
    {
        $this->tenant()->runAs($this->agency, fn () => Customer::factory()->create(['first_name' => 'Real', 'last_name' => 'Name', 'email' => 'amina@example.com', 'phone' => '111']));
        $reference = $this->guestRequest(['first_name' => 'Fake', 'phone' => '999'])->assertCreated()->json('data.reference');

        $customer = $this->tenant()->runAs($this->agency, fn () => Customer::query()->where('email', 'amina@example.com')->firstOrFail());
        $this->assertSame(['Real', '111'], [$customer->first_name, $customer->phone]);
        $this->assertSame('Fake Bello', $this->booking($reference)->contact_name, 'the request keeps its own contact snapshot');
    }

    public function test_full_quotation_flow_with_exact_server_side_totals(): void
    {
        $customer = $this->verifiedCustomer();
        $reference = $this->actingAs($customer)->guestRequest()->assertCreated()->json('data.reference');
        $this->app['auth']->forgetGuards();

        $draft = $this->quote($reference, ['items' => [['description' => 'Flights and hotel', 'quantity' => 3, 'unit_price' => '333.33'], ['description' => 'Airport transfer', 'quantity' => 1, 'unit_price' => '50.10']], 'subtotal' => '1', 'total' => '1']);
        $this->assertSame('1050.09', $draft['subtotal']); // 999.99 + 50.10
        $this->assertSame('1060.58', $draft['total']);    // + 10.01 + 0.50 - 0.02
        $this->assertSame("{$reference}-Q1", $draft['reference']);

        // Drafts are invisible to the customer.
        $this->actingAs($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}"))
            ->assertOk()->assertJsonCount(0, 'data.quotations')->assertJsonMissingPath('data.internal_notes');
        $this->app['auth']->forgetGuards();

        $this->send($draft['id']);
        $this->assertSame('quotation_sent', $this->booking($reference)->status);
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'quotation.sent' && str_contains($n->actionUrl, "/account/bookings/{$reference}"));

        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->putJson("/api/v1/agency/quotations/{$draft['id']}", ['taxes' => '0'])
            ->assertStatus(409)->assertJsonPath('code', 'quotation_not_draft');
        $this->flushHeaders();

        $portal = $this->actingAs($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}"))->assertOk();
        $this->assertSame('sent', $portal->json('data.quotations.0.status'));
        $this->assertSame([['to_status' => 'enquiry'], ['to_status' => 'quotation_sent']], array_map(fn ($h) => ['to_status' => $h['to_status']], $portal->json('data.history')));
        $this->assertArrayNotHasKey('note', $portal->json('data.history.0'));

        $this->actingAs($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/quotations/{$draft['id']}/respond"), ['accept' => true])
            ->assertOk()->assertJsonPath('data.status', 'awaiting_payment')->assertJsonPath('data.total', '1060.58')->assertJsonPath('data.outstanding', '1060.58');

        $booking = $this->booking($reference);
        $this->assertSame($draft['id'], $booking->accepted_quotation_id);
        $this->assertSame('unpaid', $booking->payment_status);
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'quotation.accepted');

        // Answering twice is refused.
        $this->actingAs($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/quotations/{$draft['id']}/respond"), ['accept' => false])
            ->assertStatus(409)->assertJsonPath('code', 'quotation_not_open');
    }

    public function test_revised_quotation_supersedes_the_previous_one_and_rejection_reopens_the_enquiry(): void
    {
        $customer = $this->verifiedCustomer();
        $reference = $this->guestRequest()->json('data.reference');
        $first = $this->quote($reference);
        $this->send($first['id']);
        $second = $this->quote($reference, ['discount' => '100']);
        $this->assertSame(2, $second['version']);
        $this->send($second['id']);

        $this->actingAs($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/quotations/{$first['id']}/respond"), ['accept' => true])
            ->assertStatus(409)->assertJsonPath('code', 'quotation_not_open');
        $this->actingAs($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/quotations/{$second['id']}/respond"), ['accept' => false, 'note' => 'Too expensive'])
            ->assertOk()->assertJsonPath('data.status', 'enquiry')->assertJsonPath('data.quotations.0.status', 'rejected')->assertJsonPath('data.quotations.1.status', 'superseded');
    }

    public function test_expired_quotations_cannot_be_accepted(): void
    {
        $customer = $this->verifiedCustomer();
        $reference = $this->guestRequest()->json('data.reference');
        $q = $this->quote($reference, ['valid_until' => now()->toDateString()]);
        $this->send($q['id']);
        $this->travel(2)->days();

        $this->actingAs($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$reference}/quotations/{$q['id']}/respond"), ['accept' => true])
            ->assertUnprocessable()->assertJsonPath('code', 'quotation_expired');
        $this->assertSame('quotation_sent', $this->booking($reference)->status);
        $this->assertDatabaseHas('quotations', ['id' => $q['id'], 'status' => 'expired']);
    }

    public function test_scheduled_command_expires_overdue_quotations(): void
    {
        $reference = $this->guestRequest()->json('data.reference');
        $q = $this->quote($reference, ['valid_until' => now()->toDateString()]);
        $this->send($q['id']);
        $this->travel(2)->days();
        $this->artisan('quotations:expire')->assertSuccessful();
        $this->assertDatabaseHas('quotations', ['id' => $q['id'], 'status' => 'expired']);
    }

    public function test_status_transitions_are_controlled_and_permissioned(): void
    {
        $reference = $this->guestRequest()->json('data.reference');
        $officer = $this->staffWithRole($this->agency, 'booking_officer');
        $manager = $this->staffWithRole($this->agency, 'travel_manager');
        $url = "/api/v1/agency/bookings/{$reference}/status";

        foreach (['paid', 'confirmed', 'awaiting_payment', 'quotation_sent', 'completed'] as $target) {
            $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->postJson($url, ['status' => $target])
                ->assertStatus(409)->assertJsonPath('code', 'invalid_status_transition');
        }
        $this->asStaffOf($officer, $this->agency)->postJson($url, ['status' => 'awaiting_customer', 'note' => 'Need passport copies'])
            ->assertOk()->assertJsonPath('data.status', 'awaiting_customer');
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'booking.awaiting_customer');

        $this->asStaffOf($officer, $this->agency)->postJson($url, ['status' => 'cancelled', 'note' => 'x'])->assertForbidden();
        $this->asStaffOf($manager, $this->agency)->postJson($url, ['status' => 'cancelled'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->asStaffOf($manager, $this->agency)->postJson($url, ['status' => 'cancelled', 'note' => 'Customer changed plans'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.allowed_transitions', []);
        $this->asStaffOf($manager, $this->agency)->postJson($url, ['status' => 'enquiry'])->assertStatus(409);

        $history = $this->asStaffOf($manager, $this->agency)->getJson("/api/v1/agency/bookings/{$reference}")->json('data.history');
        $this->assertSame(['enquiry', 'awaiting_customer', 'cancelled'], array_column($history, 'to_status'));
        $this->assertSame('Customer changed plans', $history[2]['note']);
        $this->assertSame($manager->name, $history[2]['actor']);
    }

    public function test_quotations_cannot_be_raised_on_closed_bookings(): void
    {
        $reference = $this->guestRequest()->json('data.reference');
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'cancelled', 'note' => 'Duplicate'])->assertOk();
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->postJson("/api/v1/agency/bookings/{$reference}/quotations", ['items' => [['description' => 'x', 'quantity' => 1, 'unit_price' => '1']]])
            ->assertStatus(409)->assertJsonPath('code', 'booking_not_quotable');
    }

    public function test_travellers_and_passport_masking(): void
    {
        $reference = $this->guestRequest()->json('data.reference');
        $owner = $this->ownerOf($this->agency);
        $saved = $this->asStaffOf($owner, $this->agency)->putJson("/api/v1/agency/bookings/{$reference}/travellers", ['travellers' => [
            ['traveller_type' => 'adult', 'first_name' => 'Amina', 'last_name' => 'Bello', 'passport_number' => 'a1234567', 'nationality' => 'ng'],
            ['traveller_type' => 'adult', 'first_name' => 'Musa', 'last_name' => 'Bello'],
        ]])->assertOk()->json('data.travellers');
        $this->assertSame('A1234567', $saved[0]['passport_number'], 'owner may view sensitive data');
        $this->assertTrue($saved[0]['is_lead']);
        $this->assertStringNotContainsString('A1234567', (string) \DB::table('booking_travellers')->value('passport_number'), 'encrypted at rest');

        $support = $this->staffWithRole($this->agency, 'support_officer');
        $this->asStaffOf($support, $this->agency)->getJson("/api/v1/agency/bookings/{$reference}")
            ->assertOk()->assertJsonPath('data.travellers.0.passport_number', '•••••567');

        // Updating without resending the passport keeps it.
        $this->asStaffOf($owner, $this->agency)->putJson("/api/v1/agency/bookings/{$reference}/travellers", ['travellers' => [
            ['id' => $saved[0]['id'], 'traveller_type' => 'adult', 'first_name' => 'Amina', 'last_name' => 'Bello-Musa'],
        ]])->assertOk()->assertJsonCount(1, 'data.travellers')->assertJsonPath('data.travellers.0.passport_number', 'A1234567');

        $four = array_fill(0, 4, ['traveller_type' => 'adult', 'first_name' => 'A', 'last_name' => 'B']);
        $this->asStaffOf($owner, $this->agency)->putJson("/api/v1/agency/bookings/{$reference}/travellers", ['travellers' => $four])
            ->assertUnprocessable()->assertJsonPath('code', 'too_many_travellers');
    }

    public function test_portal_requires_a_verified_address_and_only_shows_own_bookings(): void
    {
        $reference = $this->guestRequest()->json('data.reference');

        // Someone registers with Amina's address: they get nothing until they prove they own it.
        $this->postJson($this->onAgency($this->agency, 'auth/register'), [
            'first_name' => 'Imposter', 'last_name' => 'X', 'email' => 'amina@example.com',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $this->app['auth']->forgetGuards();
        $imposter = User::query()->where('email', 'amina@example.com')->where('agency_id', $this->agency->id)->firstOrFail();
        Notification::assertSentTo($imposter, VerifyCustomerEmail::class, fn ($n) => str_contains($n->url, '/verify-email?token='));

        $this->actingAs($imposter)->getJson($this->onAgency($this->agency, 'customer/bookings'))->assertForbidden()->assertJsonPath('code', 'email_verification_required');
        $this->actingAs($imposter)->getJson($this->onAgency($this->agency, 'customer/profile'))->assertForbidden()->assertJsonPath('code', 'email_verification_required');
        $this->assertNull($this->tenant()->runAs($this->agency, fn () => Customer::query()->where('email', 'amina@example.com')->value('user_id')));
        $this->app['auth']->forgetGuards();

        $this->postJson($this->onAgency($this->agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($imposter).'0'])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_verification_token');
        $this->postJson($this->onAgency($this->agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($imposter, now()->subMinute()->getTimestamp())])
            ->assertUnprocessable();

        // The real owner of the address follows the link: the CRM record (and its bookings) link up.
        $this->postJson($this->onAgency($this->agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($imposter)])->assertOk();
        $this->actingAs($imposter->refresh())->getJson($this->onAgency($this->agency, 'customer/bookings'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', $reference)->assertJsonMissingPath('data.0.internal_notes');
        $this->app['auth']->forgetGuards();

        // Another verified customer sees none of it.
        $other = $this->verifiedCustomer('other@example.com');
        $this->actingAs($other)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}"))->assertNotFound();
        $this->actingAs($other)->getJson($this->onAgency($this->agency, 'customer/bookings'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_agencies_cannot_reach_each_others_bookings(): void
    {
        $other = $this->createAgency('beta-travel');
        $reference = $this->guestRequest()->json('data.reference');
        $q = $this->quote($reference);
        $this->flushHeaders();

        $beta = $this->ownerOf($other);
        $this->asStaffOf($beta, $other)->getJson("/api/v1/agency/bookings/{$reference}")->assertNotFound();
        $this->asStaffOf($beta, $other)->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'cancelled', 'note' => 'x'])->assertNotFound();
        $this->asStaffOf($beta, $other)->postJson("/api/v1/agency/quotations/{$q['id']}/send")->assertNotFound();
        $this->asStaffOf($beta, $other)->getJson('/api/v1/agency/bookings')->assertOk()->assertJsonCount(0, 'data');
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        // A customer of another agency cannot use this agency's portal.
        $betaCustomer = $this->verifiedCustomer('amina@example.com', $other);
        $this->actingAs($betaCustomer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}"))->assertForbidden();
    }

    public function test_staff_create_bookings_for_crm_customers(): void
    {
        $customer = $this->tenant()->runAs($this->agency, fn () => Customer::factory()->create(['email' => 'walkin@example.com']));
        $officer = $this->staffWithRole($this->agency, 'booking_officer');
        $res = $this->asStaffOf($officer, $this->agency)->postJson('/api/v1/agency/bookings', [
            'customer_id' => $customer->id, 'service_key' => 'visa_assistance', 'adults' => 1, 'destination_text' => 'United Kingdom', 'assigned_to' => $officer->id,
        ])->assertCreated()->assertJsonPath('data.status', 'enquiry')->assertJsonPath('data.source', 'admin')->assertJsonPath('data.assignee.name', $officer->name);
        $this->assertSame('walkin@example.com', $res->json('data.contact_email'));

        $this->asStaffOf($officer, $this->agency)->getJson('/api/v1/agency/bookings?assigned_to=me')->assertOk()->assertJsonCount(1, 'data');

        $foreign = $this->createAgency('beta-travel');
        $foreignCustomer = $this->tenant()->runAs($foreign, fn () => Customer::factory()->create());
        $this->asStaffOf($officer, $this->agency)->postJson('/api/v1/agency/bookings', ['customer_id' => $foreignCustomer->id, 'service_key' => 'visa_assistance', 'adults' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->asStaffOf($officer, $this->agency)->postJson('/api/v1/agency/bookings', ['customer_id' => $customer->id, 'service_key' => 'visa_assistance', 'adults' => 1, 'assigned_to' => $this->ownerOf($foreign)->id])
            ->assertUnprocessable()->assertJsonValidationErrors('assigned_to');

        $support = $this->staffWithRole($this->agency, 'support_officer');
        $this->asStaffOf($support, $this->agency)->postJson('/api/v1/agency/bookings', ['customer_id' => $customer->id, 'service_key' => 'visa_assistance', 'adults' => 1])->assertForbidden();
    }

    public function test_monthly_booking_allowance_is_enforced(): void
    {
        $plan = app(SubscriptionService::class)->activePlan($this->agency);
        $plan->forceFill(['max_bookings_per_month' => 1])->save();
        $this->guestRequest()->assertCreated();
        $this->guestRequest(['email' => 'b@example.com'])->assertForbidden()->assertJsonPath('code', 'plan_limit_bookings');
    }

    public function test_dashboard_reports_live_figures(): void
    {
        $this->guestRequest(['email' => 'second@example.com'])->assertCreated();
        $customer = $this->verifiedCustomer();
        $ref = $this->actingAs($customer)->guestRequest()->json('data.reference');
        $this->app['auth']->forgetGuards();
        $q = $this->quote($ref);
        $this->send($q['id']);
        $this->actingAs($customer)->postJson($this->onAgency($this->agency, "customer/bookings/{$ref}/quotations/{$q['id']}/respond"), ['accept' => true])->assertOk();
        $this->app['auth']->forgetGuards();

        $data = $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->getJson('/api/v1/agency/dashboard?range=7d')->assertOk()->json('data');
        $this->assertSame(2, $data['bookings']['total']);
        $byStatus = array_column($data['bookings']['by_status'], 'count', 'status');
        $this->assertSame(1, $byStatus['enquiry']);
        $this->assertSame(1, $byStatus['awaiting_payment']);
        $this->assertSame(['sent' => 1, 'accepted' => 1, 'acceptance_rate' => 100], $data['quotations']);
        $this->assertSame([], $data['payments']['collected']);
        $this->assertSame([['currency' => 'USD', 'amount' => '1060.58', 'bookings' => 1]], $data['payments']['awaiting']);
        $this->assertSame([['name' => 'Dubai City Break', 'bookings' => 2]], $data['popular_packages']);
        $this->assertSame(2, $data['customers']['total']);

        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->getJson('/api/v1/agency/dashboard?range=custom')->assertUnprocessable();
        $this->asStaffOf($this->staffWithRole($this->createAgency('gamma'), 'support_officer'), $this->agency)->getJson('/api/v1/agency/dashboard')->assertForbidden();
    }
}
