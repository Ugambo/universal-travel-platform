<?php

namespace Tests\Feature\Insurance;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Insurance\Models\InsurancePlan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class InsuranceTest extends TestCase
{
    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = $this->createAgency('alpha-tours');
        $this->staff()->putJson('/api/v1/agency/services/travel_insurance', ['enabled' => true])->assertOk();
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
        Cache::flush(); // many public form posts on purpose

        return $this;
    }

    private function plan(array $overrides = [], ?Agency $agency = null): array
    {
        if ($agency) {
            $this->staff(agency: $agency)->putJson('/api/v1/agency/services/travel_insurance', ['enabled' => true])->assertOk();
        }

        return $this->staff(agency: $agency)->postJson('/api/v1/agency/insurance-plans', array_merge([
            'name' => 'Travel Shield Standard', 'insurer_name' => 'Example Assurance Plc', 'plan_type' => 'single_trip',
            'regions' => ['worldwide_excl_americas', 'schengen'], 'summary' => 'Medical and trip cover for short trips.',
            'benefits' => [['label' => 'Emergency medical expenses', 'limit' => 'EUR 30,000'], ['label' => 'Trip cancellation', 'limit' => 'EUR 1,000']],
            'excess' => 'EUR 50 per claim', 'max_trip_days' => 31, 'min_age' => 0, 'max_age' => 75,
            'price' => '12.50', 'price_basis' => 'per_traveller_per_day', 'policy_wording_url' => 'https://insurer.example/wording.pdf', 'status' => 'published',
        ], $overrides))->assertCreated()->json('data');
    }

    private function request(array $details, array $extra = []): array
    {
        return array_merge(['service_key' => 'travel_insurance', 'adults' => 2, 'children' => 1, 'infants' => 0, 'first_name' => 'Musa', 'last_name' => 'Ibrahim',
            'email' => 'musa@example.com', 'details' => $details], $extra);
    }

    private function future(int $days): string
    {
        return now()->addDays($days)->toDateString();
    }

    public function test_staff_manage_plans_and_publishing_needs_the_service(): void
    {
        $plan = $this->plan();
        $this->assertSame('travel-shield-standard', $plan['slug']);
        $this->assertSame('USD', $plan['currency']);
        $this->assertSame('EUR 30,000', $plan['benefits'][0]['limit']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'insurance_plan.created']);

        $this->staff()->putJson("/api/v1/agency/insurance-plans/{$plan['id']}", ['max_age' => 80])->assertOk()->assertJsonPath('data.max_age', 80);
        $this->staff()->postJson('/api/v1/agency/insurance-plans', ['name' => 'X', 'insurer_name' => 'Y', 'min_age' => 50, 'max_age' => 10, 'policy_wording_url' => 'http://insecure.example', 'regions' => ['mars']])
            ->assertUnprocessable()->assertJsonValidationErrors(['policy_wording_url', 'regions.0']);
        $this->staff()->putJson("/api/v1/agency/insurance-plans/{$plan['id']}", ['min_age' => 90])->assertUnprocessable()->assertJsonValidationErrors(['max_age']);
        $this->staff()->postJson('/api/v1/agency/insurance-plans', ['name' => 'No insurer'])->assertUnprocessable()->assertJsonValidationErrors(['insurer_name']);

        $this->staff($this->staffWithRole($this->agency, 'content_manager'))->postJson('/api/v1/agency/insurance-plans', ['name' => 'X', 'insurer_name' => 'Y'])->assertForbidden();
        $this->staff($this->staffWithRole($this->agency, 'booking_officer'))->getJson('/api/v1/agency/insurance-plans')->assertOk()->assertJsonCount(1, 'data');
        $this->staff(agency: $this->createAgency('beta-travel'))->getJson("/api/v1/agency/insurance-plans/{$plan['id']}")->assertNotFound();

        $this->staff()->putJson('/api/v1/agency/services/travel_insurance', ['enabled' => false])->assertOk();
        $this->staff()->postJson('/api/v1/agency/insurance-plans', ['name' => 'Annual', 'insurer_name' => 'Y', 'status' => 'published'])
            ->assertUnprocessable()->assertJsonPath('code', 'service_not_enabled');
        $this->guest()->getJson($this->onAgency($this->agency, 'insurance-plans'))->assertNotFound();
    }

    public function test_public_plans_and_quote_requests_with_indicative_price(): void
    {
        $this->plan();
        $this->plan(['name' => 'Draft Plan', 'status' => 'draft']);
        $this->plan(['name' => 'Beta Plan'], $this->createAgency('beta-travel'));

        $list = $this->guest()->getJson($this->onAgency($this->agency, 'insurance-plans'))->assertOk();
        $this->assertSame(['Travel Shield Standard'], array_column($list->json('data'), 'name'));
        $this->assertArrayNotHasKey('status', $list->json('data.0'));
        $this->assertStringContainsString('underwritten by the insurer named on each plan, not by Alpha Tours', $list->json('meta.disclaimer'));
        $this->assertSame('plans', $list->json('meta.mode'));

        // 3 travellers × 10 days × 12.50 = 375.00, indicative only.
        $reference = $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->request([
            'plan_slug' => 'travel-shield-standard', 'destination' => 'France and Italy', 'region' => 'schengen',
            'start_date' => $this->future(30), 'end_date' => $this->future(39), 'traveller_ages' => [40, 38, 9], 'total' => '1.00',
        ]))->assertCreated()->json('data.reference');
        $booking = $this->tenant()->runAs($this->agency, fn () => Booking::query()->where('reference', $reference)->firstOrFail());
        $this->assertSame('0.00', $booking->total);
        $this->assertSame('France and Italy', $booking->destination_text);
        $this->assertSame([$this->future(30), $this->future(39)], [$booking->travel_date->toDateString(), $booking->return_date->toDateString()]);
        $d = $booking->service_details;
        $this->assertSame(10, $d['days']);
        $this->assertSame('Example Assurance Plc', $d['plan']['insurer_name']);
        $this->assertEquals(['currency' => 'USD', 'price' => '12.50', 'price_basis' => 'per_traveller_per_day', 'total' => '375.00'], $d['indicative']);

        // Without a plan the agency recommends one.
        $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->request([
            'destination' => 'Saudi Arabia', 'start_date' => $this->future(10), 'end_date' => $this->future(24), 'traveller_ages' => [61, 58, 30], 'pre_existing_conditions' => true,
        ]))->assertCreated();
    }

    public function test_quote_request_validation(): void
    {
        $this->plan();
        $post = fn (array $details, array $extra = []) => $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), $this->request($details, $extra));
        $base = ['plan_slug' => 'travel-shield-standard', 'destination' => 'Spain', 'start_date' => $this->future(5), 'end_date' => $this->future(12), 'traveller_ages' => [40, 38, 9]];

        $post(array_merge($base, ['traveller_ages' => [40, 38]]))->assertUnprocessable()->assertJsonValidationErrors(['details.traveller_ages']);
        $post(array_merge($base, ['traveller_ages' => [40, 80, 9]]))->assertUnprocessable()->assertJsonValidationErrors(['details.traveller_ages']);
        $post(array_merge($base, ['end_date' => $this->future(60)]))->assertUnprocessable()->assertJsonValidationErrors(['details.end_date']);
        $post(array_merge($base, ['end_date' => $this->future(2)]))->assertUnprocessable()->assertJsonValidationErrors(['details.end_date']);
        $post(array_merge($base, ['start_date' => now()->subDay()->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors(['details.start_date']);
        $post(array_merge($base, ['plan_slug' => 'nope']))->assertUnprocessable()->assertJsonValidationErrors(['details.plan_slug']);
        $post(array_merge($base, ['region' => 'mars']))->assertUnprocessable()->assertJsonValidationErrors(['details.region']);
        $post(array_diff_key($base, ['destination' => 1]))->assertUnprocessable()->assertJsonValidationErrors(['details.destination']);
        $this->guest()->postJson($this->onAgency($this->agency, 'bookings'), array_diff_key($this->request([]), ['details' => 1]))
            ->assertUnprocessable()->assertJsonValidationErrors(['details']);

        // Other agencies' and unpublished plans cannot be requested.
        $this->plan(['name' => 'Beta Cover'], $this->createAgency('beta-travel'));
        $this->plan(['name' => 'Hidden Cover', 'status' => 'draft']);
        $post(array_merge($base, ['plan_slug' => 'beta-cover']))->assertUnprocessable()->assertJsonValidationErrors(['details.plan_slug']);
        $post(array_merge($base, ['plan_slug' => 'hidden-cover']))->assertUnprocessable()->assertJsonValidationErrors(['details.plan_slug']);

        $this->assertSame(1, $this->tenant()->runAs($this->createAgency('gamma-trips'), fn () => InsurancePlan::query()->count() + 1));
    }
}
