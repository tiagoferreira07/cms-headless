<?php

namespace App\Http\Controllers\Admin;

use App\Actions\PurgeTrashed;
use App\Actions\RestoreTrashed;
use App\Http\Controllers\Controller;
use App\Http\Resources\TrashItemResource;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use App\Support\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The trash ("Caixote"): pages, entries and files deleted in the admin. Contract: docs/api-admin-paginas.md.
 * Seeing and restoring is for those who can delete (editors and owners); deleting for good, which cannot be
 * undone, only for those who manage the site.
 */
class TrashController extends Controller
{
    public const TYPES = ['page', 'entry', 'media'];

    /** The newest lines only: meta.total says how many there are. */
    public const LIMIT = 200;

    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $params = $request->validate(['type' => ['sometimes', 'nullable', Rule::in(self::TYPES)]]);
        $types = isset($params['type']) ? [$params['type']] : self::TYPES;

        $counts = [];
        foreach (self::TYPES as $type) {
            $counts[$type] = $this->trashed($site, $type)->count();
        }

        $items = collect($types)
            ->flatMap(fn (string $type) => $this->withRelations($this->trashed($site, $type), $type)
                ->orderByDesc('deleted_at')
                ->limit(self::LIMIT)
                ->get())
            ->sortByDesc(fn (Model $item) => $item->deleted_at)
            ->take(self::LIMIT)
            ->values();

        return response()->json([
            'data' => TrashItemResource::collection($items),
            'meta' => [
                'total' => array_sum(array_intersect_key($counts, array_flip($types))),
                'counts' => $counts,
                'media_trash_days' => (int) config('cms.media.trash_days'),
            ],
        ]);
    }

    public function restore(Request $request, Site $site, string $type, string $id, RestoreTrashed $restore): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $item = $this->withRelations($this->trashed($site, $type), $type)->whereKey($id)->firstOrFail();
        $result = $restore($site, $item, $request->user());

        return response()->json([
            'message' => $result['message'],
            'address' => $result['address'],
            'data' => new TrashItemResource($item),
        ]);
    }

    public function destroy(Request $request, Site $site, string $type, string $id, PurgeTrashed $purge): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::MANAGE);

        $purge($site, $this->trashed($site, $type)->whereKey($id)->firstOrFail(), $request->user());

        return response()->json(null, 204);
    }

    /**
     * What is in the site's trash. A file whose content was deleted for good but whose row is kept (file_deleted_at,
     * see PurgeTrashed::media) is no longer in it.
     *
     * @return Builder<Page>|Builder<Entry>|Builder<Media>
     */
    private function trashed(Site $site, string $type): Builder
    {
        return match ($type) {
            'page' => Page::onlyTrashed()->where('site_id', $site->id),
            'entry' => Entry::onlyTrashed()->where('site_id', $site->id),
            'media' => Media::onlyTrashed()->where('site_id', $site->id)->whereNull('file_deleted_at'),
        };
    }

    /**
     * What TrashItemResource shows: a page's parent (also when it is in the trash), an entry's collection.
     *
     * @param  Builder<Page>|Builder<Entry>|Builder<Media>  $query
     * @return Builder<Page>|Builder<Entry>|Builder<Media>
     */
    private function withRelations(Builder $query, string $type): Builder
    {
        return match ($type) {
            'page' => $query->with(['parent' => fn ($parent) => $parent->withTrashed()->select('id', 'title', 'deleted_at')]),
            'entry' => $query->with('collection.fields'),
            default => $query,
        };
    }
}
