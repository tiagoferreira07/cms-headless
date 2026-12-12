<?php

namespace App\Actions;

use App\Models\Page;
use App\Models\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Moves pages in the tree (drag and drop in the admin): sets each listed page's parent and order,
 * then rebuilds every path. Refuses loops and two pages on the same address.
 */
final class ReorderPages
{
    /**
     * @param  array<string, mixed>  $input  {items: [{id, parent_id, sort_order}]}
     *
     * @throws ValidationException
     */
    public function __invoke(Site $site, array $input): void
    {
        $inSite = Rule::exists('pages', 'id')->where('site_id', $site->id)->whereNull('deleted_at');

        $valid = Validator::make($input, [
            'items' => ['required', 'array', 'min:1', 'max:1000'],
            'items.*.id' => ['required', 'uuid', 'distinct', $inSite],
            'items.*.parent_id' => ['present', 'nullable', 'uuid', $inSite],
            'items.*.sort_order' => ['required', 'integer', 'min:0'],
        ])->validate();

        /** @var array<string, Page> $pages */
        $pages = $site->pages()->get()->keyBy('id')->all();
        foreach ($valid['items'] as $item) {
            if ($item['parent_id'] && $pages[$item['parent_id']]->isHome()) {
                throw ValidationException::withMessages(['items' => 'The home page cannot have sub-pages.']);
            }
            $pages[$item['id']]->parent_id = $item['parent_id'];
            $pages[$item['id']]->sort_order = $item['sort_order'];
        }

        $paths = [];
        foreach ($pages as $page) {
            $page->path = $this->pathOf($page, $pages);
            if ($page->parent_id === null && in_array($page->slug, SavePage::RESERVED_SLUGS, true)) {
                throw ValidationException::withMessages(['items' => "The address {$page->path} is reserved by the CMS."]);
            }
            if ($page->path === '/' && $page->parent_id !== null) {
                throw ValidationException::withMessages(['items' => 'The home page cannot be placed under another page.']);
            }
            if (isset($paths[$page->path])) {
                throw ValidationException::withMessages(['items' => "Two pages would use the address {$page->path}."]);
            }
            $paths[$page->path] = true;
        }

        DB::transaction(function () use ($pages) {
            // Two passes, so swapping two addresses never trips the unique index halfway.
            foreach ($pages as $page) {
                if ($page->isDirty('path')) {
                    $page->newQuery()->whereKey($page->id)->update(['path' => 'tmp:'.$page->id]);
                }
            }
            foreach ($pages as $page) {
                if ($page->isDirty()) {
                    $page->save();
                }
            }
        });
    }

    /** @param  array<string, Page>  $pages */
    private function pathOf(Page $page, array $pages): string
    {
        $slugs = [];
        $seen = [];
        for ($node = $page; $node !== null; $node = $node->parent_id ? ($pages[$node->parent_id] ?? null) : null) {
            if (isset($seen[$node->id])) {
                throw ValidationException::withMessages(['items' => 'A page cannot be placed inside one of its own sub-pages.']);
            }
            $seen[$node->id] = true;
            array_unshift($slugs, $node->slug);
        }

        return '/'.implode('/', $slugs);
    }
}
