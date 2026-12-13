<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityResource;
use App\Models\ActivityLog;
use App\Models\Entry;
use App\Models\Site;
use App\Support\Activity;
use App\Support\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The site's activity log, newest first, for the admin home screen and a page's or entry's history.
 * Security events (sign-ins, accounts, members, keys, webhooks) are listed only to those who manage the site.
 * Lines about an entry carry its collection_id (null when the entry is gone, even from the trash),
 * so the panel can link to it.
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

        $this->addCollectionIds($activity->getCollection());

        return response()->json($activity->through(fn (ActivityLog $line) => new ActivityResource($line)));
    }

    /**
     * One query for the whole page of lines, trashed entries included.
     *
     * @param  Collection<int, ActivityLog>  $lines
     */
    private function addCollectionIds(Collection $lines): void
    {
        $entryLines = $lines->where('subject_type', 'entry');
        $entryIds = $entryLines->pluck('subject_id')->filter(fn ($id) => is_string($id) && Str::isUuid($id))->unique()->values();

        $collectionIds = $entryIds->isEmpty()
            ? collect()
            : Entry::withTrashed()->whereIn('id', $entryIds)->pluck('collection_id', 'id');

        $entryLines->each(fn (ActivityLog $line) => $line->setAttribute('collection_id', $collectionIds[$line->subject_id] ?? null));
    }
}
