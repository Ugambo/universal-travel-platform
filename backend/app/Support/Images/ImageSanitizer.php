<?php

namespace App\Support\Images;

use App\Support\Http\ApiException;
use GdImage;

/**
 * Decodes an uploaded picture and redraws it as a fresh JPEG. Nothing from the original file
 * survives: no camera or GPS metadata, and no content disguised as an image. A phone's
 * "rotate me" tag is applied first, so portrait photos stay upright once the tag is gone.
 */
class ImageSanitizer
{
    /** Pixel count above which decoding is refused (about 40 megapixels), to protect memory. */
    public const MAX_PIXELS = 40_000_000;

    public static function decode(string $path): GdImage
    {
        $info = @getimagesize($path);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new ApiException('This image could not be read. Use a JPG, PNG or WebP photo.', 'invalid_image');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new ApiException('This image is too large. Use a photo under 40 megapixels.', 'image_too_large');
        }
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if ($image === false) {
            throw new ApiException('This image could not be read. Use a JPG, PNG or WebP photo.', 'invalid_image');
        }

        return self::upright($image, $path, (int) $info[2]);
    }

    /** Scales down (never up) so the longer side is at most $maxSide, on a white background. */
    public static function fit(GdImage $source, int $maxSide): GdImage
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, (int) imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $out;
    }

    public static function jpeg(GdImage $image, int $quality = 88): string
    {
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    private static function upright(GdImage $image, string $path, int $type): GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180, 5, 6 => 270, 7, 8 => 90, default => 0
        };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated !== false) {
                return $rotated;
            }
        }

        return $image;
    }
}
