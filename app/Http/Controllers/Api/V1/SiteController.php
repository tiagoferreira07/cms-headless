<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\PublicApiResponses;
use App\Http\Controllers\Controller;
use App\Support\SiteContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only API for pages, menus and settings, for frontends built outside this project (Next, Nuxt, Astro…).
 * Only published pages, unless the key has the "preview" ability and ?preview=1 is sent.
 */
class SiteController extends Controller
{
    use PublicApiResponses;

    /**
     * Without ?path: the list of published pages (for routing and sitemaps).
     * With ?path=/servicos/web: that page, with its blocks and SEO (media as objects).
     */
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

    public function menu(Request $request, SiteContent $content, string $handle): JsonResponse
    {
        $menu = $content->menu($this->site($request), $handle);
        abort_unless($menu, 404, 'Não há nenhum menu com este handle.');

        return $this->respond($request, ['data' => $menu]);
    }

    public function settings(Request $request, SiteContent $content): JsonResponse
    {
        return $this->respond($request, ['data' => (object) $content->settings($this->site($request))]);
    }
}
