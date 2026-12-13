<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Site;
use Illuminate\Http\Response;

/**
 * For search engines: /sitemap.xml lists the published pages, and /robots.txt says what may be indexed.
 *
 * robots.txt lets search engines in only when APP_ENV=production. A demo put online for a client
 * (local, staging) answers "Disallow: /", so it never shows up on Google. There is no public/robots.txt:
 * the web server would serve that file instead of this route.
 */
class SitemapController extends Controller
{
    public function sitemap(): Response
    {
        $site = Site::query()->oldest()->first();
        $pages = $site
            ? $site->pages()->published()->orderBy('path')->get(['path', 'seo', 'published_at', 'updated_at'])
                ->reject(fn (Page $page) => (bool) ($page->seo['noindex'] ?? false))
            : collect();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($pages as $page) {
            // A scheduled page changes for visitors when it goes live, which can be after its last save.
            $lastModified = collect([$page->updated_at, $page->published_at])->filter()->max();
            $xml .= '  <url><loc>'.self::xml(self::absolute($page->path)).'</loc>'
                .($lastModified ? '<lastmod>'.$lastModified->toAtomString().'</lastmod>' : '')
                .'</url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $lines = app()->isProduction()
            ? ['User-agent: *', 'Disallow: /admin/', 'Disallow: /api/', 'Disallow: /preview/', '', 'Sitemap: '.self::absolute('/sitemap.xml')]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** An address on APP_URL, never on the Host the request was sent with. */
    private static function absolute(string $path): string
    {
        $path = '/'.ltrim($path, '/');

        // Like url(): the home page has no trailing slash.
        return rtrim((string) config('app.url'), '/').($path === '/' ? '' : $path);
    }

    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
