<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Support\Http\ApiException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Profile pictures. Every upload is decoded and redrawn as a 256 × 256 JPEG,
 * so nothing from the original file survives: no camera or GPS metadata, and
 * no content disguised as an image. Pictures sit on the private document disk
 * and are only served to signed-in users allowed to see them.
 */
class AvatarService
{
    public const SIZE = 256;

    public function store(User $user, UploadedFile $file): User
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw new ApiException('This image could not be read. Use a JPG, PNG or WebP photo.', 'invalid_image');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($square, 0, 0, (int) imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled($square, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        imagejpeg($square, null, 85);
        $jpeg = (string) ob_get_clean();

        $folder = $user->agency_id ? 'avatars/agency-'.$user->agency_id : 'avatars/platform';
        $path = $folder.'/'.Str::uuid()->toString().'.jpg';
        $this->disk()->put($path, $jpeg);

        $old = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();
        if ($old) {
            $this->disk()->delete($old);
        }

        return $user;
    }

    public function remove(User $user): User
    {
        if ($user->avatar_path) {
            $this->disk()->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
        }

        return $user;
    }

    public function response(User $user): StreamedResponse
    {
        if (! $user->avatar_path || ! $this->disk()->exists($user->avatar_path)) {
            throw ApiException::notFound('No profile picture.');
        }

        return $this->disk()->response($user->avatar_path, 'avatar.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Address of the picture, changing whenever it is replaced so browsers fetch the new one. */
    public static function url(User $user, string $path = '/api/v1/auth/avatar'): ?string
    {
        return $user->avatar_path ? $path.'?v='.substr(hash('sha256', $user->avatar_path), 0, 12) : null;
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('platform.uploads.document_disk', 'local'));
    }
}
