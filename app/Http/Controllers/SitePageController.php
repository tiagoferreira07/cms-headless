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
 * While the site has no published home page, "/" keeps showing the demo website.
 */
class SitePageController extends Controller
{
    public function __invoke(Request $request, SiteContent $content): Response
    {
        $site = Site::query()->oldest()->first();
        $page = $site ? $content->page($site, $request->path()) : null;

        if (! $page) {
            abort_unless($request->path() === '/', 404);

            return response(app()->call(DemoSiteController::class));
        }

        $page->setRelation('site', $site);

        return response()->view('site.'.$page->template, $content->viewData($page));
    }
}
