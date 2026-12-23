<?php

namespace Tests\Feature\Website;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Website\Support\SpaDocument;
use Tests\TestCase;

/** Server-side page tags for link previews and crawlers, robots.txt and sitemap.xml. */
class SeoTest extends TestCase
{
    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = $this->createAgency('alpha-tours');
    }

    private function meta(string $path, ?Agency $agency = null): string
    {
        return $this->get($this->onAgency($agency ?? $this->agency, 'public/page-meta/'.ltrim($path, '/')))
            ->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')->getContent();
    }

    private function onRoot(string $path, ?Agency $agency = null): string
    {
        return 'http://'.$this->hostOf($agency ?? $this->agency).'/'.$path;
    }

    private function staff()
    {
        return $this->asStaffOf($this->ownerOf($this->agency), $this->agency);
    }

    private function disableHotels(): void
    {
        $this->staff()->putJson('/api/v1/agency/services/hotels', ['enabled' => false])->assertOk();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    private function publishPackage(array $data = []): array
    {
        $package = $this->staff()->postJson('/api/v1/agency/packages', array_merge([
            'title' => 'Umrah Premium', 'price' => '2500', 'duration_days' => 10, 'duration_nights' => 9, 'status' => 'published',
            'short_description' => 'Ten nights in Makkah & Madinah.', 'featured_image_url' => '/storage/agencies/x/catalogue/umrah.jpg',
            'itinerary' => [['day_number' => 1, 'title' => 'Arrival']], 'prices' => [['price_type' => 'adult', 'label' => 'Adult', 'amount' => '2500']],
        ], $data))->assertCreated()->json('data');
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $package;
    }

    public function test_home_and_package_pages_carry_real_titles_descriptions_and_absolute_images(): void
    {
        $this->staff()->putJson('/api/v1/agency/settings', [
            'seo' => ['meta_title' => 'Alpha Tours | Umrah & Holidays', 'meta_description' => 'Trips from Kano and Abuja.', 'og_image_url' => 'https://cdn.example.com/og.jpg'],
        ])->assertOk();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $package = $this->publishPackage();
        $base = rtrim(app(AgencyUrlService::class)->frontendBase($this->agency), '/');

        $home = $this->meta('');
        $this->assertStringContainsString('<title>Alpha Tours | Umrah &amp; Holidays</title>', $home);
        $this->assertStringContainsString('<meta name="description" content="Trips from Kano and Abuja.">', $home);
        $this->assertStringContainsString('<meta property="og:image" content="https://cdn.example.com/og.jpg">', $home);
        $this->assertStringContainsString('<link rel="canonical" href="'.$base.'/">', $home);
        $this->assertStringNotContainsString('noindex', $home);

        $page = $this->meta('packages/'.$package['slug']);
        $this->assertStringContainsString('<title>Umrah Premium · Alpha Tours</title>', $page);
        $this->assertStringContainsString('<meta property="og:description" content="Ten nights in Makkah &amp; Madinah.">', $page);
        $this->assertStringContainsString('<meta property="og:image" content="'.$base.'/storage/agencies/x/catalogue/umrah.jpg">', $page);
        $this->assertStringContainsString('<meta property="og:url" content="'.$base.'/packages/'.$package['slug'].'">', $page);
        $this->assertStringContainsString('summary_large_image', $page);

        $this->assertStringContainsString('<title>Tour packages · Alpha Tours</title>', $this->meta('packages'));
    }

    public function test_drafts_private_pages_and_unknown_paths_are_not_indexed_or_revealed(): void
    {
        $draft = $this->publishPackage(['title' => 'Secret Draft Trip', 'status' => 'draft']);
        $this->disableHotels();

        $page = $this->meta('packages/'.$draft['slug']);
        $this->assertStringNotContainsString('Secret Draft Trip', $page);
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $page);

        foreach (['admin/bookings', 'account/bookings/BK-1', 'login', 'nope/at/all', 'hotels'] as $path) {
            $this->assertStringContainsString('noindex', $this->meta($path), $path);
        }
    }

    public function test_values_are_escaped(): void
    {
        $this->staff()->putJson('/api/v1/agency/settings', ['seo' => ['meta_title' => 'A "B" <i>C</i> & \'D\'>']])->assertOk();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        $html = $this->meta('');
        $this->assertStringContainsString('<title>A &quot;B&quot; C &amp; &#039;D&#039;&gt;</title>', $html);
        $this->assertStringContainsString('<meta property="og:title" content="A &quot;B&quot; C &amp; &#039;D&#039;&gt;">', $html);
    }

    public function test_agencies_only_see_their_own_records(): void
    {
        $package = $this->publishPackage();
        $other = $this->createAgency('beta-travel');

        $this->assertStringNotContainsString('Umrah Premium', $this->meta('packages/'.$package['slug'], $other));
    }

    public function test_robots_and_sitemap_follow_the_indexing_setting(): void
    {
        $package = $this->publishPackage();
        $this->disableHotels();
        $base = rtrim(app(AgencyUrlService::class)->frontendBase($this->agency), '/');

        $robots = $this->get($this->onRoot('robots.txt'))->assertOk()->getContent();
        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString("Sitemap: {$base}/sitemap.xml", $robots);

        $sitemap = $this->get($this->onRoot('sitemap.xml'))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString("<loc>{$base}/</loc>", $sitemap);
        $this->assertStringContainsString("<loc>{$base}/packages/{$package['slug']}</loc>", $sitemap);
        $this->assertStringNotContainsString('/hotels</loc>', $sitemap);
        $this->assertNotFalse(simplexml_load_string($sitemap));

        $this->staff()->putJson('/api/v1/agency/settings', ['seo' => ['allow_indexing' => false]])->assertOk();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get($this->onRoot('robots.txt'))->getContent());
        $this->assertStringNotContainsString('<url>', $this->get($this->onRoot('sitemap.xml'))->getContent());
        $this->assertStringContainsString('noindex', $this->meta('packages/'.$package['slug']));
    }

    public function test_the_central_site_indexes_only_its_public_pages(): void
    {
        $this->assertStringNotContainsString('noindex', $this->get('/api/v1/public/page-meta')->assertOk()->getContent());
        $this->assertStringContainsString('noindex', $this->get('/api/v1/public/page-meta/platform/agencies')->getContent());
        $this->assertStringContainsString('Disallow: /platform', $this->get('/robots.txt')->getContent());
    }

    public function test_on_shared_hosting_laravel_serves_the_website_with_the_page_tags_filled_in(): void
    {
        $package = $this->publishPackage();
        $index = tempnam(sys_get_temp_dir(), 'spa');
        file_put_contents($index, file_get_contents(base_path('../frontend/index.html')));
        config(['platform.spa_index' => $index]);

        $response = $this->get($this->onRoot('packages/'.$package['slug'].'?utm_source=whatsapp'))->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertHeader('X-Frame-Options', 'DENY');
        $html = $response->getContent();
        $this->assertStringContainsString('<title>Umrah Premium · Alpha Tours</title>', $html);
        $this->assertStringNotContainsString('Loading…', $html);
        $this->assertStringNotContainsString('<!--#', $html);
        $this->assertStringContainsString('<div id="root"></div>', $html);
        $this->assertStringContainsString("script-src 'self'", $response->headers->get('Content-Security-Policy'));

        $this->assertStringContainsString('<title>Alpha Tours</title>', $this->get($this->onRoot(''))->getContent() ?: '');
        // API URLs are never answered with the website, even unknown ones.
        $this->getJson($this->onRoot('api/v1/nope'))->assertNotFound()->assertHeader('Content-Type', 'application/json');

        unlink($index);
    }

    public function test_the_fallback_title_is_used_when_there_are_no_tags_and_nothing_is_served_without_a_build(): void
    {
        $html = "<head>\n<!--# block name=\"page_meta_fallback\" --><title>Loading…</title><!--# endblock -->\n<!--# include virtual=\"/api/v1/public/page-meta\$request_uri\" stub=\"page_meta_fallback\" -->\n</head>";
        $this->assertSame("<head>\n\n<title>Loading…</title>\n</head>", SpaDocument::withHead($html, null));

        config(['platform.spa_index' => '/nonexistent/index.html']);
        $this->get($this->onRoot('packages'))->assertNotFound();
    }
}
