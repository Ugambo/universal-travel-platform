<?php

namespace Tests\Feature\Catalogue;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Catalogue\Models\TourPackage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogueTest extends TestCase
{
    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = $this->createAgency('alpha-tours');
    }

    private function packagePayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Dubai City Break',
            'price' => '1500.50',
            'duration_days' => 5,
            'duration_nights' => 4,
            'status' => 'published',
            'itinerary' => [
                ['day_number' => 1, 'title' => 'Arrival'],
                ['day_number' => 2, 'title' => 'Desert safari', 'meals' => 'B, D'],
            ],
            'prices' => [
                ['price_type' => 'adult', 'label' => 'Adult (sharing)', 'amount' => '1500.50'],
                ['price_type' => 'child', 'label' => 'Child 2-11', 'amount' => '900'],
            ],
        ], $overrides);
    }

    private function createDestination(Agency $agency, array $data = []): array
    {
        return $this->asStaffOf($this->ownerOf($agency), $agency)
            ->postJson('/api/v1/agency/destinations', array_merge(['name' => 'Dubai', 'country_code' => 'ae', 'status' => 'published'], $data))
            ->assertCreated()->json('data');
    }

    public function test_destination_crud_with_slug_and_scope_derived_from_agency_country(): void
    {
        $owner = $this->ownerOf($this->agency);
        $dubai = $this->createDestination($this->agency);
        $this->assertSame('dubai', $dubai['slug']);
        $this->assertSame('AE', $dubai['country_code']);
        $this->assertSame('international', $dubai['scope']);

        $london = $this->createDestination($this->agency, ['name' => 'London', 'country_code' => 'GB']);
        $this->assertSame('domestic', $london['scope'], 'GB is the agency country');

        $second = $this->createDestination($this->agency, ['name' => 'Dubai']);
        $this->assertSame('dubai-2', $second['slug']);

        $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/destinations', ['name' => 'X', 'country_code' => 'AE', 'slug' => 'dubai'])
            ->assertStatus(409)->assertJsonPath('code', 'slug_taken');

        $this->asStaffOf($owner, $this->agency)->putJson("/api/v1/agency/destinations/{$dubai['id']}", ['summary' => 'Sun and souks', 'attractions' => ['Burj Khalifa']])
            ->assertOk()->assertJsonPath('data.summary', 'Sun and souks')->assertJsonPath('data.slug', 'dubai');

        $this->asStaffOf($owner, $this->agency)->getJson('/api/v1/agency/destinations?search=lond')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->assertDatabaseHas('audit_logs', ['action' => 'destination.created', 'agency_id' => $this->agency->id]);
    }

    public function test_package_saves_itinerary_and_prices_atomically_in_order(): void
    {
        $owner = $this->ownerOf($this->agency);
        $dest = $this->createDestination($this->agency);
        $cat = $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/package-categories', ['name' => 'City breaks'])->assertCreated()->json('data');

        $pkg = $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload([
            'destination_id' => $dest['id'], 'category_id' => $cat['id'], 'discounted_price' => '1399.99',
        ]))->assertCreated()->json('data');

        $this->assertSame('dubai-city-break', $pkg['slug']);
        $this->assertSame('USD', $pkg['currency'], 'defaults to the agency currency');
        $this->assertSame('1500.50', $pkg['price']);
        $this->assertSame('1399.99', $pkg['effective_price']);
        $this->assertSame(['Arrival', 'Desert safari'], array_column($pkg['itinerary'], 'title'));
        $this->assertSame('Dubai', $pkg['destination']['name']);

        // Reorder and drop a day; prices omitted are left untouched.
        $updated = $this->asStaffOf($owner, $this->agency)->putJson("/api/v1/agency/packages/{$pkg['id']}", [
            'itinerary' => [['day_number' => 2, 'title' => 'Desert safari'], ['day_number' => 1, 'title' => 'Arrival'], ['day_number' => 3, 'title' => 'Departure']],
        ])->assertOk()->json('data');
        $this->assertSame(['Desert safari', 'Arrival', 'Departure'], array_column($updated['itinerary'], 'title'));
        $this->assertCount(2, $updated['prices']);

        // A validation failure inside the nested lists changes nothing.
        $this->asStaffOf($owner, $this->agency)->putJson("/api/v1/agency/packages/{$pkg['id']}", [
            'itinerary' => [['day_number' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('itinerary.0.title');
        $this->assertSame(3, $this->tenant()->runAs($this->agency, fn () => TourPackage::find($pkg['id'])->itinerary()->count()));
    }

    public function test_package_validation_rules(): void
    {
        $owner = $this->ownerOf($this->agency);
        $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload([
            'price' => '10.123', 'discounted_price' => '20', 'departure_date' => '2027-05-10', 'return_date' => '2027-05-01',
            'min_group_size' => 10, 'max_group_size' => 2,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['price', 'return_date', 'max_group_size']);

        $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload(['price' => '100', 'discounted_price' => '120']))
            ->assertUnprocessable()->assertJsonValidationErrors('discounted_price');

        $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload(['featured_image_url' => 'javascript:alert(1)']))
            ->assertUnprocessable()->assertJsonValidationErrors('featured_image_url');
    }

    public function test_instant_booking_is_refused_until_integrations_exist(): void
    {
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)
            ->postJson('/api/v1/agency/packages', $this->packagePayload(['booking_mode' => 'instant']))
            ->assertUnprocessable()->assertJsonPath('code', 'instant_requires_integration');
    }

    public function test_publishing_requires_the_service_to_be_enabled(): void
    {
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)
            ->postJson('/api/v1/agency/packages', $this->packagePayload(['service_key' => 'pilgrimage_travel']))
            ->assertUnprocessable()->assertJsonPath('code', 'service_not_enabled');

        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)
            ->postJson('/api/v1/agency/packages', $this->packagePayload(['service_key' => 'pilgrimage_travel', 'status' => 'draft']))
            ->assertCreated();
    }

    public function test_permissions(): void
    {
        $support = $this->staffWithRole($this->agency, 'support_officer');
        $this->asStaffOf($support, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload())->assertForbidden();
        $this->asStaffOf($support, $this->agency)->getJson('/api/v1/agency/destinations')->assertForbidden();

        $content = $this->staffWithRole($this->agency, 'content_manager');
        $this->asStaffOf($content, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload())->assertCreated();

        $booking = $this->staffWithRole($this->agency, 'booking_officer');
        $this->asStaffOf($booking, $this->agency)->getJson('/api/v1/agency/packages')->assertOk()->assertJsonCount(1, 'data');
        $this->asStaffOf($booking, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload())->assertForbidden();
    }

    public function test_guests_cannot_reach_catalogue_administration(): void
    {
        $this->withHeader('X-Agency-Id', $this->agency->uuid)->getJson('/api/v1/agency/packages')->assertUnauthorized();
        $this->postJson($this->onAgency($this->agency, 'agency/destinations'), ['name' => 'X', 'country_code' => 'AE'])->assertUnauthorized();
    }

    public function test_public_catalogue_shows_only_published_items_of_the_host_agency(): void
    {
        $owner = $this->ownerOf($this->agency);
        $dest = $this->createDestination($this->agency);
        $draftDest = $this->createDestination($this->agency, ['name' => 'Secret Island', 'status' => 'draft']);
        $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload(['destination_id' => $dest['id']]))->assertCreated();
        $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload(['title' => 'Unreleased', 'status' => 'draft']))->assertCreated();
        $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload(['title' => 'Island Escape', 'destination_id' => $draftDest['id']]))->assertCreated();
        $this->flushHeaders();

        $list = $this->getJson($this->onAgency($this->agency, 'packages'))->assertOk();
        $this->assertEqualsCanonicalizing(['Dubai City Break', 'Island Escape'], array_column($list->json('data'), 'title'));

        $this->getJson($this->onAgency($this->agency, 'packages/unreleased'))->assertNotFound();
        $this->getJson($this->onAgency($this->agency, 'destinations/secret-island'))->assertNotFound();
        $this->getJson($this->onAgency($this->agency, 'packages/island-escape'))->assertOk()->assertJsonPath('data.destination', null);

        $detail = $this->getJson($this->onAgency($this->agency, 'destinations/dubai'))->assertOk();
        $this->assertSame(['Dubai City Break'], array_column($detail->json('data.packages'), 'title'));
        $this->getJson($this->onAgency($this->agency, 'destinations'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.packages_count', 1);

        $this->getJson($this->onAgency($this->agency, 'packages/dubai-city-break'))->assertOk()
            ->assertJsonPath('data.itinerary.1.title', 'Desert safari')->assertJsonPath('data.prices.0.amount', '1500.50');

        // Central host has no tenant: public catalogue is unavailable.
        $this->getJson('/api/v1/packages')->assertNotFound();
    }

    public function test_disabling_a_service_hides_its_packages_publicly(): void
    {
        $owner = $this->ownerOf($this->agency);
        $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload())->assertCreated();
        $this->asStaffOf($owner, $this->agency)->putJson('/api/v1/agency/services/tour_packages', ['enabled' => false])->assertOk();
        $this->flushHeaders();

        $this->getJson($this->onAgency($this->agency, 'packages'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->onAgency($this->agency, 'packages/dubai-city-break'))->assertNotFound();
    }

    public function test_public_package_filters_and_sorting(): void
    {
        $owner = $this->ownerOf($this->agency);
        $dubai = $this->createDestination($this->agency);
        $paris = $this->createDestination($this->agency, ['name' => 'Paris', 'country_code' => 'FR']);
        $make = fn (array $o) => $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload($o))->assertCreated();
        $make(['title' => 'Cheap Dubai', 'price' => '500', 'duration_days' => 3, 'destination_id' => $dubai['id'], 'travel_type' => 'family', 'departure_date' => '2027-03-01']);
        $make(['title' => 'Luxury Dubai', 'price' => '5000', 'discounted_price' => '4000', 'duration_days' => 7, 'destination_id' => $dubai['id'], 'travel_type' => 'honeymoon', 'departure_date' => '2027-06-01']);
        $make(['title' => 'Paris Week', 'price' => '2500', 'duration_days' => 7, 'destination_id' => $paris['id'], 'travel_type' => 'family', 'is_featured' => true]);
        $this->flushHeaders();

        $titles = fn (string $q) => array_column($this->getJson($this->onAgency($this->agency, 'packages?'.$q))->assertOk()->json('data'), 'title');

        $this->assertEqualsCanonicalizing(['Cheap Dubai', 'Luxury Dubai'], $titles('destination=dubai'));
        $this->assertSame(['Cheap Dubai', 'Paris Week'], $titles('travel_type=family&sort=price'));
        $this->assertSame(['Paris Week', 'Luxury Dubai'], $titles('min_price=1000&sort=price'), 'filters on the effective (discounted) price');
        $this->assertEqualsCanonicalizing(['Luxury Dubai', 'Paris Week'], $titles('min_days=6'));
        $this->assertSame(['Luxury Dubai'], $titles('departure_from=2027-04-01'));
        $this->assertSame(['Paris Week'], $titles('featured=1'));
        $this->assertSame(['Luxury Dubai', 'Paris Week', 'Cheap Dubai'], $titles('sort=-price'));
        $this->getJson($this->onAgency($this->agency, 'packages?sort=drop table'))->assertUnprocessable();
    }

    public function test_agencies_cannot_see_or_link_each_others_catalogue(): void
    {
        $other = $this->createAgency('beta-travel');
        $alphaDest = $this->createDestination($this->agency, ['name' => 'Alpha Only']);
        $alphaPkg = $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload())->assertCreated()->json('data');
        $this->flushHeaders();

        $betaOwner = $this->ownerOf($other);
        $this->asStaffOf($betaOwner, $other)->getJson("/api/v1/agency/packages/{$alphaPkg['id']}")->assertNotFound();
        $this->asStaffOf($betaOwner, $other)->putJson("/api/v1/agency/destinations/{$alphaDest['id']}", ['name' => 'Hijack'])->assertNotFound();
        $this->asStaffOf($betaOwner, $other)->deleteJson("/api/v1/agency/packages/{$alphaPkg['id']}")->assertNotFound();
        $this->asStaffOf($betaOwner, $other)->postJson('/api/v1/agency/packages', $this->packagePayload(['destination_id' => $alphaDest['id']]))
            ->assertUnprocessable()->assertJsonValidationErrors('destination_id');
        $this->asStaffOf($betaOwner, $other)->getJson('/api/v1/agency/packages')->assertOk()->assertJsonCount(0, 'data');
        $this->flushHeaders();

        $this->getJson($this->onAgency($other, 'packages/dubai-city-break'))->assertNotFound();
        $this->getJson($this->onAgency($other, 'destinations'))->assertOk()->assertJsonCount(0, 'data');

        // Slugs are per agency: beta may reuse alpha's slug.
        $this->asStaffOf($betaOwner, $other)->postJson('/api/v1/agency/packages', $this->packagePayload())->assertCreated()->assertJsonPath('data.slug', 'dubai-city-break');
    }

    public function test_deleting_a_destination_unlinks_its_packages(): void
    {
        $owner = $this->ownerOf($this->agency);
        $dest = $this->createDestination($this->agency);
        $pkg = $this->asStaffOf($owner, $this->agency)->postJson('/api/v1/agency/packages', $this->packagePayload(['destination_id' => $dest['id']]))->json('data');
        $this->asStaffOf($owner, $this->agency)->deleteJson("/api/v1/agency/destinations/{$dest['id']}")->assertOk();
        $this->asStaffOf($owner, $this->agency)->getJson("/api/v1/agency/packages/{$pkg['id']}")->assertOk()->assertJsonPath('data.destination_id', null);
    }

    public function test_media_upload_returns_a_same_origin_url(): void
    {
        Storage::fake('public');
        $content = $this->staffWithRole($this->agency, 'content_manager');
        $url = $this->asStaffOf($content, $this->agency)->post('/api/v1/agency/media', ['file' => UploadedFile::fake()->image('beach.jpg', 800, 600)], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.url');
        $this->assertStringStartsWith('/storage/', $url);

        $this->asStaffOf($this->staffWithRole($this->agency, 'support_officer'), $this->agency)
            ->post('/api/v1/agency/media', ['file' => UploadedFile::fake()->image('x.jpg')], ['Accept' => 'application/json'])->assertForbidden();
    }
}
