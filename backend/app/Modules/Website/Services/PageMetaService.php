<?php

namespace App\Modules\Website\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Agencies\Services\AgencySettingsService;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Catalogue\Models\Destination;
use App\Modules\Catalogue\Models\TourPackage;
use App\Modules\Hotels\Models\Hotel;
use App\Modules\Platform\Support\PlatformSettings;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Visa\Models\VisaService;
use Illuminate\Support\Str;

/**
 * Server-side page titles, descriptions and preview images for the SPA, so link
 * previews (WhatsApp, Facebook, X) and crawlers that do not run JavaScript see the
 * real page instead of "Loading…". Mirrors what the React pages set, and shows only
 * what the public API would show: published records of enabled services.
 */
class PageMetaService
{
    /** First path segments that are never indexed (accounts, sign-in, consoles). */
    private const PRIVATE_SECTIONS = ['admin', 'account', 'platform', 'login', 'register', 'forgot-password', 'reset-password', 'set-password', 'verify-email', 'setup'];

    /** Listing pages: path => [title, service key that must be enabled, or null]. */
    private const LISTINGS = [
        'services' => ['Our services', null],
        'packages' => ['Tour packages', null],
        'destinations' => ['Destinations', null],
        'flights' => ['Flights', 'flights'],
        'hotels' => ['Hotels', 'hotels'],
        'visa' => ['Visa assistance', 'visa_assistance'],
        'insurance' => ['Travel insurance', 'travel_insurance'],
        'book' => ['Request a booking', null],
        'contact' => ['Contact us', null],
        'about' => ['About us', null],
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AgencySettingsService $settings,
        private readonly AgencyServiceManager $services,
        private readonly AgencyUrlService $urls,
    ) {}

    public function forPath(?Agency $agency, string $path): PageMeta
    {
        $path = trim($path, '/');

        return $agency === null ? $this->platform($path) : $this->agency($agency, $path);
    }

    private function platform(string $path): PageMeta
    {
        $name = PlatformSettings::name();
        $base = rtrim($this->urls->frontendBase(), '/');
        // Only the home and sign-up pages are public on the central site.
        $public = in_array($path, ['', 'signup'], true);
        $title = $path === 'signup' ? "Create your agency website · {$name}" : $name;

        return new PageMeta($title, null, $base.($path === '' ? '/' : '/'.$path), $name, noindex: ! $public);
    }

    private function agency(Agency $agency, string $path): PageMeta
    {
        $name = $agency->name;
        $base = rtrim($this->urls->frontendBase($agency), '/');
        $url = $base.($path === '' ? '/' : '/'.$path);

        if (! $agency->isPubliclyVisible()) {
            return new PageMeta($name, null, $url, $name, noindex: true);
        }

        $s = $this->settings->all($agency, publicOnly: true);
        $siteTitle = self::text($s['seo']['meta_title'] ?? null) ?? self::text($s['website']['title'] ?? null) ?? $name;
        $siteDescription = self::text($s['seo']['meta_description'] ?? null) ?? self::text($s['website']['description'] ?? null) ?? self::text($s['website']['tagline'] ?? null);
        $siteImage = self::absolute($base, $s['seo']['og_image_url'] ?? null) ?? self::absolute($base, $s['website']['hero_image_url'] ?? null) ?? self::absolute($base, $s['branding']['logo_url'] ?? null);
        $indexable = (bool) ($s['seo']['allow_indexing'] ?? true);

        $page = fn (string $title, ?string $description = null, ?string $image = null, bool $noindex = false) => new PageMeta(
            $title, $description ?? $siteDescription, $url, $name, $image ?? $siteImage, $noindex || ! $indexable,
        );

        if ($path === '') {
            return $page($siteTitle);
        }

        $segments = explode('/', $path);
        if (in_array($segments[0], self::PRIVATE_SECTIONS, true)) {
            return $page($name, noindex: true);
        }

        $enabled = array_column($this->services->list($agency, enabledOnly: true), 'name', 'key');

        if (count($segments) === 1 && isset(self::LISTINGS[$path])) {
            [$label, $service] = self::LISTINGS[$path];
            if ($service !== null && ! isset($enabled[$service])) {
                return $page($name, noindex: true);
            }
            $description = $path === 'about' ? self::text($s['website']['about_summary'] ?? null) : null;

            return $page("{$label} · {$name}", $description);
        }

        if (count($segments) !== 2) {
            return $page($name, noindex: true);
        }

        [$section, $slug] = $segments;
        $found = $this->context->runAs($agency, fn () => match ($section) {
            'packages' => $this->package($slug, array_keys($enabled), $base),
            'destinations' => $this->destination($slug, $base),
            'hotels' => isset($enabled['hotels']) ? $this->hotel($slug, $base) : null,
            'visa' => isset($enabled['visa_assistance']) ? $this->visa($slug) : null,
            'services' => isset($enabled[$slug]) ? [$enabled[$slug], null, null] : null,
            default => null,
        });

        if ($found === null) {
            return $page($name, noindex: true);
        }
        [$title, $description, $image] = $found;

        return $page("{$title} · {$name}", $description, $image);
    }

    /** @param list<string> $enabledServices */
    private function package(string $slug, array $enabledServices, string $base): ?array
    {
        $p = TourPackage::query()->where('status', TourPackage::STATUS_PUBLISHED)->whereIn('service_key', $enabledServices)->where('slug', $slug)->first();

        return $p ? [self::text($p->seo_title) ?? $p->title, self::text($p->seo_description) ?? self::text($p->short_description), self::absolute($base, $p->featured_image_url)] : null;
    }

    private function destination(string $slug, string $base): ?array
    {
        $d = Destination::query()->published()->where('slug', $slug)->first();

        return $d ? [self::text($d->seo_title) ?? $d->name, self::text($d->seo_description) ?? self::text($d->summary), self::absolute($base, $d->featured_image_url)] : null;
    }

    private function hotel(string $slug, string $base): ?array
    {
        $h = Hotel::query()->published()->where('slug', $slug)->first();

        return $h ? [self::text($h->seo_title) ?? $h->name, self::text($h->seo_description) ?? self::text($h->short_description), self::absolute($base, $h->featured_image_url)] : null;
    }

    private function visa(string $slug): ?array
    {
        $v = VisaService::query()->published()->where('slug', $slug)->first();

        return $v ? [$v->name, self::text($v->short_description), null] : null;
    }

    /** Single-line text for a meta tag, at most 200 characters; null when empty. */
    public static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));

        return $value === '' ? null : Str::limit($value, 200);
    }

    /** Preview images must be absolute URLs; uploads are stored as "/storage/…". */
    public static function absolute(string $base, mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $base.$url;
        }

        return preg_match('#^https?://#i', $url) ? $url : null;
    }
}
