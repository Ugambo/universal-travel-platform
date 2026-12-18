<?php

namespace Tests\Feature\Agency;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Notifications\AccountInvitation;
use App\Modules\Platform\Models\PlatformSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AgencyRegistrationTest extends TestCase
{
    private function signupPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'agency' => ['name' => 'Sunrise Trips', 'slug' => 'sunrise-trips', 'country_code' => 'ng', 'default_currency' => 'ngn', 'timezone' => 'Africa/Lagos', 'email' => 'hello@sunrise.test'],
            'owner' => ['name' => 'Tunde', 'email' => 'tunde@sunrise.test', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD],
            'accept_terms' => true,
        ], $overrides);
    }

    public function test_platform_admin_registers_an_agency_with_full_configuration(): void
    {
        $admin = $this->platformAdmin();

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/agencies', [
            'name' => 'Coastal Escapes', 'slug' => 'coastal-escapes', 'default_currency' => 'kes', 'timezone' => 'Africa/Nairobi',
            'country_code' => 'KE', 'email' => 'info@coastal.test', 'plan_key' => 'starter', 'billing_cycle' => 'monthly',
            'services' => ['tour_packages', 'visa_assistance'],
            'owner' => ['name' => 'Wanjiru', 'email' => 'wanjiru@coastal.test'],
        ])->assertCreated()->assertJsonPath('data.status', 'active')->assertJsonPath('data.default_currency', 'KES');

        $agency = Agency::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();
        $detail = $this->actingAs($admin)->getJson("/api/v1/admin/agencies/{$agency->uuid}")->assertOk();
        $detail->assertJsonPath('data.subscription.plan.key', 'starter')
            ->assertJsonPath('data.domains.0.domain', 'coastal-escapes.travel.test')
            ->assertJsonPath('data.owners.0.email', 'wanjiru@coastal.test');
        $enabled = collect($detail->json('data.services'))->where('enabled', true)->pluck('key')->all();
        $this->assertEqualsCanonicalizing(['tour_packages', 'visa_assistance'], $enabled);

        // Owner has no usable default password: they receive a set-password invitation.
        $owner = User::query()->where('email', 'wanjiru@coastal.test')->firstOrFail();
        Notification::assertSentTo($owner, AccountInvitation::class, fn ($n) => str_starts_with($n->url, 'https://coastal-escapes.travel.test/set-password?'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'agency.registered', 'agency_id' => $agency->id]);
    }

    public function test_self_service_signup_creates_a_pending_agency_and_signs_the_owner_in(): void
    {
        $this->postJson('http://platform.test/api/v1/agencies/register', $this->signupPayload())
            ->assertCreated()
            ->assertJsonPath('data.agency.status', 'pending_verification')
            ->assertJsonPath('data.memberships.0.role.key', 'agency_owner');

        $agency = Agency::query()->where('slug', 'sunrise-trips')->firstOrFail();
        $this->assertSame('NGN', $agency->default_currency);
        $this->assertAuthenticated('web');

        // Owner can configure the pending agency, but its website is not public yet.
        $this->withHeader('X-Agency-Id', $agency->uuid)->getJson('/api/v1/agency/context')
            ->assertOk()->assertJsonPath('data.subscription.status', 'trialing');
        $this->getJson($this->onAgency($agency, 'site'))->assertStatus(503);
    }

    public function test_signup_is_unavailable_on_agency_websites_and_when_closed(): void
    {
        $existing = $this->createAgency('alpha-travel');
        $this->postJson($this->onAgency($existing, 'agencies/register'), $this->signupPayload())->assertNotFound();

        PlatformSetting::put('allow_agency_self_registration', false);
        $this->postJson('/api/v1/agencies/register', $this->signupPayload())->assertForbidden()->assertJsonPath('code', 'registration_closed');
    }

    public function test_reserved_taken_and_malformed_slugs_are_rejected(): void
    {
        $this->createAgency('alpha-travel');
        $this->postJson('/api/v1/agencies/register', $this->signupPayload(['agency' => ['slug' => 'admin']]))->assertStatus(409)->assertJsonPath('code', 'slug_taken');
        $this->postJson('/api/v1/agencies/register', $this->signupPayload(['agency' => ['slug' => 'alpha-travel'], 'owner' => ['email' => 'x1@x.test']]))->assertStatus(409);
        $this->postJson('/api/v1/agencies/register', $this->signupPayload(['agency' => ['slug' => 'Bad Slug!'], 'owner' => ['email' => 'x2@x.test']]))->assertStatus(409)->assertJsonPath('code', 'invalid_slug');
        $this->assertSame(1, Agency::query()->count());
    }

    public function test_signup_cannot_attach_an_agency_to_an_existing_account(): void
    {
        $this->createAgency('alpha-travel');
        $this->postJson('/api/v1/agencies/register', $this->signupPayload(['owner' => ['email' => 'owner@alpha-travel.test']]))
            ->assertStatus(409)->assertJsonPath('code', 'email_taken');
    }

    public function test_signup_validates_input(): void
    {
        $this->postJson('/api/v1/agencies/register', ['agency' => ['name' => '']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['agency.name', 'agency.slug', 'agency.timezone', 'owner.email', 'owner.password', 'accept_terms']);
    }

    public function test_owner_updates_profile_settings_and_branding(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $owner = $this->ownerOf($agency);

        $this->asStaffOf($owner, $agency)->putJson('/api/v1/agency/profile', ['name' => 'Alpha Travel Ltd', 'whatsapp' => '+234 800 000 0000', 'default_currency' => 'eur', 'timezone' => 'Europe/Paris'])
            ->assertOk()->assertJsonPath('data.name', 'Alpha Travel Ltd')->assertJsonPath('data.default_currency', 'EUR');

        $this->asStaffOf($owner, $agency)->putJson('/api/v1/agency/settings', [
            'branding' => ['primary_color' => '#123456', 'font_family' => 'Poppins'],
            'website' => ['hero_headline' => 'Go further'],
            'social' => ['instagram' => 'https://instagram.com/alpha'],
        ])->assertOk()->assertJsonPath('data.branding.primary_color', '#123456');

        $this->getJson($this->onAgency($agency, 'site'))
            ->assertJsonPath('data.agency.name', 'Alpha Travel Ltd')
            ->assertJsonPath('data.agency.contact.whatsapp', '+234 800 000 0000')
            ->assertJsonPath('data.settings.website.hero_headline', 'Go further')
            ->assertJsonPath('data.settings.branding.font_family', 'Poppins');

        $this->assertTrue(AuditLog::query()->where('agency_id', $agency->id)->where('action', 'agency.settings.updated')->exists());
    }

    public function test_settings_are_validated_against_the_schema(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $this->asStaffOf($this->ownerOf($agency), $agency)->putJson('/api/v1/agency/settings', [
            'branding' => ['primary_color' => 'red', 'evil_key' => 'x'],
            'social' => ['facebook' => 'javascript:alert(1)'],
            'website' => ['google_maps_embed_url' => 'https://evil.example.com/embed'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['branding', 'branding.primary_color', 'social.facebook', 'website.google_maps_embed_url']);
    }

    public function test_branding_upload_validates_file_type(): void
    {
        \Storage::fake('public');
        $agency = $this->createAgency('alpha-travel');
        $owner = $this->ownerOf($agency);

        $this->asStaffOf($owner, $agency)->post('/api/v1/agency/branding', ['slot' => 'logo', 'file' => UploadedFile::fake()->create('shell.php', 10, 'application/x-php')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');

        $response = $this->asStaffOf($owner, $agency)->post('/api/v1/agency/branding', ['slot' => 'logo', 'file' => UploadedFile::fake()->image('logo.png', 200, 80)], ['Accept' => 'application/json'])
            ->assertCreated();
        $url = $response->json('data.url');
        $this->assertStringContainsString("agencies/{$agency->uuid}/branding/", $url);
        $this->assertStringNotContainsString('logo.png', $url);
        $this->assertSame($url, $response->json('data.settings.branding.logo_url'));
    }
}
