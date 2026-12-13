<?php

namespace App\Blocks;

use App\Models\ContentCollection;
use App\Models\Site;
use App\Support\EntryPresenter;

/** Shows the latest published entries of a collection (projects, articles, team…). */
class CollectionListBlock extends Block
{
    public function type(): string
    {
        return 'collection-list';
    }

    public function name(): string
    {
        return 'Lista de coleção';
    }

    public function category(): string
    {
        return 'Coleções';
    }

    public function position(): int
    {
        return 100;
    }

    public function description(): string
    {
        return 'Os registos mais recentes de uma coleção, como trabalhos ou notícias.';
    }

    public function fields(): array
    {
        return [
            ['handle' => 'title', 'label' => 'Título', 'type' => 'text', 'options' => ['max' => 160]],
            ['handle' => 'collection', 'label' => 'Coleção (identificador)', 'type' => 'text', 'is_required' => true, 'options' => ['max' => 100]],
            ['handle' => 'limit', 'label' => 'Quantos mostrar', 'type' => 'number', 'options' => ['integer' => true, 'min' => 1, 'max' => 24]],
            ['handle' => 'layout', 'label' => 'Disposição', 'type' => 'select', 'options' => ['choices' => ['grelha', 'lista']]],
            ['handle' => 'link_label', 'label' => 'Texto do link "ver todos"', 'type' => 'text', 'options' => ['max' => 40]],
            ['handle' => 'link_url', 'label' => 'Link "ver todos"', 'type' => 'link'],
        ];
    }

    public function example(): array
    {
        return ['title' => 'Trabalhos recentes', 'collection' => 'trabalhos', 'limit' => 3, 'layout' => 'grelha'];
    }

    /** Adds $entries: the collection's latest published entries, shaped like the public API returns them. */
    public function viewData(array $data, Site $site, bool $preview): array
    {
        $collection = $site->collections()->where('handle', $data['collection'] ?? '')->with('fields')->first();
        if (! $collection instanceof ContentCollection) {
            return ['entries' => [], 'collection' => null];
        }

        $entries = $collection->entries()->published()->latest('published_at')->limit($data['limit'] ?? 6)->get();
        $presenter = (new EntryPresenter($collection))->load($entries);

        return [
            'collection' => $collection,
            'entries' => $entries->map(fn ($entry) => $presenter->present($entry))->all(),
        ];
    }
}
