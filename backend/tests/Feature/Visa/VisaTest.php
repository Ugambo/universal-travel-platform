<?php

namespace Tests\Feature\Visa;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\EmailVerificationService;
use App\Modules\Visa\Models\VisaApplication;
use App\Modules\Visa\Models\VisaApplicationDocument;
use App\Modules\Visa\Models\VisaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VisaTest extends TestCase
{
    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->agency = $this->createAgency('alpha-tours');
    }

    private function reset(): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        Cache::flush(); // these tests send many form posts on purpose

        return $this;
    }

    private function staff(?User $user = null, ?Agency $agency = null): static
    {
        $this->reset();

        return $this->asStaffOf($user ?? $this->ownerOf($agency ?? $this->agency), $agency ?? $this->agency);
    }

    private function as(User $customer): static
    {
        $this->reset();

        return $this->actingAs($customer);
    }

    private function verifiedCustomer(string $email = 'amina@example.com', ?Agency $agency = null): User
    {
        $agency ??= $this->agency;
        $this->reset()->postJson($this->onAgency($agency, 'auth/register'), [
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => $email,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $user = User::query()->where('agency_id', $agency->id)->where('email', $email)->firstOrFail();
        $this->reset()->postJson($this->onAgency($agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($user)])->assertOk();

        return $user->refresh();
    }

    private function service(array $overrides = [], ?Agency $agency = null): array
    {
        return $this->staff(agency: $agency)->postJson('/api/v1/agency/visa-services', array_merge([
            'name' => 'UK Standard Visitor Visa',
            'country_code' => 'gb',
            'visa_category' => 'tourist',
            'short_description' => 'Help preparing a UK visitor visa application.',
            'requirements' => [
                ['label' => 'Passport bio page', 'required' => true],
                ['label' => 'Bank statements (6 months)', 'description' => 'Stamped by the bank.'],
                ['label' => 'Hotel booking', 'required' => false],
            ],
            'processing_time' => 'Usually 3 weeks after biometrics',
            'service_fee' => '150.00',
            'government_fee' => '127.00',
            'status' => 'published',
        ], $overrides))->assertCreated()->json('data');
    }

    private function applicant(array $overrides = []): array
    {
        return array_merge([
            'visa_service' => 'uk-standard-visitor-visa',
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => 'amina@example.com',
            'date_of_birth' => '1990-04-12', 'nationality' => 'ng',
            'passport_number' => 'a1234 5678', 'passport_expiry' => now()->addYears(3)->toDateString(),
            'travel_date' => now()->addMonths(2)->toDateString(), 'return_date' => now()->addMonths(2)->addDays(10)->toDateString(),
            'purpose' => 'Holiday in London.',
            'gender' => 'female', 'phone' => '+234 803 000 0000', 'home_address' => '12 Kofar Soro Road, Katsina', 'place_of_birth' => 'Katsina, Nigeria',
            'occupation' => 'Teacher', 'passport_issuing_country' => 'ng', 'passport_issue_date' => now()->subYears(2)->toDateString(),
            'funding_source' => 'self', 'previous_refusal' => false,
        ], $overrides);
    }

    private function apply(User $customer, array $overrides = [], ?Agency $agency = null): string
    {
        return $this->as($customer)->postJson($this->onAgency($agency ?? $this->agency, 'customer/visa-applications'), $this->applicant($overrides))
            ->assertCreated()->json('data.reference');
    }

    private function pdf(string $name = 'passport.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function mailsTo(string $address, string $event): int
    {
        $count = 0;
        foreach (Notification::sentNotifications()[AnonymousNotifiable::class] ?? [] as $byKey) {
            foreach ($byKey[BookingMessage::class] ?? [] as $sent) {
                if ($sent['notification']->event === $event && ($sent['notifiable']->routes['mail'] ?? null) === $address) {
                    $count++;
                }
            }
        }

        return $count;
    }

    public function test_staff_manage_visa_services_and_publishing_needs_the_service(): void
    {
        $created = $this->service();
        $this->assertSame('uk-standard-visitor-visa', $created['slug']);
        $this->assertSame('GB', $created['country_code']);
        $this->assertSame('USD', $created['currency']);
        $this->assertTrue($created['requirements'][1]['required']);
        $this->assertFalse($created['requirements'][2]['required']);
        $this->assertStringContainsString('not by the travel agency', $created['disclaimer']);

        $this->staff()->putJson("/api/v1/agency/visa-services/{$created['id']}", ['processing_time' => '15 working days'])
            ->assertOk()->assertJsonPath('data.processing_time', '15 working days');
        $this->staff()->postJson('/api/v1/agency/visa-services', ['name' => 'Dup', 'slug' => 'uk-standard-visitor-visa', 'country_code' => 'GB', 'visa_category' => 'business'])
            ->assertStatus(409)->assertJsonPath('code', 'slug_taken');
        $this->staff()->postJson('/api/v1/agency/visa-services', ['name' => 'X', 'country_code' => 'GBR', 'visa_category' => 'spying', 'requirements' => [['required' => true]]])
            ->assertStatus(422)->assertJsonValidationErrors(['country_code', 'visa_category', 'requirements.0.label']);

        $this->assertDatabaseHas('audit_logs', ['action' => 'visa_service.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'visa_service.updated']);

        // Content managers lack services.manage.
        $this->staff($this->staffWithRole($this->agency, 'content_manager'))->getJson('/api/v1/agency/visa-services')->assertForbidden();
        // Booking officers can read services (visa.manage) but not change them.
        $officer = $this->staffWithRole($this->agency, 'booking_officer');
        $this->staff($officer)->getJson('/api/v1/agency/visa-services')->assertOk()->assertJsonCount(1, 'data');
        $this->staff($officer)->putJson("/api/v1/agency/visa-services/{$created['id']}", ['name' => 'Nope'])->assertForbidden();

        // Another agency cannot see or edit it.
        $beta = $this->createAgency('beta-travel');
        $this->staff(agency: $beta)->getJson("/api/v1/agency/visa-services/{$created['id']}")->assertNotFound();

        // Publishing needs the visa assistance service enabled.
        $this->staff()->putJson('/api/v1/agency/services/visa_assistance', ['enabled' => false])->assertOk();
        $this->staff()->postJson('/api/v1/agency/visa-services', ['name' => 'Schengen', 'country_code' => 'FR', 'visa_category' => 'tourist', 'status' => 'published'])
            ->assertStatus(422)->assertJsonPath('code', 'service_not_enabled');
        $this->reset()->getJson($this->onAgency($this->agency, 'visa'))->assertNotFound();
    }

    public function test_public_listing_shows_published_services_only(): void
    {
        $this->service();
        $this->service(['name' => 'UAE Business Visa', 'country_code' => 'AE', 'visa_category' => 'business']);
        $this->service(['name' => 'Draft Visa', 'country_code' => 'CA', 'status' => 'draft']);

        $list = $this->reset()->getJson($this->onAgency($this->agency, 'visa'))->assertOk();
        $this->assertEqualsCanonicalizing(['UK Standard Visitor Visa', 'UAE Business Visa'], array_column($list->json('data'), 'name'));
        $this->assertSame(['AE', 'GB'], $list->json('meta.countries'));
        $this->assertArrayNotHasKey('status', $list->json('data.0'));
        $this->assertStringContainsString('relevant government authority', $list->json('meta.disclaimer'));

        $this->reset()->getJson($this->onAgency($this->agency, 'visa?category=business'))->assertJsonCount(1, 'data');
        $this->reset()->getJson($this->onAgency($this->agency, 'visa?country=gb'))->assertJsonPath('data.0.slug', 'uk-standard-visitor-visa');
        $this->reset()->getJson($this->onAgency($this->agency, 'visa/draft-visa'))->assertNotFound();
        $this->reset()->getJson($this->onAgency($this->agency, 'visa/uk-standard-visitor-visa'))->assertOk()
            ->assertJsonPath('data.government_fee', '127.00');

        // Another agency's site does not show them.
        $beta = $this->createAgency('beta-travel');
        $this->reset()->getJson($this->onAgency($beta, 'visa'))->assertOk()->assertJsonCount(0, 'data');
        $this->reset()->getJson($this->onAgency($beta, 'visa/uk-standard-visitor-visa'))->assertNotFound();
    }

    public function test_customer_applies_and_passport_is_encrypted_and_masked_for_staff_without_permission(): void
    {
        $this->service();
        // Applying needs a signed-in, verified customer.
        $this->reset()->postJson($this->onAgency($this->agency, 'customer/visa-applications'), $this->applicant())->assertUnauthorized();
        $customer = $this->verifiedCustomer();

        $this->as($customer)->postJson($this->onAgency($this->agency, 'customer/visa-applications'), $this->applicant([
            'passport_expiry' => now()->subDay()->toDateString(), 'passport_number' => 'AB-12', 'return_date' => now()->addMonth()->toDateString(),
        ]))->assertStatus(422)->assertJsonValidationErrors(['passport_expiry', 'passport_number', 'return_date']);
        $this->as($customer)->postJson($this->onAgency($this->agency, 'customer/visa-applications'), $this->applicant(['visa_service' => 'nope']))->assertNotFound();

        $reference = $this->apply($customer);
        $this->assertMatchesRegularExpression('/^VA-\d{4}-[A-Z2-9]{6}$/', $reference);

        $app = $this->tenant()->runAs($this->agency, fn () => VisaApplication::query()->where('reference', $reference)->firstOrFail());
        $this->assertSame('A12345678', $app->passport_number);
        $this->assertSame('submitted', $app->status);
        $this->assertSame('UK Standard Visitor Visa', $app->service_snapshot['name']);
        $raw = DB::table('visa_applications')->where('id', $app->id)->value('passport_number');
        $this->assertStringNotContainsString('12345678', $raw);

        // The applicant sees their own data in full, without internal notes.
        $own = $this->as($customer)->getJson($this->onAgency($this->agency, "customer/visa-applications/{$reference}"))->assertOk();
        $own->assertJsonPath('data.applicant.passport_number', 'A12345678')->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.can_withdraw', true)->assertJsonPath('data.history.0.to_status', 'submitted');
        $this->assertArrayNotHasKey('internal_notes', $own->json('data'));
        $this->assertStringContainsString('not by the travel agency', $own->json('data.disclaimer'));
        $this->as($customer)->getJson($this->onAgency($this->agency, 'customer/visa-applications'))->assertJsonCount(1, 'data');

        // Staff with view_sensitive see it; others see it masked.
        $this->staff()->getJson("/api/v1/agency/visa-applications/{$reference}")->assertOk()
            ->assertJsonPath('data.applicant.passport_number', 'A12345678')->assertJsonPath('data.next_statuses', ['under_review', 'documents_required', 'cancelled']);
        $role = $this->tenant()->runAs($this->agency, function () {
            $role = Role::query()->create(['name' => 'Visa desk', 'key' => 'visa_desk', 'scope' => 'agency']);
            $role->permissions()->sync(Permission::query()->whereIn('key', ['visa.manage'])->pluck('id'));

            return $role;
        });
        $desk = $this->staffWithRole($this->agency, 'booking_officer', 'desk@alpha.test');
        DB::table('agency_user')->where('user_id', $desk->id)->update(['role_id' => $role->id]);
        $this->staff($desk)->getJson("/api/v1/agency/visa-applications/{$reference}")->assertOk()
            ->assertJsonPath('data.applicant.passport_number', '••••678')->assertJsonPath('data.passport_visible', false);
        $this->staff($desk)->getJson('/api/v1/agency/visa-applications')->assertOk()->assertJsonPath('data.0.applicant.passport_number', '••••678');
        $this->staff($desk)->putJson("/api/v1/agency/visa-applications/{$reference}", ['passport_number' => 'B9999999'])->assertForbidden();

        // Support officers have no visa.manage.
        $this->staff($this->staffWithRole($this->agency, 'support_officer'))->getJson('/api/v1/agency/visa-applications')->assertForbidden();

        // The agency inbox and the applicant are notified.
        $this->assertSame(1, $this->mailsTo('amina@example.com', 'visa.received'));
        $this->assertSame(1, $this->mailsTo($this->agency->email, 'visa.submitted'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'visa_application.submitted']);
        $this->assertStringNotContainsString('A12345678', (string) DB::table('audit_logs')->pluck('new_values')->implode(' '));
    }

    public function test_review_workflow_with_documents_and_history(): void
    {
        $this->service();
        $customer = $this->verifiedCustomer();
        $reference = $this->apply($customer);
        $url = fn (string $path = '') => $this->onAgency($this->agency, "customer/visa-applications/{$reference}{$path}");

        // Customer uploads; only PDF/JPG/PNG within the size limit.
        $this->as($customer)->post($url('/documents'), ['file' => UploadedFile::fake()->create('notes.exe', 10, 'application/x-msdownload')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->as($customer)->post($url('/documents'), ['file' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $doc = $this->as($customer)->post($url('/documents'), ['file' => $this->pdf(), 'requirement' => 'Passport bio page'], ['Accept' => 'application/json'])
            ->assertOk()->json('data.documents.0');
        $this->assertSame('pending_review', $doc['status']);
        $this->assertTrue($doc['can_remove']);
        $stored = $this->tenant()->runAs($this->agency, fn () => VisaApplicationDocument::query()->findOrFail($doc['id']));
        Storage::disk('local')->assertExists($stored->path);
        $this->assertStringStartsWith("agencies/{$this->agency->id}/visa/", $stored->path);
        $this->assertArrayNotHasKey('path', $doc);

        // Download: the applicant and staff with view_sensitive.
        $this->as($customer)->get($url("/documents/{$doc['id']}"))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('passport.pdf');
        $this->staff()->get("/api/v1/agency/visa-applications/{$reference}/documents/{$doc['id']}")->assertOk();

        // A note is required for "documents required"; invalid transitions are refused.
        $this->staff()->postJson("/api/v1/agency/visa-applications/{$reference}/status", ['status' => 'approved'])
            ->assertStatus(422)->assertJsonPath('code', 'invalid_transition');
        $this->staff()->postJson("/api/v1/agency/visa-applications/{$reference}/status", ['status' => 'documents_required'])
            ->assertStatus(422)->assertJsonPath('code', 'note_required');
        $this->staff()->postJson("/api/v1/agency/visa-applications/{$reference}/status", ['status' => 'under_review'])->assertOk();

        // Staff reject the statement-less upload and ask for bank statements.
        $this->staff()->putJson("/api/v1/agency/visa-applications/{$reference}/documents/{$doc['id']}", ['status' => 'rejected'])
            ->assertStatus(422)->assertJsonPath('code', 'note_required');
        $this->staff()->putJson("/api/v1/agency/visa-applications/{$reference}/documents/{$doc['id']}", ['status' => 'accepted'])
            ->assertOk()->assertJsonPath('data.documents.0.status', 'accepted');
        $this->staff()->postJson("/api/v1/agency/visa-applications/{$reference}/status", ['status' => 'documents_required', 'note' => 'Please add 6 months of bank statements.'])
            ->assertOk()->assertJsonPath('data.status', 'documents_required');
        $this->assertSame(1, $this->mailsTo('amina@example.com', 'visa.documents_required'));

        // Reviewed documents can no longer be removed by the applicant.
        $this->as($customer)->deleteJson($url("/documents/{$doc['id']}"))->assertForbidden();

        $second = $this->as($customer)->post($url('/documents'), ['file' => UploadedFile::fake()->image('statement.png'), 'requirement' => 'Bank statements (6 months)'], ['Accept' => 'application/json'])
            ->assertOk()->json('data.documents.1');
        $this->as($customer)->deleteJson($url("/documents/{$second['id']}"))->assertOk()->assertJsonCount(1, 'data.documents');
        $this->as($customer)->post($url('/documents'), ['file' => $this->pdf('statement.pdf'), 'requirement' => 'Bank statements (6 months)'], ['Accept' => 'application/json'])->assertOk();

        $this->as($customer)->postJson($url('/resubmit'), ['note' => 'Statements added.'])->assertOk()
            ->assertJsonPath('data.status', 'under_review')->assertJsonPath('data.can_resubmit', false);
        $this->assertSame(1, $this->mailsTo($this->agency->email, 'visa.resubmitted'));
        $this->as($customer)->postJson($url('/resubmit'))->assertStatus(422)->assertJsonPath('code', 'invalid_transition');

        // Lodged with the authority, then the authority's decision is recorded.
        $this->staff()->postJson("/api/v1/agency/visa-applications/{$reference}/status", ['status' => 'processing', 'note' => 'Biometrics booked for next week.'])->assertOk();
        $this->as($customer)->postJson($url('/withdraw'))->assertStatus(422);
        $approved = $this->staff()->postJson("/api/v1/agency/visa-applications/{$reference}/status", ['status' => 'approved'])->assertOk();
        $this->assertNotNull($approved->json('data.decided_at'));
        $this->assertSame(1, $this->mailsTo('amina@example.com', 'visa.approved'));

        // Closed: no more uploads.
        $this->as($customer)->post($url('/documents'), ['file' => $this->pdf('late.pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'visa_application_closed');
        $this->staff()->postJson("/api/v1/agency/visa-applications/{$reference}/status", ['status' => 'completed'])->assertOk();

        $history = $this->as($customer)->getJson($url())->assertOk()->json('data.history');
        $this->assertSame(['submitted', 'under_review', 'documents_required', 'under_review', 'processing', 'approved', 'completed'], array_column($history, 'to_status'));
        $this->assertSame('Please add 6 months of bank statements.', $history[2]['note']);
        $this->assertNull($history[1]['actor_name']); // staff names stay internal
        $this->assertSame('customer', $history[3]['actor_type']);
        $this->assertNotNull($this->staff()->getJson("/api/v1/agency/visa-applications/{$reference}")->json('data.history.1.actor_name'));
    }

    public function test_withdrawal_assignment_and_staff_created_applications(): void
    {
        $this->service();
        $customer = $this->verifiedCustomer();
        $reference = $this->apply($customer);

        $officer = $this->staffWithRole($this->agency, 'booking_officer');
        $this->staff()->putJson("/api/v1/agency/visa-applications/{$reference}", ['assigned_to' => $officer->id, 'internal_notes' => 'VIP client'])
            ->assertOk()->assertJsonPath('data.assignee.id', $officer->id)->assertJsonPath('data.internal_notes', 'VIP client');
        $outsider = $this->ownerOf($this->createAgency('beta-travel'));
        $this->staff()->putJson("/api/v1/agency/visa-applications/{$reference}", ['assigned_to' => $outsider->id])
            ->assertStatus(422)->assertJsonValidationErrors(['assigned_to']);
        $this->staff()->getJson("/api/v1/agency/visa-applications?assigned_to={$officer->id}")->assertJsonCount(1, 'data');
        $this->staff()->getJson('/api/v1/agency/visa-applications?assigned_to=none')->assertJsonCount(0, 'data');
        $this->staff($officer)->getJson('/api/v1/agency/visa-applications?assigned_to=me')->assertJsonCount(1, 'data');

        $this->as($customer)->postJson($this->onAgency($this->agency, "customer/visa-applications/{$reference}/withdraw"), ['note' => 'Trip postponed.'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(1, $this->mailsTo($this->agency->email, 'visa.withdrawn'));
        $this->staff()->postJson("/api/v1/agency/visa-applications/{$reference}/status", ['status' => 'under_review'])->assertStatus(422);
        $this->staff()->putJson("/api/v1/agency/visa-applications/{$reference}", ['first_name' => 'Changed'])
            ->assertStatus(422)->assertJsonPath('code', 'visa_application_closed');

        // Staff file an application for a walk-in customer, with a draft service.
        $draft = $this->service(['name' => 'Canada Visitor', 'country_code' => 'CA', 'status' => 'draft']);
        $customerId = $this->tenant()->runAs($this->agency, fn () => Customer::query()->value('id'));
        $made = $this->staff()->postJson('/api/v1/agency/visa-applications', array_merge($this->applicant(), [
            'visa_service_id' => $draft['id'], 'customer_id' => $customerId,
        ]))->assertCreated();
        $made->assertJsonPath('data.destination_country', 'CA')->assertJsonPath('data.history.0.actor_type', 'staff');
        $this->staff()->post("/api/v1/agency/visa-applications/{$made->json('data.reference')}/documents", ['file' => $this->pdf('visa-letter.pdf')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.documents.0.status', 'accepted');

        // Another agency's service or customer is rejected.
        $beta = $this->createAgency('gamma-trips');
        $foreign = $this->service(['name' => 'Foreign'], $beta);
        $this->staff()->postJson('/api/v1/agency/visa-applications', array_merge($this->applicant(), [
            'visa_service_id' => $foreign['id'], 'customer_id' => $customerId,
        ]))->assertStatus(422)->assertJsonValidationErrors(['visa_service_id']);
    }

    public function test_applications_are_isolated_between_customers_and_agencies(): void
    {
        $this->service();
        $amina = $this->verifiedCustomer();
        $reference = $this->apply($amina);
        $doc = $this->as($amina)->post($this->onAgency($this->agency, "customer/visa-applications/{$reference}/documents"), ['file' => $this->pdf()], ['Accept' => 'application/json'])
            ->json('data.documents.0.id');

        $other = $this->verifiedCustomer('tunde@example.com');
        $this->as($other)->getJson($this->onAgency($this->agency, "customer/visa-applications/{$reference}"))->assertNotFound();
        $this->as($other)->get($this->onAgency($this->agency, "customer/visa-applications/{$reference}/documents/{$doc}"))->assertNotFound();
        $this->as($other)->postJson($this->onAgency($this->agency, "customer/visa-applications/{$reference}/withdraw"))->assertNotFound();
        $this->as($other)->getJson($this->onAgency($this->agency, 'customer/visa-applications'))->assertJsonCount(0, 'data');

        $beta = $this->createAgency('beta-travel');
        $this->staff(agency: $beta)->getJson("/api/v1/agency/visa-applications/{$reference}")->assertNotFound();
        $this->staff(agency: $beta)->get("/api/v1/agency/visa-applications/{$reference}/documents/{$doc}")->assertNotFound();
        $this->staff(agency: $beta)->getJson('/api/v1/agency/visa-applications')->assertJsonCount(0, 'data');

        // The tenant scope holds at the model layer too.
        $this->assertSame(0, $this->tenant()->runAs($beta, fn () => VisaApplication::query()->count() + VisaApplicationDocument::query()->count() + VisaService::query()->count()));

        // An unverified customer cannot use visa assistance.
        $this->reset()->postJson($this->onAgency($this->agency, 'auth/register'), [
            'first_name' => 'Uche', 'last_name' => 'Obi', 'email' => 'uche@example.com',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $unverified = User::query()->where('email', 'uche@example.com')->firstOrFail();
        $this->as($unverified)->postJson($this->onAgency($this->agency, 'customer/visa-applications'), $this->applicant())
            ->assertForbidden()->assertJsonPath('code', 'email_verification_required');
    }
}
