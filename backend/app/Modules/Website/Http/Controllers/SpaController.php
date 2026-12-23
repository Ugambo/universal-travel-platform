<?php

namespace App\Modules\Website\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Website\Services\PageMetaService;
use App\Modules\Website\Support\SpaDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * Serves the website (the built React app's index.html) with the page's title and
 * link-preview tags filled in. Used on Apache / shared hosting, where the build's assets
 * are copied into public/ and its index.html to resources/spa/ (docs/cpanel-deployment.md).
 * Behind the Docker nginx it is never reached, and it answers 404 when there is no build.
 */
class SpaController extends Controller
{
    /** Same policy as docker/nginx/security-headers.conf; keep the two in step. */
    public const CSP = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob: https:; connect-src 'self'; frame-src https://www.google.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'";

    public function __invoke(Request $request, TenantContext $context, PageMetaService $meta): Response
    {
        $file = (string) config('platform.spa_index');
        abort_unless(is_file($file), 404);

        try {
            $tags = $meta->forPath($context->agency(), $request->path() === '/' ? '' : $request->path())->toHtml();
        } catch (Throwable $e) {
            // A broken lookup must not take the website down: fall back to the plain title.
            report($e);
            $tags = null;
        }

        return response(SpaDocument::withHead((string) file_get_contents($file), $tags), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            'Content-Security-Policy' => self::CSP,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        ]);
    }
}
