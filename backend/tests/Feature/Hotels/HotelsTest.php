<?php

namespace Tests\Feature\Hotels;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Hotels\Models\Hotel;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class HotelsTest extends TestCase
{
    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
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

    /** The public form limit is per visitor; this test sends many requests on purpose. */
    private function withoutRateLimit(): static
    {
        Cache::flush();

        return $this;
    }

    private function future(int $days): string
    {
        return now()->addDays($days)->toDateString();
    }

    private function hotelPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Palm Court Hotel', 'city' => 'Dubai', 'country_code' => 'ae', 'star_rating' => 4, 'property_type' => 'hotel',
            'amenities' => ['wifi', 'pool', 'wifi'], 'check_in_time' => '14:00', 'check_out_time' => '12:00', 'status' => 'published',
            'rooms' => [
                ['name' => 'Deluxe King', 'max_adults' => 2, 'max_children' => 1, 'board_basis' => 'breakfast', 'price_per_night' => '120.00', 'availability' => 'available', 'amenities' => ['tv']],
                ['name' => 'Family Suite', 'max_adults' => 4, 'max_children' => 2, 'board_basis' => 'half_board', 'price_per_night' => null, 'availability' => 'on_request'],
                ['name' => 'Penthouse', 'max_adults' => 2, 'price_per_night' => '900.00', 'availability' => 'sold_out'],
                ['name' => 'Old Wing Twin', 'max_adults' => 2, 'price_per_night' => '40.00', 'is_active' => false],
            ],
        ], $overrides);
    }

    private function createHotel(array $overrides = [], ?Agency $agency = null): array
    {
        return $this->staff(agency: $agency)->postJson('/api/v1/agency/hotels', $this->hotelPayload($overrides))->assertCreated()->json('data');
    }

    private function stay(array $details, array $extra = []): array
    {
        return array_merge(['service_key' => 'hotels', 'adults' => 2, 'children' => 1, 'infants' => 0, 'first_name' => 'Musa', 'last_name' => 'Ibrahim',
            'email' => 'musa@example.com', 'details' => $details], $extra);
    }

    public function test_staff_manage_hotels_and_room_categories(): void
    {
        $hotel = $this->createHotel();
        $this->assertSame('palm-court-hotel', $hotel['slug']);
        $this->assertSame('AE', $hotel['country_code']);
        $this->assertSame($this->agency->default_currency, $hotel['currency']);
        $this->assertSame(['wifi', 'pool'], $hotel['amenities']);
        $this->assertCount(4, $hotel['rooms'], 'staff see inactive rooms too');
        $this->assertDatabaseHas('audit_logs', ['action' => 'hotel.created']);

        // Update one room, add one, drop the rest: ids of kept rooms do not change.
        [$deluxe] = $hotel['rooms'];
        $updated = $this->staff()->putJson("/api/v1/agency/hotels/{$hotel['id']}", ['rooms' => [
            ['id' => $deluxe['id'], 'name' => 'Deluxe King Room', 'max_adults' => 2, 'max_children' => 1, 'price_per_night' => '130.00'],
            ['name' => 'Studio', 'max_adults' => 1],
        ]])->assertOk()->json('data.rooms');
        $this->assertSame([$deluxe['id'], 'Deluxe King Room', '130.00'], [$updated[0]['id'], $updated[0]['name'], $updated[0]['price_per_night']]);
        $this->assertCount(2, $updated);
        $this->assertDatabaseCount('hotel_rooms', 2);

        $this->staff()->postJson('/api/v1/agency/hotels', $this->hotelPayload(['amenities' => ['helipad']]))->assertUnprocessable()->assertJsonValidationErrors(['amenities.0']);
        $this->staff()->postJson('/api/v1/agency/hotels', $this->hotelPayload(['slug' => 'palm-court-hotel']))->assertConflict()->assertJsonPath('code', 'slug_taken');
        $this->assertSame('palm-court-hotel-2', $this->createHotel()['slug']);

        // A room id from another hotel cannot be hijacked.
        $other = $this->createHotel(['name' => 'Creek Inn']);
        $this->staff()->putJson("/api/v1/agency/hotels/{$hotel['id']}", ['rooms' => [['id' => $other['rooms'][0]['id'], 'name' => 'X', 'max_adults' => 1]]])->assertNotFound();

        // Permissions and isolation.
        $officer = $this->staffWithRole($this->agency, 'booking_officer');
        $this->staff($officer)->getJson('/api/v1/agency/hotels')->assertOk();
        $this->staff($officer)->postJson('/api/v1/agency/hotels', $this->hotelPayload())->assertForbidden();
        $beta = $this->createAgency('beta-travel');
        $this->staff(agency: $beta)->getJson("/api/v1/agency/hotels/{$hotel['id']}")->assertNotFound();
        $this->staff(agency: $beta)->getJson('/api/v1/agency/hotels')->assertOk()->assertJsonCount(0, 'data');

        $this->staff()->deleteJson("/api/v1/agency/hotels/{$hotel['id']}")->assertOk();
        $this->guest()->getJson($this->onAgency($this->agency, 'hotels/palm-court-hotel'))->assertNotFound();
    }

    public function test_publishing_needs_the_hotels_service(): void
    {
        $this->staff()->putJson('/api/v1/agency/services/hotels', ['enabled' => false])->assertOk();
        $this->staff()->postJson('/api/v1/agency/hotels', $this->hotelPayload())->assertUnprocessable()->assertJsonPath('code', 'service_not_enabled');
        $this->staff()->postJson('/api/v1/agency/hotels', $this->hotelPayload(['status' => 'draft']))->assertCreated();
        $this->guest()->getJson($this->onAgency($this->agency, 'hotels'))->assertNotFound();
    }

    public function test_public_search_shows_published_hotels_that_fit_the_party(): void
    {
        $this->createHotel();
        $this->createHotel(['name' => 'Budget Lodge', 'star_rating' => 2, 'amenities' => ['wifi'], 'rooms' => [['name' => 'Single', 'max_adults' => 1, 'price_per_night' => '35.00', 'availability' => 'available']]]);
        $this->createHotel(['name' => 'Hidden Draft', 'status' => 'draft']);
        $this->createHotel(['name' => 'Beta Palace'], $this->createAgency('beta-travel'));

        $all = $this->guest()->getJson($this->onAgency($this->agency, 'hotels?sort=price'))->assertOk()
            ->assertJsonPath('meta.mode', 'listings')->assertJsonPath('meta.amenities.wifi', 'Free Wi-Fi');
        $this->assertSame(['Budget Lodge', 'Palm Court Hotel'], array_column($all->json('data'), 'name'));
        $this->assertSame(['35.00', '120.00'], array_column($all->json('data'), 'price_from'), 'sold-out and inactive rooms do not set the price');
        $this->assertArrayNotHasKey('status', $all->json('data.0'));

        $fits = $this->guest()->getJson($this->onAgency($this->agency, 'hotels?rooms=1&adults=2&children=1'))->assertOk();
        $this->assertSame(['Palm Court Hotel'], array_column($fits->json('data'), 'name'));
        $this->assertSame(2, $fits->json('data.0.matching_rooms'));
        $this->guest()->getJson($this->onAgency($this->agency, 'hotels?rooms=1&adults=6'))->assertOk()->assertJsonCount(0, 'data');
        $this->guest()->getJson($this->onAgency($this->agency, 'hotels?stars=3&amenities[]=pool&search=dubai'))->assertOk()->assertJsonCount(1, 'data');
        $this->guest()->getJson($this->onAgency($this->agency, 'hotels?rooms=3&adults=2'))->assertUnprocessable()->assertJsonValidationErrors(['rooms']);

        $detail = $this->guest()->getJson($this->onAgency($this->agency, 'hotels/palm-court-hotel'))->assertOk();
        $this->assertSame(['Deluxe King', 'Family Suite', 'Penthouse'], array_column($detail->json('data.rooms'), 'name'), 'inactive rooms are hidden');
        $this->assertSame('Not available', $detail->json('data.rooms.2.availability_label'));
        $this->guest()->getJson($this->onAgency($this->agency, 'hotels/hidden-draft'))->assertNotFound();
        $this->guest()->getJson($this->onAgency($this->agency, 'hotels/beta-palace'))->assertNotFound();
    }

    public function test_a_stay_request_records_the_hotel_room_and_the_listed_rate_as_indicative(): void
    {
        $hotel = $this->createHotel();
        [$deluxe, $family, $penthouse, $old] = $hotel['rooms'];

        $reference = $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->stay([
            'hotel_slug' => 'palm-court-hotel', 'room_id' => $deluxe['id'], 'check_in' => $this->future(20), 'check_out' => $this->future(23), 'rooms' => 1, 'total' => '1.00',
        ]))->assertCreated()->json('data.reference');
        $booking = $this->tenant()->runAs($this->agency, fn () => Booking::query()->where('reference', $reference)->firstOrFail());
        $this->assertSame('enquiry', $booking->status);
        $this->assertSame('0.00', $booking->total, 'the agency confirms the price in a quotation');
        $this->assertSame([$this->future(20), $this->future(23), 'Palm Court Hotel, Dubai'], [$booking->travel_date->toDateString(), $booking->return_date->toDateString(), $booking->destination_text]);
        $d = $booking->service_details;
        $this->assertSame([3, 1, 'Deluxe King', 'breakfast'], [$d['nights'], $d['rooms'], $d['room']['name'], $d['board_basis']]);
        $this->assertEquals(['currency' => $this->agency->default_currency, 'price_per_night' => '120.00', 'total' => '360.00'], $d['indicative']);
        $this->assertSame('Palm Court Hotel', $d['hotel']['name']);

        $post = fn (array $details, array $extra = []) => $this->withoutRateLimit()->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->stay($details, $extra));
        $dates = ['check_in' => $this->future(20), 'check_out' => $this->future(22), 'rooms' => 1];
        $post(['hotel_slug' => 'palm-court-hotel', 'room_id' => $deluxe['id']] + $dates, ['adults' => 3, 'children' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['details.rooms']);
        $post(['hotel_slug' => 'palm-court-hotel', 'room_id' => $penthouse['id']] + $dates)->assertUnprocessable()->assertJsonValidationErrors(['details.room_id']);
        $post(['hotel_slug' => 'palm-court-hotel', 'room_id' => $old['id']] + $dates)->assertUnprocessable()->assertJsonValidationErrors(['details.room_id']);
        $post(['hotel_slug' => 'palm-court-hotel', 'rooms' => 3] + $dates)->assertUnprocessable()->assertJsonValidationErrors(['details.rooms']);
        $post(['destination' => 'Abuja', 'check_in' => $this->future(5), 'check_out' => $this->future(5), 'rooms' => 1])->assertUnprocessable()->assertJsonValidationErrors(['details.check_out']);
        $post(['destination' => 'Abuja', 'check_in' => now()->subDay()->toDateString(), 'check_out' => $this->future(2), 'rooms' => 1])->assertUnprocessable()->assertJsonValidationErrors(['details.check_in']);
        $post(['destination' => 'Abuja', 'check_in' => $this->future(5), 'check_out' => $this->future(70), 'rooms' => 1])->assertUnprocessable()->assertJsonValidationErrors(['details.check_out']);
        $post(['check_in' => $this->future(5), 'check_out' => $this->future(7), 'rooms' => 1])->assertUnprocessable()->assertJsonValidationErrors(['details.destination']);
        $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), array_diff_key($this->stay([]), ['details' => 1]))->assertUnprocessable()->assertJsonValidationErrors(['details']);

        // Hotels of other agencies, and unpublished ones, cannot be requested.
        $this->createHotel(['name' => 'Beta Palace'], $this->createAgency('beta-travel'));
        $this->createHotel(['name' => 'Draft House', 'status' => 'draft']);
        $post(['hotel_slug' => 'beta-palace'] + $dates)->assertUnprocessable()->assertJsonValidationErrors(['details.hotel_slug']);
        $post(['hotel_slug' => 'draft-house'] + $dates)->assertUnprocessable()->assertJsonValidationErrors(['details.hotel_slug']);

        // Any hotel in a destination, with preferences; a room on request has no rate.
        $ref2 = $post(['destination' => 'Abuja city centre', 'star_rating' => 4, 'board_basis' => 'breakfast'] + $dates)->assertCreated()->json('data.reference');
        $ref3 = $post(['hotel_slug' => 'palm-court-hotel', 'room_id' => $family['id']] + $dates)->assertCreated()->json('data.reference');
        $this->staff()->getJson("/api/v1/agency/bookings/{$ref2}")->assertOk()->assertJsonPath('data.destination_text', 'Abuja city centre')
            ->assertJsonPath('data.service_details.star_rating', 4)->assertJsonPath('data.service_details.hotel', null);
        $this->staff()->getJson("/api/v1/agency/bookings/{$ref3}")->assertOk()->assertJsonPath('data.service_details.indicative', null);
        $this->assertSame(3, $this->staff()->getJson('/api/v1/agency/bookings?service_key=hotels')->json('meta.total'));
    }

    public function test_hotel_ids_are_scoped_in_the_database(): void
    {
        $alpha = $this->createHotel();
        $beta = $this->createAgency('beta-travel');
        $this->assertNull($this->tenant()->runAs($beta, fn () => Hotel::query()->find($alpha['id'])));
    }
}
