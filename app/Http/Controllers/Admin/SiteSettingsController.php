<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Settings\SiteSettings;
use App\Support\Activity;
use App\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The site's settings screen, only for those who manage the site: groups of fields declared in App\Settings\SiteSettings, and their values. */
class SiteSettingsController extends Controller
{
    public function show(Request $request, Site $site, SiteSettings $settings): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        return response()->json(['groups' => $settings->toArray(), 'values' => (object) $settings->values($site)]);
    }

    public function update(Request $request, Site $site, SiteSettings $settings, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $values = $settings->update($site, (array) $request->input('values', []));
        $activity->record($site, $request->user(), 'settings.updated', $site, ['fields' => array_keys((array) $request->input('values'))]);

        return response()->json(['groups' => $settings->toArray(), 'values' => (object) $values]);
    }
}
