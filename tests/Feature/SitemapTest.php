<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** GET /sitemap.xml and GET /robots.txt. */
class SitemapTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    /** @return array<string, string> loc => lastmod */
    private function sitemap(): array
    {
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml, 'The sitemap is not valid XML.');

        $urls = [];
        foreach ($xml->url as $url) {
            $urls[(string) $url->loc] = (string) $url->lastmod;
        }

        return $urls;
    }

    public function test_the_sitemap_lists_the_published_pages_that_may_be_indexed(): void
    {
        $this->freezeSecond();
        $site = $this->makeSite();
        $home = Page::factory()->for($site)->home()->published()->create();
        $services = Page::factory()->for($site)->published()->create(['slug' => 'servicos', 'path' => '/servicos']);
        Page::factory()->childOf($services)->published()->create(['slug' => 'web', 'seo' => ['noindex' => true]]);
        Page::factory()->for($site)->create(['slug' => 'rascunho', 'path' => '/rascunho']);
        Page::factory()->for($site)->create(['slug' => 'agendada', 'path' => '/agendada', 'status' => 'published', 'published_at' => now()->addDay()]);
        Page::factory()->for($site)->create(['slug' => 'arquivo', 'path' => '/arquivo', 'status' => 'archived', 'published_at' => now()->subDay()]);
        Page::factory()->for($site)->published()->create(['slug' => 'apagada', 'path' => '/apagada'])->delete();

        $this->assertSame([
            url('/') => $home->updated_at->toAtomString(),
            url('/servicos') => $services->updated_at->toAtomString(),
        ], $this->sitemap());
    }

    public function test_a_page_that_went_live_after_its_last_save_has_the_publish_date_as_lastmod(): void
    {
        $site = $this->makeSite();
        $this->travelTo('2026-12-01 10:00:00');
        Page::factory()->for($site)->create(['slug' => 'natal', 'path' => '/natal', 'status' => 'published', 'published_at' => '2026-12-10 09:00:00']);
        $this->travelTo('2026-12-13 12:00:00');

        $this->assertSame([url('/natal') => '2026-12-10T09:00:00+00:00'], $this->sitemap());
    }

    public function test_addresses_come_from_app_url_and_never_from_the_host_header(): void
    {
        config(['app.url' => 'https://oficina.pt']);
        Page::factory()->for($this->makeSite())->published()->create(['slug' => 'servicos', 'path' => '/servicos']);
        $this->app['env'] = 'production';

        $this->get('http://evil.example/sitemap.xml')->assertOk()
            ->assertSee('<loc>https://oficina.pt/servicos</loc>', false)->assertDontSee('evil.example');
        $this->get('http://evil.example/robots.txt')->assertOk()
            ->assertSee('Sitemap: https://oficina.pt/sitemap.xml')->assertDontSee('evil.example');
        $this->get('http://evil.example/servicos')->assertOk()
            ->assertSee('<link rel="canonical" href="https://oficina.pt/servicos">', false);
    }

    public function test_the_sitemap_is_empty_before_the_site_exists(): void
    {
        $this->assertSame(0, Site::count());

        $this->assertSame([], $this->sitemap());
    }

    public function test_outside_production_robots_keeps_search_engines_out(): void
    {
        $this->get('/robots.txt')->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertContent("User-agent: *\nDisallow: /\n");
    }

    public function test_in_production_robots_lets_search_engines_in_and_points_to_the_sitemap(): void
    {
        $this->app['env'] = 'production';

        $this->get('/robots.txt')->assertOk()->assertContent(
            "User-agent: *\nDisallow: /admin/\nDisallow: /api/\nDisallow: /preview/\n\nSitemap: ".url('/sitemap.xml')."\n",
        );
    }

    public function test_there_is_no_static_robots_file_for_the_web_server_to_serve_instead(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'));
    }
}
