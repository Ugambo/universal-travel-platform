<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Services\EmailVerificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Profile pictures, date of birth and NIN for staff, administrators and customers. */
class ProfileTest extends TestCase
{
    private const NIN = '12345678901';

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

    /** A JPEG carrying an EXIF block with a GPS position, as phone cameras write. */
    private function photoWithLocation(): UploadedFile
    {
        $image = imagecreatetruecolor(640, 480);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $exif = "Exif\0\0GPSLatitude 12.9908 GPSLongitude 7.6018";
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $path = tempnam(sys_get_temp_dir(), 'avatar').'.jpg';
        file_put_contents($path, $jpeg);

        return new UploadedFile($path, 'IMG_2041.jpg', 'image/jpeg', null, true);
    }

    public function test_staff_keep_date_of_birth_and_nin_on_their_own_profile(): void
    {
        $owner = $this->ownerOf($this->agency);

        $this->actingAs($owner)->putJson('/api/v1/auth/profile', ['name' => 'Hauwa Sani', 'phone' => '+234 803 000 0000', 'date_of_birth' => '1990-05-04', 'nin' => self::NIN])
            ->assertOk()->assertJsonPath('data.user.name', 'Hauwa Sani')
            ->assertJsonPath('data.user.date_of_birth', '1990-05-04')->assertJsonPath('data.user.nin', self::NIN);

        $this->assertNotSame(self::NIN, DB::table('users')->where('id', $owner->id)->value('nin'), 'NIN is encrypted at rest');
        $log = AuditLog::query()->where('action', 'profile.nin_changed')->firstOrFail();
        $this->assertStringNotContainsString(self::NIN, json_encode([$log->old_values, $log->new_values]));

        $this->actingAs($owner)->putJson('/api/v1/auth/profile', ['name' => 'Hauwa Sani', 'nin' => '1234', 'date_of_birth' => now()->addDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors(['nin', 'date_of_birth'])->assertJsonPath('errors.nin.0', 'A NIN is 11 digits.');

        // Leaving NIN out keeps it; sending null removes it.
        $this->actingAs($owner)->putJson('/api/v1/auth/profile', ['name' => 'Hauwa Sani'])->assertOk()->assertJsonPath('data.user.nin', self::NIN);
        $this->actingAs($owner)->putJson('/api/v1/auth/profile', ['name' => 'Hauwa Sani', 'nin' => null])->assertOk()->assertJsonPath('data.user.nin', null);
        $this->assertSame(1, AuditLog::query()->where('action', 'profile.nin_removed')->count());
    }

    public function test_platform_administrators_have_the_same_profile(): void
    {
        $admin = $this->platformAdmin();
        $this->actingAs($admin)->putJson('/api/v1/auth/profile', ['name' => 'Usman Admin', 'date_of_birth' => '1985-01-31', 'nin' => self::NIN])
            ->assertOk()->assertJsonPath('data.user.date_of_birth', '1985-01-31');
        $this->actingAs($admin)->postJson('/api/v1/auth/avatar', ['photo' => UploadedFile::fake()->image('me.png', 300, 300)])
            ->assertOk()->assertJsonPath('data.user.avatar_url', fn ($url) => str_starts_with((string) $url, '/api/v1/auth/avatar?v='));
    }

    public function test_customers_keep_nin_on_their_customer_record_and_staff_see_it_masked_unless_allowed(): void
    {
        [$user, $customer] = $this->portalCustomer();

        $this->actingAs($user)->putJson($this->onAgency($this->agency, 'auth/profile'), ['name' => 'Amina Bello', 'nin' => self::NIN])
            ->assertUnprocessable()->assertJsonValidationErrors('nin');
        $this->fresh()->actingAs($user)->putJson($this->onAgency($this->agency, 'customer/profile'), ['nin' => self::NIN, 'date_of_birth' => '1994-02-11'])
            ->assertOk()->assertJsonPath('data.nin', self::NIN)->assertJsonPath('data.date_of_birth', '1994-02-11');
        $this->assertNotSame(self::NIN, DB::table('customers')->where('id', $customer->id)->value('nin'));

        $this->fresh()->asStaffOf($this->ownerOf($this->agency), $this->agency)->getJson("/api/v1/agency/customers/{$customer->id}")
            ->assertOk()->assertJsonPath('data.nin', self::NIN);
        $support = $this->staffWithRole($this->agency, 'support_officer');
        $this->fresh()->asStaffOf($support, $this->agency)->getJson("/api/v1/agency/customers/{$customer->id}")
            ->assertOk()->assertJsonPath('data.nin', '••••901');
        $this->fresh()->asStaffOf($support, $this->agency)->getJson('/api/v1/agency/customers')
            ->assertOk()->assertJsonPath('data.0.nin', '••••901');
    }

    public function test_a_photo_is_redrawn_without_its_metadata_and_replaced_cleanly(): void
    {
        $owner = $this->ownerOf($this->agency);

        $url = $this->actingAs($owner)->post('/api/v1/auth/avatar', ['photo' => $this->photoWithLocation()], ['Accept' => 'application/json'])
            ->assertOk()->json('data.user.avatar_url');
        $this->assertNotNull($url);
        $first = $owner->refresh()->avatar_path;
        $stored = Storage::disk('local')->get($first);
        $this->assertStringNotContainsString('GPSLatitude', $stored);
        $this->assertStringNotContainsString('Exif', $stored);
        [$w, $h, $type] = getimagesizefromstring($stored);
        $this->assertSame([256, 256, IMAGETYPE_JPEG], [$w, $h, $type]);

        $response = $this->actingAs($owner)->get('/api/v1/auth/avatar')->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        $this->actingAs($owner)->postJson('/api/v1/auth/avatar', ['photo' => UploadedFile::fake()->image('new.png', 500, 800)])->assertOk();
        Storage::disk('local')->assertMissing($first);

        $this->actingAs($owner)->deleteJson('/api/v1/auth/avatar')->assertOk()->assertJsonPath('data.user.avatar_url', null);
        Storage::disk('local')->assertMissing($owner->refresh()->avatar_path ?? $first);
        $this->assertSame([], Storage::disk('local')->allFiles('avatars'));
        $this->actingAs($owner)->getJson('/api/v1/auth/avatar')->assertNotFound();
    }

    public function test_only_real_images_of_a_sensible_size_are_accepted(): void
    {
        $owner = $this->ownerOf($this->agency);
        $fake = UploadedFile::fake()->createWithContent('me.jpg', '<?php echo "not an image";');

        $this->actingAs($owner)->postJson('/api/v1/auth/avatar', ['photo' => $fake])->assertUnprocessable();
        $this->actingAs($owner)->postJson('/api/v1/auth/avatar', ['photo' => UploadedFile::fake()->image('tiny.png', 20, 20)])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->actingAs($owner)->postJson('/api/v1/auth/avatar', ['photo' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->assertSame([], Storage::disk('local')->allFiles('avatars'));
    }

    public function test_staff_see_their_own_customers_photos_and_no_one_elses(): void
    {
        [$user, $customer] = $this->portalCustomer();
        $this->actingAs($user)->postJson($this->onAgency($this->agency, 'auth/avatar'), ['photo' => UploadedFile::fake()->image('me.png', 300, 300)])->assertOk();

        $other = $this->createAgency('beta-travel');
        [$otherUser] = $this->portalCustomer($other, 'musa@example.com');

        $url = $this->fresh()->asStaffOf($this->ownerOf($this->agency), $this->agency)->getJson("/api/v1/agency/customers/{$customer->id}")
            ->assertOk()->json('data.avatar_url');
        $this->assertStringStartsWith("/api/v1/agency/customers/{$customer->id}/avatar?v=", $url);
        $this->fresh()->asStaffOf($this->ownerOf($this->agency), $this->agency)->get("/api/v1/agency/customers/{$customer->id}/avatar")->assertOk();

        // Another agency's staff, a staff member without customers.view, and another customer are all refused.
        $this->fresh()->asStaffOf($this->ownerOf($other), $other)->getJson("/api/v1/agency/customers/{$customer->id}/avatar")->assertNotFound();
        $this->fresh()->asStaffOf($this->staffWithRole($this->agency, 'content_manager'), $this->agency)->getJson("/api/v1/agency/customers/{$customer->id}/avatar")->assertForbidden();
        $this->fresh()->actingAs($otherUser)->getJson($this->onAgency($other, 'auth/avatar'))->assertNotFound();
    }

    public function test_pictures_need_a_signed_in_user(): void
    {
        $this->getJson('/api/v1/auth/avatar')->assertUnauthorized();
        $this->postJson('/api/v1/auth/avatar', ['photo' => UploadedFile::fake()->image('me.png', 300, 300)])->assertUnauthorized();
    }
}
