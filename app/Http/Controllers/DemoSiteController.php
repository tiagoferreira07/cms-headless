<?php

namespace App\Http\Controllers;

use App\Models\ContentCollection;
use App\Models\Site;
use App\Support\EntryPresenter;
use Illuminate\View\View;

/**
 * The demo website at "/": a one-page site that shows the CMS content, to present the base to a client.
 * Per client, replace resources/views/demo.blade.php with their design, or build the site
 * as a separate frontend that reads the public API.
 */
class DemoSiteController extends Controller
{
    public function __invoke(): View
    {
        $site = Site::query()->oldest()->first();

        return view('demo', [
            'site' => $site,
            'home' => $site ? $this->single($site, 'pagina-inicial') : null,
            'projects' => $site ? $this->list($site, 'projetos', sort: 'published_at') : [],
            'team' => $site ? $this->list($site, 'equipa', sort: 'created_at', descending: false) : [],
            'articles' => $site ? $this->list($site, 'artigos', sort: 'published_at', limit: 3, include: ['autor']) : [],
            'contacts' => $site ? $this->single($site, 'contactos') : null,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function single(Site $site, string $handle): ?array
    {
        return $this->list($site, $handle, sort: 'created_at', limit: 1)[0] ?? null;
    }

    /**
     * Published entries of a collection, shaped like the public API returns them.
     *
     * @param  list<string>  $include
     * @return list<array<string, mixed>>
     */
    private function list(Site $site, string $handle, string $sort, int $limit = 12, array $include = [], bool $descending = true): array
    {
        $collection = $site->collections()->where('handle', $handle)->with('fields')->first();
        if (! $collection instanceof ContentCollection) {
            return [];
        }

        $entries = $collection->entries()->published()->orderBy($sort, $descending ? 'desc' : 'asc')->orderBy('id')->limit($limit)->get();
        $presenter = (new EntryPresenter($collection, [], $include))->load($entries);

        return $entries->map(fn ($entry) => $presenter->present($entry))->all();
    }
}
