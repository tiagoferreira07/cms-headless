<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\PublicApiResponses;
use App\Http\Controllers\Controller;
use App\Support\SiteContent;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only API for pages, menus and settings, for frontends built outside this project (Next, Nuxt, Astro…).
 * Only published pages, unless the key has the "preview" ability and ?preview=1 is sent.
 */
#[Group('Site', 'Páginas, menus e definições.', weight: 1)]
class SiteController extends Controller
{
    use PublicApiResponses;

    /**
     * Without ?path: the list of published pages (for routing and sitemaps).
     * With ?path=/servicos/web: that page, with its blocks and SEO (media as objects).
     */
    #[Endpoint(title: 'Páginas', description: 'Sem `path`: a lista das páginas publicadas (`id`, `parent_id`, `title`, `path`, `published_at`, `updated_at`), para as rotas e o sitemap de um front-end. Com `path`: essa página, com os blocos e o SEO. 404 se não houver página publicada nesse caminho.')]
    #[QueryParameter('path', description: 'O caminho de uma página; `/` é a página inicial.', example: '/servicos/web')]
    #[QueryParameter('preview', description: '`1` mostra também o que ainda não está publicado. Só com uma chave que tenha a habilidade `preview`; nunca fica em cache.', type: 'int', example: 1)]
    #[Response(200, 'Sem `path`, a lista das páginas; com `path`, a página com `blocks` e `seo`.', type: 'array{data: list<array{id: string, parent_id: string|null, title: string, path: string, published_at: string|null, updated_at: string|null}>}|array{data: array{id: string, parent_id: string|null, title: string, path: string, template: string, seo: array<string, mixed>, blocks: list<array<string, mixed>>, published_at: string|null, updated_at: string|null}}')]
    #[Response(404, 'Não há nenhuma página publicada neste caminho.')]
    public function pages(Request $request, SiteContent $content): JsonResponse
    {
        $params = $request->validate(['path' => ['sometimes', 'string', 'max:1000']]);
        $site = $this->site($request);

        if (isset($params['path'])) {
            $page = $content->page($site, $params['path'], $this->isPreview($request));
            abort_unless($page, 404, 'Não há nenhuma página publicada neste caminho.');
            $page->setRelation('site', $site);

            return $this->respond($request, ['data' => $content->presentPage($page)]);
        }

        $pages = $site->pages()
            ->when($this->isPreview($request), fn ($q) => $q->where('status', '!=', 'archived'), fn ($q) => $q->published())
            ->orderBy('sort_order')->orderBy('title')
            ->get(['id', 'parent_id', 'title', 'path', 'published_at', 'updated_at']);

        return $this->respond($request, ['data' => $pages]);
    }

    #[Endpoint(title: 'Um menu', description: 'Os itens de um menu (na demonstração, `topo` e `rodape`), já com os endereços das páginas. 404 se não existir.')]
    #[Response(200, 'O menu.', type: 'array{data: array{handle: string, name: string, items: list<array<string, mixed>>}}')]
    #[Response(404, 'Não há nenhum menu com este handle.')]
    public function menu(Request $request, SiteContent $content, string $handle): JsonResponse
    {
        $menu = $content->menu($this->site($request), $handle);
        abort_unless($menu, 404, 'Não há nenhum menu com este handle.');

        return $this->respond($request, ['data' => $menu]);
    }

    #[Endpoint(title: 'Definições', description: 'As definições do site (nome, contactos, redes sociais, aparência…), uma chave por definição (`email`, `logo`…). Os ficheiros vêm como objeto.')]
    #[Response(200, 'As definições, uma chave por definição.', type: 'array{data: array<string, mixed>}')]
    public function settings(Request $request, SiteContent $content): JsonResponse
    {
        return $this->respond($request, ['data' => (object) $content->settings($this->site($request))]);
    }
}
