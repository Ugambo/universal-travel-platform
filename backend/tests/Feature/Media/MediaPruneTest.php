<?php

namespace Tests\Feature\Media;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Media\Models\Media;
use App\Modules\Platform\Services\SubscriptionUsage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MediaPruneTest extends TestCase
{
    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->agency = $this->createAgency('alpha-travel');
    }

    private function upload(string $endpoint, array $extra = []): string
    {
        return $this->asStaffOf($this->ownerOf($this->agency), $this->agency)
            ->post("/api/v1/agency/$endpoint", $extra + ['file' => UploadedFile::fake()->image('photo.jpg', 300, 200)], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.url');
    }

    private function media(string $url): Media
    {
        return Media::query()->where('path', 'like', '%'.basename($url))->firstOrFail();
    }

    private function age(): void
    {
        Media::query()->update(['created_at' => now()->subDays(2)]);
    }

    public function test_only_images_that_nothing_uses_are_deleted(): void
    {
        $oldLogo = $this->upload('branding', ['slot' => 'logo']);
        $newLogo = $this->upload('branding', ['slot' => 'logo']);          // replaces the first in the settings
        $cover = $this->upload('media');
        $galleryImage = $this->upload('media');
        $removed = $this->upload('media');                                   // uploaded, never saved anywhere
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->postJson('/api/v1/agency/destinations', [
            'name' => 'Dubai', 'country_code' => 'AE', 'status' => 'published',
            'featured_image_url' => $cover, 'gallery' => [$galleryImage],
        ])->assertCreated();
        // Old audit entries mention the old logo: that must not keep it.
        DB::table('audit_logs')->insert(['action' => 'test', 'context' => json_encode(['url' => $oldLogo]), 'created_at' => now()]);
        $this->age();
        $before = app(SubscriptionUsage::class)->storageBytes($this->agency);
        $oldLogoMedia = $this->media($oldLogo);

        $this->artisan('media:prune --dry-run')->expectsOutputToContain('Would delete '.$oldLogoMedia->path)->assertSuccessful();
        $this->assertSame(5, Media::query()->count(), 'a dry run deletes nothing');

        $this->artisan('media:prune')->expectsOutputToContain('5 image(s) checked, 3 in use, 2 deleted')->assertSuccessful();

        foreach ([$newLogo, $cover, $galleryImage] as $kept) {
            Storage::disk('public')->assertExists($this->media($kept)->path);
        }
        Storage::disk('public')->assertMissing($oldLogoMedia->path);
        $this->assertFalse(Media::query()->where('path', 'like', '%'.basename($oldLogo))->exists());
        $this->assertFalse(Media::query()->where('path', 'like', '%'.basename($removed))->exists());
        $this->assertLessThan($before, app(SubscriptionUsage::class)->storageBytes($this->agency));
    }

    public function test_recent_uploads_and_other_collections_are_kept(): void
    {
        $fresh = $this->upload('media');                                      // a form may not be saved yet
        $doc = Media::query()->create([
            'uuid' => (string) Str::uuid(), 'agency_id' => $this->agency->id, 'collection' => 'documents', 'disk' => 'public',
            'path' => 'agencies/x/documents/'.Str::uuid().'.pdf', 'visibility' => 'private',
            'original_name' => 'a.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10,
        ]);
        $doc->forceFill(['created_at' => now()->subYear()])->save();

        $this->artisan('media:prune')->expectsOutputToContain('0 image(s) checked')->assertSuccessful();

        Storage::disk('public')->assertExists($this->media($fresh)->path);
        $this->assertTrue($doc->fresh() !== null);
    }

    public function test_an_image_used_by_another_agency_or_the_platform_is_kept(): void
    {
        $image = $this->upload('media');
        $other = $this->createAgency('beta-travel');
        DB::table('agency_settings')->updateOrInsert(['agency_id' => $other->id, 'group' => 'website', 'key' => 'hero_image_url'], ['value' => json_encode($image), 'created_at' => now(), 'updated_at' => now()]);
        $this->age();

        $this->artisan('media:prune')->expectsOutputToContain('1 image(s) checked, 1 in use, 0 deleted')->assertSuccessful();
        Storage::disk('public')->assertExists($this->media($image)->path);
    }
}
