<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SaveEntry;
use App\Http\Controllers\Controller;
use App\Http\Resources\EntryResource;
use App\Http\Resources\EntryRevisionResource;
use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\EntryRevision;
use App\Models\Site;
use App\Support\Activity;
use App\Support\Role;
use App\Webhooks\WebhookEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EntryController extends Controller
{
    public function index(Request $request, Site $site, ContentCollection $collection): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        $params = $request->validate([
            'status' => ['sometimes', Rule::in(Entry::STATUSES)],
            'q' => ['sometimes', 'string', 'max:200'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $entries = $collection->entries()
            ->when($params['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($params['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('slug', 'like', '%'.$term.'%')
                ->orWhereRaw('LOWER(CAST(data AS TEXT)) LIKE ?', ['%'.mb_strtolower($term).'%'])))
            ->latest('updated_at')
            ->paginate($params['per_page'] ?? 25)
            ->through(fn (Entry $entry) => new EntryResource($entry));

        return response()->json($entries);
    }

    public function show(Request $request, Site $site, ContentCollection $collection, Entry $entry): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json(new EntryResource($entry));
    }

    public function store(Request $request, Site $site, ContentCollection $collection, SaveEntry $save): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        return response()->json(new EntryResource($save($collection, null, $request->all(), $request->user())), 201);
    }

    public function update(Request $request, Site $site, ContentCollection $collection, Entry $entry, SaveEntry $save): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        return response()->json(new EntryResource($save($collection, $entry, $request->all(), $request->user())));
    }

    public function destroy(Request $request, Site $site, ContentCollection $collection, Entry $entry, WebhookEvents $events, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $entry->delete();
        $events->entry('entry.deleted', $entry);
        $activity->record($site, $request->user(), 'entry.deleted', $entry);

        return response()->json(null, 204);
    }

    public function revisions(Request $request, Site $site, ContentCollection $collection, Entry $entry): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json(EntryRevisionResource::collection($entry->revisions()->with('user:id,name')->get()));
    }

    /** Put an old version back. Saving it creates a new revision, so this can be undone too. */
    public function restore(Request $request, Site $site, ContentCollection $collection, Entry $entry, EntryRevision $revision, SaveEntry $save): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        return response()->json(new EntryResource($save($collection, $entry, ['data' => $revision->data], $request->user())));
    }
}
