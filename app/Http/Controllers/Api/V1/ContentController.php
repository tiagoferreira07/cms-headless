<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\ContentCollection;
use App\Models\Site;
use App\Support\EntryPresenter;
use App\Support\EntryQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Read-only API for frontends. The site comes from the API key, never from the URL.
 * Only published entries are returned, unless the key has the "preview" ability and ?preview=1 is sent.
 */
class ContentController extends Controller
{
    public function collections(Request $request): JsonResponse
    {
        $collections = $this->site($request)->collections()->with('fields')->orderBy('name')->get()
            ->map(fn (ContentCollection $c) => [
                'handle' => $c->handle,
                'name' => $c->name,
                'kind' => $c->kind,
                'fields' => $c->fields->map(fn ($f) => [
                    'handle' => $f->handle, 'label' => $f->label, 'type' => $f->type,
                    'required' => $f->is_required, 'options' => $f->options,
                ]),
            ]);

        return $this->respond($request, ['data' => $collections]);
    }

    public function index(Request $request, string $handle): JsonResponse
    {
        $collection = $this->collection($request, $handle);

        $params = $request->validate([
            'filter' => ['sometimes', 'array'],
            'sort' => ['sometimes', 'string', 'max:200'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.config('cms.api.max_per_page')],
            'fields' => ['sometimes', 'string', 'max:500'],
            'include' => ['sometimes', 'string', 'max:500'],
        ]);

        $presenter = $this->presenter($request, $collection);
        $query = $this->entries($request, $collection);

        if ($collection->isSingleton()) {
            $entry = $query->first();
            abort_unless($entry, 404, 'This singleton has no published content yet.');

            return $this->respond($request, ['data' => $presenter->load([$entry])->present($entry)]);
        }

        $page = (new EntryQuery($collection))
            ->apply($query, $params['filter'] ?? [], $params['sort'] ?? null)
            ->paginate($params['per_page'] ?? 20)
            ->withQueryString();

        $presenter->load($page->items());

        return $this->respond($request, [
            'data' => array_map(fn ($e) => $presenter->present($e), $page->items()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
            'links' => ['next' => $page->nextPageUrl(), 'prev' => $page->previousPageUrl()],
        ]);
    }

    public function show(Request $request, string $handle, string $idOrSlug): JsonResponse
    {
        $collection = $this->collection($request, $handle);

        $entry = $this->entries($request, $collection)
            ->where(Str::isUuid($idOrSlug) ? 'id' : 'slug', $idOrSlug)
            ->firstOrFail();

        return $this->respond($request, ['data' => $this->presenter($request, $collection)->load([$entry])->present($entry)]);
    }

    private function site(Request $request): Site
    {
        return $request->attributes->get('site');
    }

    private function collection(Request $request, string $handle): ContentCollection
    {
        return $this->site($request)->collections()->where('handle', $handle)->with('fields')->firstOrFail();
    }

    private function isPreview(Request $request): bool
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');

        return $request->boolean('preview') && $key->allows('preview');
    }

    private function entries(Request $request, ContentCollection $collection)
    {
        return $collection->entries()->getQuery()->when(
            $this->isPreview($request),
            fn ($q) => $q->where('status', '!=', 'archived'),
            fn ($q) => $q->published(),
        );
    }

    private function presenter(Request $request, ContentCollection $collection): EntryPresenter
    {
        $split = fn (string $key) => array_values(array_filter(array_map('trim', explode(',', (string) $request->query($key)))));

        return new EntryPresenter($collection, $split('fields'), $split('include'), $this->isPreview($request));
    }

    private function respond(Request $request, array $payload): JsonResponse
    {
        $seconds = config('cms.api.cache_seconds');

        return response()->json($payload)->header(
            'Cache-Control',
            $this->isPreview($request) || $seconds <= 0 ? 'no-store' : "public, max-age=$seconds",
        );
    }
}
