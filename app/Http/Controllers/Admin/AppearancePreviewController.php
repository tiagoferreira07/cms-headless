<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Settings\SiteSettings;
use App\Support\Role;
use App\Support\SiteContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Live preview of the "Aparência" screen: the site's home page drawn with the settings being edited, as a whole
 * HTML document that the panel puts in an <iframe srcdoc>. Only for those who manage the site, like the settings.
 *
 * The values are validated exactly as PATCH /settings does it (errors in "values.<handle>") and laid over the
 * stored settings on a copy of the site in memory: nothing is saved, cached or written to the activity log.
 */
class AppearancePreviewController extends Controller
{
    public function __invoke(Request $request, Site $site, SiteSettings $settings, SiteContent $content): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $values = $settings->validated($site, (array) $request->input('values', []));
        $draft = clone $site;
        $draft->settings = array_merge($site->settings ?? [], $values);

        $page = $content->page($site, '/', preview: true);
        abort_if($page === null, 422, 'O site ainda não tem página inicial.');
        $page->setRelation('site', $draft);

        $html = view('site.'.$page->template, $content->viewData($page, preview: true))->render();

        return response()->json(['html' => $html])->header('Cache-Control', 'no-store, private');
    }
}
