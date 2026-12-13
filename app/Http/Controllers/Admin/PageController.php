<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ReorderPages;
use App\Actions\SavePage;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageRevision;
use App\Models\Site;
use App\Support\Activity;
use App\Support\Role;
use App\Webhooks\WebhookEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pages of the site, for the admin page tree and page editor. Contract: docs/api-admin-paginas.md.
 */
class PageController extends Controller
{
    /** Columns of the flat list the admin builds the tree from. */
    private const LIST_COLUMNS = ['id', 'parent_id', 'title', 'slug', 'path', 'template', 'status', 'sort_order', 'published_at', 'updated_at'];

    public function index(Request $request, Site $site): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        $params = $request->validate(['status' => ['sometimes', Rule::in(Page::STATUSES)]]);

        $pages = $site->pages()
            ->when($params['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderBy('sort_order')->orderBy('title')
            ->get(self::LIST_COLUMNS);

        return response()->json(['data' => $pages]);
    }

    public function show(Request $request, Site $site, Page $page): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return $this->pageResponse($page);
    }

    public function store(Request $request, Site $site, SavePage $save): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        return $this->pageResponse($save($site, null, $request->all(), $request->user()), 201);
    }

    public function update(Request $request, Site $site, Page $page, SavePage $save): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        return $this->pageResponse($save($site, $page, $request->all(), $request->user()));
    }

    /** Moves the page to the bin. Pages with sub-pages must be emptied or moved first. */
    public function destroy(Request $request, Site $site, Page $page, WebhookEvents $events, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        if ($page->children()->exists()) {
            throw ValidationException::withMessages(['page' => 'Esta página tem subpáginas. Mova-as ou apague-as primeiro.']);
        }

        $page->delete();
        $events->page('page.deleted', $page);
        $activity->record($site, $request->user(), 'page.deleted', $page);

        return response()->json(null, 204);
    }

    /** A draft copy next to the original, with "(cópia)" in the title and a free slug. */
    public function duplicate(Request $request, Site $site, Page $page, SavePage $save): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $base = $page->slug === '' ? 'inicio-copia' : $page->slug.'-copia';
        $slug = $base;
        for ($i = 2; $site->pages()->where('parent_id', $page->parent_id)->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        $copy = $save($site, null, [
            'title' => $page->title.' (cópia)',
            'slug' => $slug,
            'parent_id' => $page->parent_id,
            'template' => $page->template,
            'status' => 'draft',
            'sort_order' => $page->sort_order + 1,
            'blocks' => array_map(fn (array $block) => array_diff_key($block, ['id' => true]), $page->blocks),
            'seo' => $page->seo,
        ], $request->user());

        return $this->pageResponse($copy, 201);
    }

    public function reorder(Request $request, Site $site, ReorderPages $reorder): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        $reorder($site, $request->all());

        return $this->index($request, $site);
    }

    public function revisions(Request $request, Site $site, Page $page): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json($page->revisions()->with('user:id,name')->get());
    }

    /** Put an old version back. Saving it creates a new revision, so this can be undone too. */
    public function restore(Request $request, Site $site, Page $page, PageRevision $revision, SavePage $save): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        return $this->pageResponse($save($site, $page, [
            'title' => $revision->title, 'blocks' => $revision->blocks, 'seo' => $revision->seo,
        ], $request->user()));
    }

    /** The page with a signed preview link (valid for 30 minutes, for this page only). */
    private function pageResponse(Page $page, int $status = 200): JsonResponse
    {
        return response()->json($page->toArray() + [
            'preview_url' => URL::temporarySignedRoute('preview.page', now()->addMinutes(30), ['page' => $page->id]),
            'url' => $page->isLive() ? url($page->path) : null,
        ], $status);
    }
}
