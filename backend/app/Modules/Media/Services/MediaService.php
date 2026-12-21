<?php

namespace App\Modules\Media\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Media\Models\Media;
use App\Modules\Platform\Services\SubscriptionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Stores uploads under a per-agency prefix with random file names (never the
 * client-supplied name). MIME type and size are validated by Form Requests
 * before reaching this service; SVGs are sanitised of scripts.
 */
class MediaService
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function store(UploadedFile $file, ?Agency $agency, string $collection, ?User $user, string $visibility = 'public'): Media
    {
        if ($agency) {
            $this->subscriptions->assertStorageAvailable($agency, (int) $file->getSize());
        }
        $disk = (string) config('platform.media_disk', 'public');
        $prefix = $agency ? 'agencies/'.$agency->uuid : 'platform';
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $name = Str::uuid()->toString().'.'.$extension;

        if ($extension === 'svg') {
            $clean = $this->sanitizeSvg((string) file_get_contents($file->getRealPath()));
            $path = "$prefix/$collection/$name";
            \Storage::disk($disk)->put($path, $clean, $visibility);
        } else {
            $path = $file->storeAs("$prefix/$collection", $name, ['disk' => $disk, 'visibility' => $visibility]);
        }

        $media = new Media;
        $media->forceFill([
            'agency_id' => $agency?->getKey(),
            'uuid' => (string) Str::uuid(),
            'collection' => $collection,
            'disk' => $disk,
            'path' => $path,
            'visibility' => $visibility,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => (string) $file->getMimeType(),
            'size_bytes' => (int) $file->getSize(),
            'uploaded_by' => $user?->getKey(),
        ])->save();

        return $media;
    }

    private function sanitizeSvg(string $svg): string
    {
        $svg = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $svg) ?? '';
        $svg = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $svg) ?? '';
        $svg = preg_replace('#(href|xlink:href)\s*=\s*("|\')\s*javascript:[^"\']*\2#i', '', $svg) ?? '';
        $svg = preg_replace('#<foreignObject\b.*?</foreignObject>#is', '', $svg) ?? '';

        return $svg;
    }
}
