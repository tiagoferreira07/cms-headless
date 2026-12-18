<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\PublicApiResponses;
use App\Http\Controllers\Controller;
use App\Models\ContentCollection;
use App\Support\EntryPresenter;
use App\Support\EntryQuery;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Read-only API for frontends. The site comes from the API key, never from the URL.
 * Only published entries are returned, unless the key has the "preview" ability and ?preview=1 is sent.
 */
#[Group('Conteúdo', 'Coleções e registos.', weight: 0)]
class ContentController extends Controller
{
    use PublicApiResponses;

    #[Endpoint(title: 'Coleções', description: 'As coleções do site, com os campos de cada uma (`handle`, `label`, `type`, `required`, `options`).')]
    #[Response(200, 'As coleções.', type: 'array{data: list<array{handle: string, name: string, kind: "collection"|"singleton", fields: list<array{handle: string, label: string, type: string, required: bool, options: array<string, mixed>|list<mixed>|null}>}>}')]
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

    #[Endpoint(title: 'Registos de uma coleção', description: 'A lista paginada dos registos publicados. Num singleton (`kind: singleton`), o objeto do único registo. Os campos `media` vêm como objeto (`url`, `alt`, `width`, `height` e, nas imagens, `variants` para um `srcset`). Só se filtra e ordena por campos da coleção ou por `id`, `slug`, `published_at`, `created_at` e `updated_at`.')]
    #[QueryParameter('filter', description: 'Filtros por campo: `filter[categoria]=web`, `filter[ano][gte]=2025` ou `filter[categoria][in]=web,app`. Operadores: `eq ne gt gte lt lte contains in null`. Os campos `richtext`, `json` e `blocks` não servem de filtro.', type: 'object')]
    #[QueryParameter('sort', description: 'Campos separados por vírgulas; `-` à frente para descendente.', example: '-published_at,titulo')]
    #[QueryParameter('per_page', description: 'Registos por página (20 por omissão).', example: 20)]
    #[QueryParameter('fields', description: 'Só estes campos, separados por vírgulas.', example: 'titulo,imagem')]
    #[QueryParameter('include', description: 'Campos `relation` a expandir (o registo ligado em vez do id).', example: 'autor')]
    #[QueryParameter('preview', description: '`1` mostra também o que ainda não está publicado. Só com uma chave que tenha a habilidade `preview`; nunca fica em cache.', type: 'int', example: 1)]
    #[Response(200, 'Numa coleção, a lista paginada (cada registo com `id`, `slug`, `status`, `published_at` e os campos). Num singleton, o registo.', type: 'array{data: list<array<string, mixed>>, meta: array{current_page: int, per_page: int, total: int, last_page: int}, links: array{next: string|null, prev: string|null}}|array{data: array<string, mixed>}')]
    #[Response(404, 'Não há coleção com este handle, ou o singleton ainda não tem conteúdo publicado.')]
    #[Response(422, 'Um filtro, uma ordenação ou um parâmetro inválido.')]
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
            abort_unless($entry, 404, 'Este singleton ainda não tem conteúdo publicado.');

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

    #[Endpoint(title: 'Um registo', description: 'Um registo publicado, pelo `slug` ou pelo `id` (UUID). 404 se não existir ou não estiver publicado.')]
    #[QueryParameter('fields', description: 'Só estes campos, separados por vírgulas.', type: 'string', example: 'titulo,imagem')]
    #[QueryParameter('include', description: 'Campos `relation` a expandir.', type: 'string', example: 'autor')]
    #[QueryParameter('preview', description: '`1` mostra também o que ainda não está publicado. Só com uma chave que tenha a habilidade `preview`; nunca fica em cache.', type: 'int', example: 1)]
    #[Response(200, 'O registo, com `id`, `slug`, `status`, `published_at` e os campos.', type: 'array{data: array<string, mixed>}')]
    #[Response(404, 'O registo não existe ou não está publicado.')]
    public function show(Request $request, string $handle, string $idOrSlug): JsonResponse
    {
        $collection = $this->collection($request, $handle);

        $entry = $this->entries($request, $collection)
            ->where(Str::isUuid($idOrSlug) ? 'id' : 'slug', $idOrSlug)
            ->firstOrFail();

        return $this->respond($request, ['data' => $this->presenter($request, $collection)->load([$entry])->present($entry)]);
    }

    private function collection(Request $request, string $handle): ContentCollection
    {
        return $this->site($request)->collections()->where('handle', $handle)->with('fields')->firstOrFail();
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
}
