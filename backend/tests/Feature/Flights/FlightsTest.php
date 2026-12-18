<?php

namespace Tests\Feature\Flights;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Flights in enquiry mode and through the Duffel adapter. Provider HTTP is
 * faked with Duffel's documented response shapes; stray requests fail.
 */
class FlightsTest extends TestCase
{
    private const TEST_TOKEN = 'duffel_test_0000000000000000000000000abcd';

    private const LIVE_TOKEN = 'duffel_live_0000000000000000000000000wxyz';

    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->agency = $this->createAgency('alpha-tours');
    }

    private function staff(?User $user = null, ?Agency $agency = null): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this->asStaffOf($user ?? $this->ownerOf($agency ?? $this->agency), $agency ?? $this->agency);
    }

    private function guest(): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function connect(string $mode = 'sandbox', ?Agency $agency = null): void
    {
        $this->tenant()->runAs($agency ?? $this->agency, fn () => (new IntegrationConnection)->forceFill([
            'category' => 'flights', 'provider' => 'duffel', 'mode' => $mode, 'is_enabled' => true,
            'credentials' => ['access_token' => $mode === 'production' ? self::LIVE_TOKEN : self::TEST_TOKEN],
        ])->save());
    }

    private function future(int $days): string
    {
        return now()->addDays($days)->toDateString();
    }

    private function request(array $flight, array $extra = []): array
    {
        return array_merge([
            'service_key' => 'flights', 'adults' => 2, 'children' => 0, 'infants' => 1,
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => 'amina@example.com', 'details' => $flight,
        ], $extra);
    }

    private function roundTrip(): array
    {
        return ['trip_type' => 'round_trip', 'cabin_class' => 'business', 'segments' => [['origin' => 'los', 'destination' => 'DXB', 'date' => $this->future(30)]], 'return_date' => $this->future(40)];
    }

    private function offer(string $id, string $amount, bool $live = false): array
    {
        $segment = fn ($from, $to, $date) => [
            'origin' => ['iata_code' => $from], 'destination' => ['iata_code' => $to],
            'departing_at' => "{$date}T09:15:00", 'arriving_at' => "{$date}T18:40:00",
            'marketing_carrier' => ['iata_code' => 'ZZ', 'name' => 'Duffel Airways'], 'marketing_carrier_flight_number' => '0123',
            'operating_carrier' => ['name' => 'Duffel Airways'], 'passengers' => [['cabin_class_marketing_name' => 'Business']],
        ];

        return [
            'id' => $id, 'live_mode' => $live, 'total_amount' => $amount, 'total_currency' => 'USD', 'base_amount' => '800.00', 'tax_amount' => '120.50',
            'expires_at' => now()->addMinutes(30)->toIso8601String(), 'owner' => ['name' => 'Duffel Airways', 'iata_code' => 'ZZ'],
            'conditions' => ['refund_before_departure' => ['allowed' => false], 'change_before_departure' => ['allowed' => true]],
            'slices' => [
                ['origin' => ['iata_code' => 'LOS'], 'destination' => ['iata_code' => 'DXB'], 'duration' => 'PT6H25M', 'segments' => [$segment('LOS', 'DXB', $this->future(30))]],
                ['origin' => ['iata_code' => 'DXB'], 'destination' => ['iata_code' => 'LOS'], 'duration' => 'PT7H05M', 'segments' => [$segment('DXB', 'LOS', $this->future(40))]],
            ],
        ];
    }

    public function test_airport_lookup_uses_reference_data(): void
    {
        $this->guest()->getJson($this->onAgency($this->agency, 'airports?q=lagos'))->assertOk()->assertJsonPath('data.0.iata', 'LOS');
        $this->guest()->getJson($this->onAgency($this->agency, 'airports?q=dxb'))->assertOk()->assertJsonPath('data.0.iata', 'DXB');
        $this->guest()->getJson($this->onAgency($this->agency, 'airports?q=a'))->assertUnprocessable();
    }

    public function test_without_a_provider_flights_are_enquiries_with_a_structured_itinerary(): void
    {
        $this->guest()->getJson($this->onAgency($this->agency, 'flights/availability'))->assertOk()->assertJsonPath('data.mode', 'enquiry');
        $this->guest()->postJson($this->onAgency($this->agency, 'flights/search'), ['adults' => 1] + $this->roundTrip())
            ->assertConflict()->assertJsonPath('code', 'flight_search_unavailable');

        $reference = $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->request($this->roundTrip() + ['flexible_dates' => true]))
            ->assertCreated()->json('data.reference');
        $booking = $this->tenant()->runAs($this->agency, fn () => Booking::query()->where('reference', $reference)->firstOrFail());
        $this->assertSame('enquiry', $booking->status);
        $this->assertSame('0.00', $booking->total);
        $this->assertSame([$this->future(30), $this->future(40), 'LOS ⇄ DXB'], [$booking->travel_date->toDateString(), $booking->return_date->toDateString(), $booking->destination_text]);
        $this->assertSame(['LOS', 'DXB'], array_column($booking->service_details['segments'], 'origin'));
        $this->assertSame('Lagos (LOS)', $booking->service_details['segments'][0]['origin_name']);
        $this->assertTrue($booking->service_details['flexible_dates']);
        $this->assertArrayNotHasKey('offer', $booking->service_details);

        $this->staff()->getJson("/api/v1/agency/bookings/{$reference}")->assertOk()
            ->assertJsonPath('data.service_details.trip_type', 'round_trip')->assertJsonPath('data.service_details.cabin_class', 'business');
        $this->staff()->getJson('/api/v1/agency/bookings?service_key=flights')->assertOk()->assertJsonPath('data.0.reference', $reference);
    }

    public function test_flight_requests_are_validated(): void
    {
        $post = fn (array $flight, array $extra = []) => $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->request($flight, $extra));

        $post([])->assertUnprocessable()->assertJsonValidationErrors(['details.trip_type', 'details.cabin_class', 'details.segments']);
        $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), array_diff_key($this->request([]), ['details' => 1]))
            ->assertUnprocessable()->assertJsonValidationErrors(['details']);
        $post(['trip_type' => 'multi_city', 'cabin_class' => 'economy', 'segments' => [['origin' => 'LOS', 'destination' => 'DXB', 'date' => $this->future(5)]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['details.segments']);
        $post(['trip_type' => 'one_way', 'cabin_class' => 'economy', 'segments' => [['origin' => 'XQZ', 'destination' => 'LOS', 'date' => now()->subDay()->toDateString()]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['details.segments.0.origin', 'details.segments.0.date']);
        $post(['trip_type' => 'one_way', 'cabin_class' => 'economy', 'segments' => [['origin' => 'LOS', 'destination' => 'LOS', 'date' => $this->future(5)]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['details.segments.0.destination']);
        $post(['trip_type' => 'multi_city', 'cabin_class' => 'economy', 'segments' => [
            ['origin' => 'KAN', 'destination' => 'JED', 'date' => $this->future(20)], ['origin' => 'JED', 'destination' => 'DXB', 'date' => $this->future(10)],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['details.segments.1.date']);
        $post(['trip_type' => 'one_way', 'cabin_class' => 'economy', 'segments' => [['origin' => 'LOS', 'destination' => 'ABV', 'date' => $this->future(5)]]], ['adults' => 8, 'children' => 2, 'infants' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['details.passengers']);
        $post(['trip_type' => 'one_way', 'cabin_class' => 'economy', 'segments' => [['origin' => 'LOS', 'destination' => 'ABV', 'date' => $this->future(5)]], 'return_date' => $this->future(6)])
            ->assertUnprocessable()->assertJsonValidationErrors(['details.return_date']);

        // Multi-city keeps every leg in order.
        $reference = $post(['trip_type' => 'multi_city', 'cabin_class' => 'economy', 'segments' => [
            ['origin' => 'KAN', 'destination' => 'JED', 'date' => $this->future(10)], ['origin' => 'JED', 'destination' => 'DXB', 'date' => $this->future(20)], ['origin' => 'DXB', 'destination' => 'KAN', 'date' => $this->future(25)],
        ]])->assertCreated()->json('data.reference');
        $booking = $this->tenant()->runAs($this->agency, fn () => Booking::query()->where('reference', $reference)->firstOrFail());
        $this->assertSame('KAN → JED → DXB → KAN', $booking->destination_text);
        $this->assertSame($this->future(25), $booking->return_date->toDateString());
    }

    public function test_integration_credentials_are_encrypted_write_only_and_agency_scoped(): void
    {
        $this->staff()->getJson('/api/v1/agency/integrations')->assertOk()
            ->assertJsonPath('data.0.provider', 'duffel')->assertJsonPath('data.0.configured', false)->assertJsonPath('data.0.category', 'flights');
        $this->staff()->putJson('/api/v1/agency/integrations/duffel', ['mode' => 'sandbox', 'credentials' => ['access_token' => self::LIVE_TOKEN]])
            ->assertUnprocessable()->assertJsonPath('code', 'credential_mode_mismatch');
        $this->staff()->putJson('/api/v1/agency/integrations/duffel', ['is_enabled' => true])
            ->assertUnprocessable()->assertJsonPath('code', 'integration_not_configured');
        $this->staff()->putJson('/api/v1/agency/integrations/duffel', ['credentials' => ['secret' => 'x']])
            ->assertUnprocessable()->assertJsonPath('code', 'unknown_credential_field');

        $response = $this->staff()->putJson('/api/v1/agency/integrations/duffel', ['mode' => 'sandbox', 'is_enabled' => true, 'credentials' => ['access_token' => self::TEST_TOKEN]])
            ->assertOk()->assertJsonPath('data.configured', true)->assertJsonPath('data.fields.0.saved_hint', '…abcd')->assertJsonPath('data.fields.0.value', null);
        $this->assertStringNotContainsString(self::TEST_TOKEN, $response->getContent());
        $raw = DB::table('integration_connections')->where('agency_id', $this->agency->getKey())->value('credentials');
        $this->assertStringNotContainsString(self::TEST_TOKEN, $raw);
        $this->assertDatabaseHas('audit_logs', ['action' => 'integration.updated']);
        $this->assertStringNotContainsString(self::TEST_TOKEN, (string) DB::table('audit_logs')->where('action', 'integration.updated')->value('new_values'));

        // Empty values keep the stored secret.
        $this->staff()->putJson('/api/v1/agency/integrations/duffel', ['credentials' => ['access_token' => '']])->assertOk()->assertJsonPath('data.fields.0.saved_hint', '…abcd');

        Http::fake(['api.duffel.com/air/airlines*' => Http::response(['data' => []])]);
        $this->staff()->postJson('/api/v1/agency/integrations/duffel/check')->assertOk()->assertJsonPath('data.last_check_ok', true);
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Authorization', 'Bearer '.self::TEST_TOKEN) && $r->hasHeader('Duffel-Version', 'v2'));

        // Only one provider per category may be enabled at a time.
        $this->tenant()->runAs($this->agency, fn () => (new IntegrationConnection)->forceFill(['category' => 'flights', 'provider' => 'other', 'mode' => 'sandbox', 'is_enabled' => true, 'credentials' => ['k' => 'v']])->save());
        $this->staff()->putJson('/api/v1/agency/integrations/duffel', ['is_enabled' => true])->assertConflict()->assertJsonPath('code', 'integration_conflict');

        // Permissions and isolation.
        $this->staff($this->staffWithRole($this->agency, 'booking_officer'))->getJson('/api/v1/agency/integrations')->assertForbidden();
        $other = $this->createAgency('beta-travel', ['status' => Agency::STATUS_PENDING]);
        $this->staff(agency: $other)->getJson('/api/v1/agency/integrations')->assertOk()->assertJsonPath('data.0.configured', false);
        $this->staff(agency: $other)->putJson('/api/v1/agency/integrations/duffel', ['mode' => 'production', 'credentials' => ['access_token' => self::LIVE_TOKEN]])
            ->assertForbidden()->assertJsonPath('code', 'agency_not_verified');
    }

    public function test_sandbox_fares_are_for_staff_only_and_labelled(): void
    {
        $this->connect('sandbox');
        $this->guest()->getJson($this->onAgency($this->agency, 'flights/availability'))->assertOk()->assertJsonPath('data.mode', 'enquiry');
        $this->guest()->postJson($this->onAgency($this->agency, 'flights/search'), ['adults' => 1] + $this->roundTrip())->assertConflict();

        Http::fake(['api.duffel.com/air/offer_requests*' => Http::response(['data' => ['id' => 'orq_1', 'offers' => [$this->offer('off_b', '1200.00'), $this->offer('off_a', '920.50')]]], 201)]);
        $this->staff()->getJson('/api/v1/agency/flights/availability')->assertOk()->assertJsonPath('data.mode', 'sandbox')->assertJsonPath('data.provider', 'Duffel');
        $this->staff()->postJson('/api/v1/agency/flights/search', ['adults' => 2, 'children' => 1, 'infants' => 1] + $this->roundTrip())->assertOk()
            ->assertJsonPath('data.sandbox', true)->assertJsonPath('data.offers.0.id', 'off_a')->assertJsonPath('data.offers.0.total_amount', '920.50')
            ->assertJsonPath('data.offers.0.slices.0.segments.0.flight_number', 'ZZ0123')->assertJsonPath('data.offers.0.refundable', false)->assertJsonPath('data.offers.0.live', false);

        Http::assertSent(function (HttpRequest $r) {
            $slices = $r['data']['slices'];
            $types = array_column($r['data']['passengers'], 'type');

            return str_contains($r->url(), 'return_offers=true') && $r['data']['cabin_class'] === 'business'
                && $slices[1] === ['origin' => 'DXB', 'destination' => 'LOS', 'departure_date' => $this->future(40)]
                && $types === ['adult', 'adult', 'child', 'infant_without_seat'];
        });
    }

    public function test_provider_errors_are_reported_without_credentials(): void
    {
        $this->connect('sandbox');
        Http::fake(['api.duffel.com/*' => Http::sequence()
            ->push(['errors' => [['message' => 'Invalid token', 'title' => 'Unauthorised']]], 401)
            ->push(['errors' => [['message' => 'The departure date is too far in the future']]], 422)]);
        $response = $this->staff()->postJson('/api/v1/agency/flights/search', ['adults' => 1] + $this->roundTrip())->assertStatus(502)->assertJsonPath('code', 'provider_auth_failed');
        $this->assertStringNotContainsString(self::TEST_TOKEN, $response->getContent());

        $this->staff()->postJson('/api/v1/agency/flights/search', ['adults' => 1] + $this->roundTrip())->assertStatus(502)
            ->assertJsonPath('code', 'provider_error')->assertJsonPath('message', 'Duffel returned an error: The departure date is too far in the future');
    }

    public function test_a_chosen_live_fare_is_priced_by_the_provider_not_the_browser(): void
    {
        $this->connect('production');
        Http::fake([
            'api.duffel.com/air/offer_requests*' => Http::response(['data' => ['offers' => [$this->offer('off_live1', '950.00', true)]]], 201),
            'api.duffel.com/air/offers/off_live1' => Http::response(['data' => $this->offer('off_live1', '975.25', true)]),
            'api.duffel.com/air/offers/off_gone' => Http::response(['errors' => [['message' => 'Not found']]], 404),
        ]);
        $this->guest()->getJson($this->onAgency($this->agency, 'flights/availability'))->assertJsonPath('data.mode', 'live');
        $this->guest()->postJson($this->onAgency($this->agency, 'flights/search'), ['adults' => 2, 'infants' => 1] + $this->roundTrip())->assertOk()
            ->assertJsonPath('data.sandbox', false)->assertJsonPath('data.offers.0.total_amount', '950.00');

        $flight = $this->roundTrip() + ['offer_id' => 'off_live1', 'total_amount' => '1.00'];
        $reference = $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->request($flight))->assertCreated()->json('data.reference');
        $booking = $this->tenant()->runAs($this->agency, fn () => Booking::query()->where('reference', $reference)->firstOrFail());
        $this->assertSame('enquiry', $booking->status, 'a chosen fare is still an enquiry: nothing is reserved or ticketed');
        $this->assertSame('975.25', $booking->service_details['offer']['total_amount']);
        $this->assertSame('off_live1', $booking->service_details['offer']['id']);
        $this->assertFalse($booking->service_details['offer']['sandbox']);
        $this->assertSame('0.00', $booking->total, 'the agency still quotes the final price');
        $this->assertSame(['Lagos (LOS)', 'Dubai (DXB)'], array_column($booking->service_details['segments'], 'origin_name'));

        $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->request($this->roundTrip() + ['offer_id' => 'off_gone']))
            ->assertUnprocessable()->assertJsonPath('code', 'offer_unavailable');
        $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->request($this->roundTrip() + ['offer_id' => '../../air/orders']))
            ->assertUnprocessable()->assertJsonPath('code', 'offer_unavailable');
    }

    public function test_staff_can_correct_the_itinerary_until_the_booking_is_locked(): void
    {
        $reference = $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->request($this->roundTrip()))->assertCreated()->json('data.reference');
        $oneWay = ['trip_type' => 'one_way', 'cabin_class' => 'economy', 'segments' => [['origin' => 'ABV', 'destination' => 'LHR', 'date' => $this->future(50)]]];

        $this->staff()->putJson("/api/v1/agency/bookings/{$reference}", ['adults' => 1, 'infants' => 2, 'details' => $oneWay])
            ->assertUnprocessable()->assertJsonValidationErrors(['details.passengers']);
        $this->staff()->putJson("/api/v1/agency/bookings/{$reference}", ['adults' => 3, 'infants' => 0, 'details' => $oneWay])->assertOk()
            ->assertJsonPath('data.destination_text', 'ABV → LHR')->assertJsonPath('data.return_date', null)->assertJsonPath('data.adults', 3)
            ->assertJsonPath('data.service_details.segments.0.destination_name', 'London (LHR)');

        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'cancelled', 'note' => 'Customer changed plans'])->assertOk();
        $this->staff()->putJson("/api/v1/agency/bookings/{$reference}", ['details' => $oneWay])->assertConflict()->assertJsonPath('code', 'booking_locked');
    }

    public function test_a_disabled_flights_service_hides_live_search(): void
    {
        $this->connect('production');
        $this->staff()->putJson('/api/v1/agency/services/flights', ['enabled' => false])->assertOk();
        $this->guest()->getJson($this->onAgency($this->agency, 'flights/availability'))->assertJsonPath('data.mode', 'enquiry');
        $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->request($this->roundTrip()))->assertUnprocessable()->assertJsonPath('code', 'service_unavailable');
    }
}
