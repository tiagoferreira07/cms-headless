<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Support\SiteContent;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The client's public site: finds the published page at the requested path and draws it
 * with its template (resources/views/site/<template>.blade.php) and its blocks.
 *
 * While the site has no published home page, "/" shows a plain notice that search engines leave out
 * (resources/views/no-home-page.blade.php); every other unknown path is a 404.
 */
class SitePageController extends Controller
{
    public function __invoke(Request $request, SiteContent $content): Response
    {
        $site = Site::query()->oldest()->first();
        $page = $site ? $content->page($site, $request->path()) : null;

        if (! $page) {
            abort_unless($request->path() === '/', 404);

            return response()->view('no-home-page', ['siteName' => $site?->name ?? config('cms.site.name')])
                ->header('X-Robots-Tag', 'noindex');
        }

        $page->setRelation('site', $site);

        return response()->view('site.'.$page->template, $content->viewData($page));
    }
}
