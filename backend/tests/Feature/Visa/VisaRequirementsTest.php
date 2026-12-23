<?php

namespace Tests\Feature\Visa;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Customers\Models\CustomerDocument;
use App\Modules\Identity\Services\EmailVerificationService;
use App\Modules\Visa\Models\VisaApplication;
use App\Modules\Visa\Models\VisaApplicationDocument;
use App\Modules\Visa\Support\VisaCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The applicant details visa forms ask for, the passport validity rule, the document checklist, and reuse of profile passport files. */
class VisaRequirementsTest extends TestCase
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
        Cache::flush();

        return $this;
    }

    private function staff(?User $user = null): static
    {
        return $this->reset()->asStaffOf($user ?? $this->ownerOf($this->agency), $this->agency);
    }

    private function as(User $customer): static
    {
        return $this->reset()->actingAs($customer);
    }

    private function customer(string $email = 'amina@example.com'): User
    {
        $this->reset()->postJson($this->onAgency($this->agency, 'auth/register'), [
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $user = User::query()->where('agency_id', $this->agency->id)->where('email', $email)->firstOrFail();
        $this->reset()->postJson($this->onAgency($this->agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($user)])->assertOk();

        return $user->refresh();
    }

    private function service(array $overrides = []): array
    {
        return $this->staff()->postJson('/api/v1/agency/visa-services', array_merge([
            'name' => 'UAE Tourist Visa', 'country_code' => 'ae', 'visa_category' => 'tourist', 'status' => 'published',
            'passport_validity_months' => 6,
            'requirements' => [
                ['label' => 'Passport data page', 'required' => true, 'kind' => 'passport_data_page'],
                ['label' => 'Passport photo', 'required' => true, 'kind' => 'passport_photo'],
                ['label' => 'Bank statements', 'required' => true],
                ['label' => 'Hotel booking', 'required' => false],
            ],
        ], $overrides))->assertCreated()->json('data');
    }

    private function applicant(array $overrides = []): array
    {
        return array_merge([
            'visa_service' => 'uae-tourist-visa',
            'first_name' => 'Amina', 'last_name' => 'Bello', 'gender' => 'female', 'email' => 'amina@example.com', 'phone' => '+234 803 000 0000',
            'home_address' => '12 Kofar Soro Road, Katsina', 'occupation' => 'Teacher', 'employer' => 'Government Girls College, Katsina',
            'date_of_birth' => '1990-04-12', 'place_of_birth' => 'Katsina, Nigeria', 'marital_status' => 'married', 'nationality' => 'ng',
            'passport_number' => 'A12345678', 'passport_issuing_country' => 'ng', 'passport_issue_date' => now()->subYears(2)->toDateString(),
            'passport_expiry' => now()->addYears(3)->toDateString(),
            'travel_date' => now()->addMonths(2)->toDateString(), 'return_date' => now()->addMonths(2)->addDays(10)->toDateString(),
            'purpose' => 'Holiday in Dubai.', 'accommodation' => 'Hotel in Deira', 'funding_source' => 'self', 'previous_refusal' => false,
            'emergency_contact_name' => 'Musa Bello', 'emergency_contact_phone' => '+234 803 111 1111',
        ], $overrides);
    }

    private function apply(User $customer, array $overrides = []): string
    {
        return $this->as($customer)->postJson($this->onAgency($this->agency, 'customer/visa-applications'), $this->applicant($overrides))
            ->assertCreated()->json('data.reference');
    }

    private function jpeg(int $w, int $h): UploadedFile
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 210, 200));
        $path = tempnam(sys_get_temp_dir(), 'scan').'.jpg';
        imagejpeg($image, $path);

        return new UploadedFile($path, 'scan.jpg', 'image/jpeg', null, true);
    }

    public function test_the_form_asks_for_what_visa_forms_need_and_keeps_the_sensitive_parts_encrypted(): void
    {
        $this->service();
        $customer = $this->customer();
        $url = $this->onAgency($this->agency, 'customer/visa-applications');

        $missing = $this->applicant();
        unset($missing['gender'], $missing['home_address'], $missing['place_of_birth'], $missing['occupation'], $missing['passport_issue_date'],
            $missing['passport_issuing_country'], $missing['funding_source'], $missing['previous_refusal'], $missing['travel_date'], $missing['purpose'], $missing['phone']);
        $this->as($customer)->postJson($url, $missing)->assertStatus(422)->assertJsonValidationErrors([
            'gender', 'home_address', 'place_of_birth', 'occupation', 'passport_issue_date', 'passport_issuing_country', 'funding_source', 'previous_refusal', 'travel_date', 'purpose', 'phone',
        ]);
        // Conditional details, and dates that contradict each other.
        $this->as($customer)->postJson($url, $this->applicant([
            'funding_source' => 'sponsor', 'previous_refusal' => true, 'gender' => 'other',
            'passport_issue_date' => '1989-01-01', 'passport_expiry' => now()->addYears(3)->toDateString(),
        ]))->assertStatus(422)->assertJsonValidationErrors(['sponsor_details', 'refusal_details', 'gender', 'passport_issue_date'])
            ->assertJsonPath('errors.refusal_details.0', 'Say which country refused the visa, when, and the reason given.');

        $reference = $this->apply($customer, [
            'funding_source' => 'sponsor', 'sponsor_details' => 'My brother, Musa Bello, Dubai resident', 'previous_refusal' => true,
            'refusal_details' => 'UK visitor visa refused in 2022: funds not shown.', 'passport_issuing_country' => 'ng',
        ]);
        $row = DB::table('visa_applications')->where('reference', $reference)->first();
        $this->assertStringNotContainsString('Kofar Soro', (string) $row->home_address);
        $this->assertStringNotContainsString('funds not shown', (string) $row->refusal_details);
        $this->assertSame('NG', $row->passport_issuing_country);

        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/visa-applications/{$reference}"))->assertOk()
            ->assertJsonPath('data.applicant.home_address', '12 Kofar Soro Road, Katsina')
            ->assertJsonPath('data.applicant.gender_label', 'Female')
            ->assertJsonPath('data.applicant.place_of_birth', 'Katsina, Nigeria')
            ->assertJsonPath('data.funding_source', 'sponsor')
            ->assertJsonPath('data.previous_refusal', true)
            ->assertJsonPath('data.refusal_details', 'UK visitor visa refused in 2022: funds not shown.');

        // Staff switching to self-funded and no refusal clears the details that no longer apply.
        $this->staff()->putJson("/api/v1/agency/visa-applications/{$reference}", ['funding_source' => 'self', 'previous_refusal' => false])->assertOk()
            ->assertJsonPath('data.sponsor_details', null)->assertJsonPath('data.refusal_details', null);
    }

    public function test_the_passport_must_stay_valid_for_the_months_the_service_sets(): void
    {
        $this->service();
        $customer = $this->customer();
        $return = now()->addMonths(2)->addDays(10);
        $this->as($customer)->postJson($this->onAgency($this->agency, 'customer/visa-applications'), $this->applicant([
            'passport_expiry' => $return->copy()->addMonths(3)->toDateString(),
        ]))->assertStatus(422)->assertJsonValidationErrors(['passport_expiry'])
            ->assertJsonPath('errors.passport_expiry.0', fn (string $m) => str_contains($m, 'at least 6 months after the return date')
                && str_contains($m, $return->copy()->addMonths(6)->format('j M Y')));

        $reference = $this->apply($customer, ['passport_expiry' => $return->copy()->addMonths(7)->toDateString()]);
        // The rule travels with the application: moving the return date later is checked too.
        $this->staff()->putJson("/api/v1/agency/visa-applications/{$reference}", ['return_date' => $return->copy()->addMonths(2)->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors(['passport_expiry']);

        // A service without the rule only needs an unexpired passport.
        $this->service(['name' => 'Transit Visa', 'passport_validity_months' => null]);
        $this->apply($customer, ['visa_service' => 'transit-visa', 'passport_expiry' => $return->copy()->addDays(1)->toDateString()]);
    }

    public function test_the_checklist_follows_each_requirement_and_profile_passport_files_are_reused(): void
    {
        $this->service();
        $customer = $this->customer();
        $reference = $this->apply($customer);
        $base = $this->onAgency($this->agency, "customer/visa-applications/{$reference}");

        $this->as($customer)->getJson($base)->assertOk()
            ->assertJsonPath('data.checklist.0', ['label' => 'Passport data page', 'description' => null, 'required' => true, 'kind' => 'passport_data_page', 'status' => 'missing', 'documents_count' => 0])
            ->assertJsonPath('data.checklist.3.required', false)
            ->assertJsonPath('data.profile_documents', ['passport_photo' => false, 'passport_data_page' => false]);
        $this->as($customer)->postJson("{$base}/documents/from-profile", ['type' => 'passport_data_page'])->assertNotFound()
            ->assertJsonPath('message', 'There is no passport data page on your profile. Upload one on your profile page first.');

        // The customer keeps a scan on their profile, then uses it for the application.
        $this->as($customer)->post($this->onAgency($this->agency, 'customer/documents/passport_data_page'), ['file' => $this->jpeg(1600, 1100)], ['Accept' => 'application/json'])->assertOk();
        $this->as($customer)->getJson($base)->assertJsonPath('data.profile_documents.passport_data_page', true);
        $this->as($customer)->postJson("{$base}/documents/from-profile", ['type' => 'passport_data_page'])->assertOk()
            ->assertJsonPath('data.checklist.0.status', 'pending_review')
            ->assertJsonPath('data.documents.0.requirement', 'Passport data page')
            ->assertJsonPath('data.documents.0.source', 'profile')
            ->assertJsonPath('data.documents.0.original_name', 'Passport data page.jpg')
            ->assertJsonPath('data.documents.0.can_remove', true);
        $this->as($customer)->postJson("{$base}/documents/from-profile", ['type' => 'passport_data_page'])->assertStatus(422)->assertJsonPath('code', 'requirement_provided');
        $this->as($customer)->postJson("{$base}/documents/from-profile", ['type' => 'visa'])->assertStatus(422);

        // The copy is a file of its own: removing the profile scan leaves what was sent.
        [$profile, $copy] = $this->tenant()->runAs($this->agency, fn () => [
            CustomerDocument::query()->where('type', 'passport_data_page')->firstOrFail(),
            VisaApplicationDocument::query()->firstOrFail(),
        ]);
        $this->assertNotSame($profile->path, $copy->path);
        $this->assertStringStartsWith("agencies/{$this->agency->id}/visa/", $copy->path);
        $this->assertSame(Storage::disk('local')->get($profile->path), Storage::disk('local')->get($copy->path));
        $this->as($customer)->deleteJson($this->onAgency($this->agency, 'customer/documents/passport_data_page'))->assertOk();
        Storage::disk('local')->assertExists($copy->path);

        // Staff review moves the checklist on; a refused file asks for a new one.
        $this->staff()->putJson("/api/v1/agency/visa-applications/{$reference}/documents/{$copy->id}", ['status' => 'rejected', 'note' => 'Glare over the name.'])
            ->assertOk()->assertJsonPath('data.checklist.0.status', 'rejected');
        $this->staff()->postJson("/api/v1/agency/visa-applications/{$reference}/documents", ['file' => $this->jpeg(1600, 1100), 'requirement' => 'Passport data page'])
            ->assertOk()->assertJsonPath('data.checklist.0.status', 'accepted');

        // Another customer cannot reach this application.
        $other = $this->customer('bola@example.com');
        $this->as($other)->postJson("{$base}/documents/from-profile", ['type' => 'passport_data_page'])->assertNotFound();
    }

    public function test_staff_can_add_the_customers_profile_photo_only_with_sensitive_access(): void
    {
        $this->service();
        $customer = $this->customer();
        $reference = $this->apply($customer);
        $this->as($customer)->post($this->onAgency($this->agency, 'customer/documents/passport_photo'), ['file' => $this->jpeg(700, 900)], ['Accept' => 'application/json'])->assertOk();
        $url = "/api/v1/agency/visa-applications/{$reference}/documents/from-profile";

        $this->staff($this->staffWithRole($this->agency, 'support_officer'))->postJson($url, ['type' => 'passport_photo'])->assertForbidden();
        $this->staff($this->staffWithRole($this->agency, 'content_manager'))->postJson($url, ['type' => 'passport_photo'])->assertForbidden();
        $this->staff()->getJson("/api/v1/agency/visa-applications/{$reference}")->assertJsonPath('data.profile_documents.passport_photo', true);
        $this->staff($this->staffWithRole($this->agency, 'booking_officer'))->postJson($url, ['type' => 'passport_photo'])->assertOk()
            ->assertJsonPath('data.checklist.1.status', 'pending_review')
            ->assertJsonPath('data.documents.0.uploaded_by_type', 'staff')
            ->assertJsonPath('data.documents.0.source', 'profile');
        $audit = DB::table('audit_logs')->where('action', 'visa_document.uploaded')->where('agency_id', $this->agency->id)->latest('id')->value('new_values');
        $this->assertSame('profile', json_decode((string) $audit, true)['source']);
    }

    public function test_services_keep_requirement_kinds_and_older_requirements_are_recognised(): void
    {
        $options = $this->staff()->getJson('/api/v1/agency/visa-options')->assertOk()->json('data');
        $this->assertSame(VisaCatalog::COMMON_REQUIREMENTS, $options['common_requirements']);
        $this->assertArrayHasKey('passport_photo', $options['requirement_kinds']);

        $service = $this->service();
        $this->assertSame(6, $service['passport_validity_months']);
        $this->assertSame(['passport_data_page', 'passport_photo', 'other', 'other'], array_column($service['requirements'], 'kind'));
        $this->staff()->putJson("/api/v1/agency/visa-services/{$service['id']}", ['requirements' => [['label' => 'X', 'kind' => 'visa']]])->assertStatus(422);
        $this->reset()->getJson($this->onAgency($this->agency, 'visa/uae-tourist-visa'))->assertOk()->assertJsonPath('data.passport_validity_months', 6);
        // A requirement saved without a kind is sent with the one its wording suggests.
        $this->staff()->putJson("/api/v1/agency/visa-services/{$service['id']}", ['requirements' => [['label' => 'Passport photograph']]])->assertOk();
        DB::table('visa_services')->where('id', $service['id'])->update(['requirements' => json_encode([['label' => 'Passport photograph', 'required' => true]])]);
        $this->reset()->getJson($this->onAgency($this->agency, 'visa/uae-tourist-visa'))->assertJsonPath('data.requirements.0.kind', 'passport_photo');

        foreach ([
            'Passport bio page' => 'passport_data_page', 'Copy of passport' => 'passport_data_page', 'Scanned passport' => 'passport_data_page',
            'Two passport photos' => 'passport_photo', 'Passport photograph (white background)' => 'passport_photo', 'Old passports' => 'other', 'Bank statement' => 'other',
        ] as $label => $kind) {
            $this->assertSame($kind, VisaCatalog::requirementKind(['label' => $label]), $label);
        }
        $this->assertSame('other', VisaCatalog::requirementKind(['label' => 'Passport photo', 'kind' => 'other']));

        // An application made before kinds existed still offers the profile copy.
        $customer = $this->customer();
        $reference = $this->apply($customer);
        $this->tenant()->runAs($this->agency, function () use ($reference) {
            $application = VisaApplication::query()->where('reference', $reference)->firstOrFail();
            $snapshot = $application->service_snapshot;
            $snapshot['requirements'] = [['label' => 'Passport bio page', 'required' => true]];
            $application->forceFill(['service_snapshot' => $snapshot])->save();
        });
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/visa-applications/{$reference}"))
            ->assertJsonPath('data.checklist.0.kind', 'passport_data_page');
    }
}
