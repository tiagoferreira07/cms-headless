<?php

namespace App\Http\Controllers\Admin;

use App\Actions\MakeHomePage;
use App\Actions\ReorderPages;
use App\Actions\SavePage;
use App\Http\Controllers\Controller;
use App\Http\Resources\PageResource;
use App\Http\Resources\PageRevisionResource;
use App\Http\Resources\PageSummaryResource;
use App\Models\Page;
use App\Models\PageRevision;
use App\Models\Site;
use App\Support\Activity;
use App\Support\Role;
use App\Webhooks\WebhookEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            ->select(self::LIST_COLUMNS)
            ->selectRaw('draft is not null as has_draft') // without loading the drafts themselves
            ->get();

        return response()->json(['data' => PageSummaryResource::collection($pages)]);
    }

    public function show(Request $request, Site $site, Page $page): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::VIEW);

        return response()->json(new PageResource($page));
    }

    public function store(Request $request, Site $site, SavePage $save): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        return response()->json(new PageResource($save($site, null, $request->all(), $request->user())), 201);
    }

    public function update(Request $request, Site $site, Page $page, SavePage $save): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        return response()->json(new PageResource($save($site, $page, $request->all(), $request->user())));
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

        $content = $page->workingContent(); // what the editor shows: the draft, when there is one
        $copy = $save($site, null, [
            'title' => $content['title'].' (cópia)',
            'slug' => $slug,
            'parent_id' => $page->parent_id,
            'template' => $content['template'],
            'status' => 'draft',
            'sort_order' => $page->sort_order + 1,
            'blocks' => array_map(fn (array $block) => array_diff_key($block, ['id' => true]), $content['blocks']),
            'seo' => $content['seo'],
        ], $request->user());

        return response()->json(new PageResource($copy), 201);
    }

    /** "Tornar página inicial": the page moves to "/" and the old home page gets an address from its title. */
    public function makeHome(Request $request, Site $site, Page $page, MakeHomePage $makeHome): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        return response()->json(new PageResource($makeHome($site, $page, $request->user())));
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

        return response()->json(PageRevisionResource::collection($page->revisions()->with('user:id,name')->get()));
    }

    /**
     * Put an old version back. Saving it creates a new revision, so this can be undone too. On a live page it goes to
     * the draft, like "Gravar": the site changes only with "Publicar".
     */
    public function restore(Request $request, Site $site, Page $page, PageRevision $revision, SavePage $save): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);

        return response()->json(new PageResource($save($site, $page, [
            'title' => $revision->title, 'blocks' => $revision->blocks, 'seo' => $revision->seo,
            ...$request->only('edit_version'),
        ], $request->user())));
    }

    /**
     * "Descartar alterações": forgets the draft of a live page; the editor goes back to what the site shows. The site
     * does not change, so updated_at stays; a version with the published content goes on top of "Versões".
     */
    public function discardDraft(Request $request, Site $site, Page $page, Activity $activity): JsonResponse
    {
        $this->authorizeSite($request, $site, Role::EDIT);
        $params = $request->validate(['edit_version' => ['sometimes', 'integer', 'min:0']]);

        DB::transaction(function () use ($request, $site, $page, $activity, $params) {
            // The editor sends the version it opened: a draft someone else saved since then is not thrown away unseen.
            if (array_key_exists('edit_version', $params)) {
                $page->ensureUnchangedSince((int) $params['edit_version']);
            }
            if ($page->draft !== null) {
                $page->draft = null;
                Page::withoutTimestamps(fn () => $page->save());
                $page->revisions()->create([
                    'status' => $page->status,
                    'title' => $page->title, 'blocks' => $page->blocks, 'seo' => $page->seo, 'user_id' => $request->user()->id,
                ]);
                SavePage::pruneRevisions($page);
                $activity->record($site, $request->user(), 'page.draft_discarded', $page);
            }
        });

        return response()->json(new PageResource($page));
    }
}
