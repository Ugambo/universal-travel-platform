<?php

namespace App\Modules\Website\Support;

/**
 * Fills in the page tags of the built index.html the way nginx SSI does: the include
 * directive becomes the tags, or the fallback block when there are none.
 */
final class SpaDocument
{
    private const BLOCK = '/<!--# block name="page_meta_fallback" -->(.*?)<!--# endblock -->/s';

    private const INCLUDE = '/<!--# include virtual="[^"]*" stub="page_meta_fallback" -->/';

    public static function withHead(string $html, ?string $tags): string
    {
        $fallback = preg_match(self::BLOCK, $html, $m) ? $m[1] : '';
        $html = (string) preg_replace(self::BLOCK, '', $html, 1);

        return (string) preg_replace_callback(self::INCLUDE, fn () => $tags ?? $fallback, $html, 1);
    }
}
