<?php

namespace App\Modules\Website\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Agencies\Services\AgencySettingsService;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Catalogue\Models\Destination;
use App\Modules\Catalogue\Models\TourPackage;
use App\Modules\Hotels\Models\Hotel;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Visa\Models\VisaService;
use App\Modules\Website\Services\PageMetaService;
use Illuminate\Http\Response;

/**
 * Search and link-preview support for the SPA, per host:
 * - page-meta: the <head> tags of one page. nginx inserts it into index.html with an
 *   SSI include (docker/nginx/default.conf); that location is internal-only.
 * - robots.txt and sitemap.xml, served at the site root by nginx.
 */
class SeoController extends Controller
{
    /** Sitemap entries per record type; far above any agency's catalogue today. */
    private const SITEMAP_LIMIT = 5000;

    public function __construct(
        private readonly TenantContext $context,
        private readonly AgencyUrlService $urls,
        private readonly AgencySettingsService $settings,
        private readonly AgencyServiceManager $services,
    ) {}

    public function pageMeta(PageMetaService $meta, ?string $path = null): Response
    {
        return response($meta->forPath($this->context->agency(), (string) $path)->toHtml(), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function robots(): Response
    {
        $agency = $this->context->agency();
        $base = rtrim($this->urls->frontendBase($agency), '/');

        if ($agency !== null && ! $this->indexable($agency)) {
            $body = "User-agent: *\nDisallow: /\n";
        } elseif ($agency !== null) {
            $body = "User-agent: *\nDisallow: /admin\nDisallow: /account\nDisallow: /api/\n\nSitemap: {$base}/sitemap.xml\n";
        } else {
            $body = "User-agent: *\nDisallow: /platform\nDisallow: /setup\nDisallow: /api/\n";
        }

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function sitemap(): Response
    {
        $agency = $this->context->agency();
        $urls = $agency !== null && $this->indexable($agency) ? $this->agencyUrls($agency) : [];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as [$loc, $lastmod]) {
            $xml .= '  <url><loc>'.e($loc).'</loc>'.($lastmod ? '<lastmod>'.$lastmod.'</lastmod>' : '')."</url>\n";
        }
        $xml .= "</urlset>\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    private function indexable(Agency $agency): bool
    {
        return $agency->isPubliclyVisible() && (bool) ($this->settings->all($agency, publicOnly: true)['seo']['allow_indexing'] ?? true);
    }

    /** @return list<array{0: string, 1: ?string}> */
    private function agencyUrls(Agency $agency): array
    {
        $base = rtrim($this->urls->frontendBase($agency), '/');
        $enabled = array_column($this->services->list($agency, enabledOnly: true), 'key');
        $has = fn (string $key) => in_array($key, $enabled, true);
        $settings = $this->settings->all($agency, publicOnly: true);

        $pages = ['/', '/services', '/packages', '/destinations', '/contact'];
        if (! empty($settings['website']['about_summary'])) {
            $pages[] = '/about';
        }
        foreach (['flights' => '/flights', 'hotels' => '/hotels', 'visa_assistance' => '/visa', 'travel_insurance' => '/insurance'] as $key => $page) {
            if ($has($key)) {
                $pages[] = $page;
            }
        }
        $urls = array_map(fn ($p) => [$base.$p, null], $pages);
        foreach ($enabled as $key) {
            $urls[] = [$base.'/services/'.rawurlencode($key), null];
        }

        $records = $this->context->runAs($agency, fn () => [
            'packages' => TourPackage::query()->where('status', TourPackage::STATUS_PUBLISHED)->whereIn('service_key', $enabled)
                ->orderBy('id')->limit(self::SITEMAP_LIMIT)->get(['slug', 'updated_at']),
            'destinations' => Destination::query()->published()->orderBy('id')->limit(self::SITEMAP_LIMIT)->get(['slug', 'updated_at']),
            'hotels' => $has('hotels') ? Hotel::query()->published()->orderBy('id')->limit(self::SITEMAP_LIMIT)->get(['slug', 'updated_at']) : collect(),
            'visa' => $has('visa_assistance') ? VisaService::query()->published()->orderBy('id')->limit(self::SITEMAP_LIMIT)->get(['slug', 'updated_at']) : collect(),
        ]);
        foreach ($records as $section => $rows) {
            foreach ($rows as $row) {
                $urls[] = [$base.'/'.$section.'/'.rawurlencode($row->slug), $row->updated_at?->toDateString()];
            }
        }

        return $urls;
    }
}
