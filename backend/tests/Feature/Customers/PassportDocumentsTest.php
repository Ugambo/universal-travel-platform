<?php

namespace Tests\Feature\Customers;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerDocument;
use App\Modules\Identity\Services\EmailVerificationService;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Services\SubscriptionUsage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** A customer's passport photo and passport data page. */
class PassportDocumentsTest extends TestCase
{
    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->agency = $this->createAgency('alpha-tours');
    }

    private function fresh(): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this;
    }

    /** @return array{0: User, 1: Customer} */
    private function portalCustomer(?Agency $agency = null, string $email = 'amina@example.com'): array
    {
        $agency ??= $this->agency;
        $this->postJson($this->onAgency($agency, 'auth/register'), [
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => $email,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $user = User::query()->where('agency_id', $agency->id)->where('email', $email)->firstOrFail();
        $this->postJson($this->onAgency($agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($user)])->assertOk();
        $customer = $this->tenant()->runAs($agency, fn () => Customer::query()->where('user_id', $user->id)->firstOrFail());
        $this->fresh();

        return [$user->refresh(), $customer];
    }

    /**
     * A landscape JPEG as a phone writes it: a GPS note and an EXIF Orientation of 6, which
     * means "turn me 90° clockwise to view". Viewed upright, the picture is portrait.
     */
    private function phonePhoto(int $w = 900, int $h = 600, string $name = 'IMG_2041.jpg'): UploadedFile
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 90, 160));
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $ifd = "II*\0".pack('V', 8).pack('v', 2)
            .pack('vvVv', 0x0112, 3, 1, 6)."\0\0"            // Orientation = 6
            .pack('vvVV', 0x010E, 2, 20, 38)                 // ImageDescription, stored below
            .pack('V', 0)."GPSLatitude 12.9908N\0";
        $exif = "Exif\0\0".$ifd;
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $path = tempnam(sys_get_temp_dir(), 'passport').'.jpg';
        file_put_contents($path, $jpeg);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    private function pdf(string $body = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF"): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'scan').'.pdf';
        file_put_contents($path, $body);

        return new UploadedFile($path, 'passport-scan.pdf', 'application/pdf', null, true);
    }

    private function upload(Agency $agency, string $type, UploadedFile $file): TestResponse
    {
        return $this->post($this->onAgency($agency, "customer/documents/{$type}"), ['file' => $file], ['Accept' => 'application/json']);
    }

    public function test_a_customer_uploads_views_replaces_and_removes_their_passport_photo(): void
    {
        [$user] = $this->portalCustomer();
        $this->actingAs($user)->getJson($this->onAgency($this->agency, 'customer/profile'))->assertOk()
            ->assertJsonPath('data.documents', ['passport_photo' => null, 'passport_data_page' => null]);

        $this->actingAs($user);
        $doc = $this->upload($this->agency, 'passport_photo', $this->phonePhoto())->assertOk()
            ->assertJsonPath('data.documents.passport_photo.mime_type', 'image/jpeg')
            ->assertJsonPath('data.documents.passport_photo.uploaded_by', 'customer')
            ->assertJsonPath('data.documents.passport_data_page', null)
            ->json('data.documents.passport_photo');
        $this->assertArrayNotHasKey('path', $doc);

        $stored = $this->tenant()->runAs($this->agency, fn () => CustomerDocument::query()->sole());
        $this->assertStringStartsWith("agencies/{$this->agency->id}/customers/", $stored->path);
        $bytes = Storage::disk('local')->get($stored->path);
        $this->assertStringNotContainsString('GPSLatitude', $bytes);
        $this->assertStringNotContainsString('Exif', $bytes);
        [$w, $h, $kind] = getimagesizefromstring($bytes);
        $this->assertSame(IMAGETYPE_JPEG, $kind);
        $this->assertLessThan($h, $w, 'The phone\'s rotation is applied, so the portrait photo stays upright.');
        $this->assertLessThanOrEqual(1200, max($w, $h));

        $file = $this->get($this->onAgency($this->agency, 'customer/documents/passport_photo'))->assertOk();
        $this->assertSame('image/jpeg', $file->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $file->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $file->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('inline', (string) $file->headers->get('Content-Disposition'));
        $this->assertStringContainsString('attachment', (string) $this->get($this->onAgency($this->agency, 'customer/documents/passport_photo?download=1'))->headers->get('Content-Disposition'));

        $this->upload($this->agency, 'passport_photo', UploadedFile::fake()->image('new.png', 600, 800))->assertOk();
        $this->assertFalse(Storage::disk('local')->exists($stored->path), 'The replaced photo is deleted.');
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->deleteJson($this->onAgency($this->agency, 'customer/documents/passport_photo'))->assertOk()
            ->assertJsonPath('data.documents.passport_photo', null);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->getJson($this->onAgency($this->agency, 'customer/documents/passport_photo'))->assertNotFound();

        $actions = AuditLog::query()->where('agency_id', $this->agency->id)->where('action', 'like', 'customer.document_%')->orderBy('id')->pluck('action')->all();
        $this->assertSame(['customer.document_uploaded', 'customer.document_replaced', 'customer.document_removed'], $actions);
    }

    public function test_the_data_page_may_be_a_pdf_but_only_a_real_one(): void
    {
        [$user] = $this->portalCustomer();
        $this->actingAs($user);

        $this->upload($this->agency, 'passport_data_page', $this->pdf())->assertOk()
            ->assertJsonPath('data.documents.passport_data_page.mime_type', 'application/pdf');
        $response = $this->get($this->onAgency($this->agency, 'customer/documents/passport_data_page'))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));

        // HTML named .pdf: refused (the content is checked, not the file name).
        $this->upload($this->agency, 'passport_data_page', $this->pdf('<html><script>alert(1)</script></html>'))->assertUnprocessable();
        // A passport photo is a picture, never a PDF.
        $this->upload($this->agency, 'passport_photo', $this->pdf())->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->upload($this->agency, 'passport_photo', UploadedFile::fake()->create('notes.txt', 3, 'text/plain'))->assertUnprocessable();
        $this->upload($this->agency, 'passport_photo', UploadedFile::fake()->image('tiny.png', 120, 160))
            ->assertUnprocessable()->assertJsonPath('code', 'image_too_small');
        $this->upload($this->agency, 'passport_data_page', UploadedFile::fake()->image('blurry.jpg', 500, 350))
            ->assertUnprocessable()->assertJsonPath('code', 'image_too_small');
        $this->upload($this->agency, 'national_id', UploadedFile::fake()->image('id.jpg', 900, 600))->assertNotFound();

        $this->assertCount(1, Storage::disk('local')->allFiles(), 'Refused uploads leave nothing behind.');
    }

    public function test_staff_need_the_sensitive_permission_to_open_documents_and_manage_to_change_them(): void
    {
        [$user, $customer] = $this->portalCustomer();
        $this->actingAs($user);
        $this->upload($this->agency, 'passport_photo', UploadedFile::fake()->image('me.jpg', 600, 800))->assertOk();

        $owner = $this->ownerOf($this->agency);
        $this->fresh()->asStaffOf($owner, $this->agency)->getJson("/api/v1/agency/customers/{$customer->id}")->assertOk()
            ->assertJsonPath('data.documents.passport_photo.uploaded_by', 'customer')
            ->assertJsonPath('data.documents.passport_data_page', null);
        $this->fresh()->asStaffOf($owner, $this->agency)->get("/api/v1/agency/customers/{$customer->id}/documents/passport_photo")->assertOk();

        // A walk-in customer: staff scan the passport for them.
        $this->fresh()->asStaffOf($owner, $this->agency)
            ->post("/api/v1/agency/customers/{$customer->id}/documents/passport_data_page", ['file' => $this->pdf()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.documents.passport_data_page.uploaded_by', 'staff');
        $this->fresh()->actingAs($user)->get($this->onAgency($this->agency, 'customer/documents/passport_data_page'))->assertOk();

        // Support officers see that documents exist, but cannot open or change them.
        $support = $this->staffWithRole($this->agency, 'support_officer');
        $this->fresh()->asStaffOf($support, $this->agency)->getJson('/api/v1/agency/customers')->assertOk()
            ->assertJsonPath('data.0.documents.passport_photo.mime_type', 'image/jpeg');
        $this->fresh()->asStaffOf($support, $this->agency)->get("/api/v1/agency/customers/{$customer->id}/documents/passport_photo", ['Accept' => 'application/json'])->assertForbidden();
        $this->fresh()->asStaffOf($support, $this->agency)->deleteJson("/api/v1/agency/customers/{$customer->id}/documents/passport_photo")->assertForbidden();
        $this->fresh()->asStaffOf($this->staffWithRole($this->agency, 'content_manager'), $this->agency)
            ->get("/api/v1/agency/customers/{$customer->id}/documents/passport_photo", ['Accept' => 'application/json'])->assertForbidden();

        // Another agency's staff cannot reach this customer at all.
        $other = $this->createAgency('beta-travel');
        $this->fresh()->asStaffOf($this->ownerOf($other), $other)
            ->get("/api/v1/agency/customers/{$customer->id}/documents/passport_photo", ['Accept' => 'application/json'])->assertNotFound();

        $this->fresh()->asStaffOf($owner, $this->agency)->deleteJson("/api/v1/agency/customers/{$customer->id}/documents/passport_photo")->assertOk()
            ->assertJsonPath('data.documents.passport_photo', null);
    }

    public function test_customers_reach_only_their_own_documents(): void
    {
        [$amina] = $this->portalCustomer();
        [$musa] = $this->portalCustomer(null, 'musa@example.com');
        $this->actingAs($amina);
        $this->upload($this->agency, 'passport_photo', UploadedFile::fake()->image('a.jpg', 600, 800))->assertOk();

        $this->fresh()->actingAs($musa)->getJson($this->onAgency($this->agency, 'customer/documents/passport_photo'))->assertNotFound();
        $this->fresh()->actingAs($this->ownerOf($this->agency))->getJson($this->onAgency($this->agency, 'customer/documents/passport_photo'))->assertForbidden();
    }

    public function test_documents_need_a_signed_in_customer(): void
    {
        $this->getJson($this->onAgency($this->agency, 'customer/documents/passport_photo'))->assertUnauthorized();
        $this->post($this->onAgency($this->agency, 'customer/documents/passport_photo'), ['file' => UploadedFile::fake()->image('a.jpg', 600, 800)], ['Accept' => 'application/json'])->assertUnauthorized();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_documents_count_towards_storage_and_go_with_the_customer(): void
    {
        [$user, $customer] = $this->portalCustomer();
        $this->actingAs($user);
        $this->upload($this->agency, 'passport_data_page', $this->phonePhoto(1600, 1100, 'scan.jpg'))->assertOk();
        $size = $this->tenant()->runAs($this->agency, fn () => CustomerDocument::query()->sole()->size);
        $this->assertSame($size, app(SubscriptionUsage::class)->storageBytes($this->agency));

        // A full plan: the customer is told to contact the agency, not the plan's details.
        $planId = DB::table('agency_subscriptions')->where('agency_id', $this->agency->id)->value('subscription_plan_id');
        SubscriptionPlan::query()->whereKey($planId)->update(['storage_mb' => 0]);
        $this->upload($this->agency, 'passport_photo', UploadedFile::fake()->image('me.jpg', 600, 800))->assertForbidden()
            ->assertJsonPath('message', 'The agency cannot accept more files at the moment. Please contact them.');
        SubscriptionPlan::query()->whereKey($planId)->update(['storage_mb' => null]);

        $this->fresh()->asStaffOf($this->ownerOf($this->agency), $this->agency)->deleteJson("/api/v1/agency/customers/{$customer->id}")->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles(), 'Identity documents are deleted with the customer record.');
        $this->assertSame(0, $this->tenant()->runAs($this->agency, fn () => CustomerDocument::query()->count()));
    }
}
