<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Support\Activity;
use App\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The site's activity log, newest first, for the admin home screen and a page's or entry's history.
 * Security events (sign-ins, accounts, members, keys, webhooks) are listed only to those who manage the site.
 */
class ActivityController extends Controller
{
    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        $params = $request->validate([
            'subject_type' => ['sometimes', 'string', 'max:50'],
            'subject_id' => ['sometimes', 'string', 'max:36'],
            'user_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $activity = $site->activity()
            ->with('user:id,name')
            ->unless($request->user()->canInSite($site, Role::MANAGE), fn ($q) => $q->whereNotIn('action', Activity::SECURITY_ACTIONS))
            ->when($params['subject_type'] ?? null, fn ($q, $type) => $q->where('subject_type', $type))
            ->when($params['subject_id'] ?? null, fn ($q, $id) => $q->where('subject_id', $id))
            ->when($params['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->latest('id')
            ->paginate($params['per_page'] ?? 25);

        return response()->json($activity);
    }
}
