<?php

namespace App\Support;

use App\Blocks\BlockRenderer;
use App\Models\Field;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Site;
use App\Settings\SiteSettings;
use Illuminate\Support\Collection;

/**
 * What the public site and the public API show: published pages by path, menus as trees, and the site settings.
 * Media ids come back as media objects; links to unpublished or deleted pages are left out.
 */
final class SiteContent
{
    public function __construct(private BlockRenderer $blocks, private SiteSettings $settings) {}

    /** The page at $path that visitors can see (or, in preview, any page there that is not archived). */
    public function page(Site $site, string $path, bool $preview = false): ?Page
    {
        return $site->pages()
            ->where('path', self::normalizePath($path))
            ->when($preview, fn ($q) => $q->where('status', '!=', 'archived'), fn ($q) => $q->published())
            ->first();
    }

    /** "servicos/web/" → "/servicos/web"; "" → "/". */
    public static function normalizePath(string $path): string
    {
        return '/'.trim($path, '/');
    }

    /** Menu handles the site layout shows: the header and the footer. */
    public const LAYOUT_MENUS = ['topo', 'rodape'];

    /**
     * Everything the page layout (resources/views/site/<template>.blade.php) needs.
     *
     * @return array<string, mixed>
     */
    public function viewData(Page $page, bool $preview = false): array
    {
        $site = $page->site;

        return [
            'site' => $site,
            'page' => $page,
            'blocksHtml' => $this->blocks->render($site, $page->blocks ?? [], $preview),
            'preview' => $preview,
            'menus' => collect(self::LAYOUT_MENUS)->mapWithKeys(fn (string $handle) => [$handle => $this->menu($site, $handle)])->all(),
            'settings' => $this->settings($site),
        ];
    }

    /** @return array<string, mixed> */
    public function presentPage(Page $page): array
    {
        $site = $page->site;
        $seo = $this->blocks->resolveFields($site, [new Field(['handle' => 'image', 'type' => 'media'])], $page->seo ?? []);

        return [
            'id' => $page->id,
            'parent_id' => $page->parent_id,
            'title' => $page->title,
            'path' => $page->path,
            'template' => $page->template,
            'seo' => [
                'title' => $seo['title'] ?? null,
                'description' => $seo['description'] ?? null,
                'image' => $seo['image'],
                'noindex' => (bool) ($seo['noindex'] ?? false),
            ],
            'blocks' => $this->blocks->present($site, $page->blocks ?? []),
            'published_at' => $page->published_at?->toIso8601String(),
            'updated_at' => $page->updated_at?->toIso8601String(),
        ];
    }

    /**
     * A menu as a tree: [{label, url, open_in_new_tab, type, page, entry, children}].
     * Items whose page is not published (or whose entry is gone) are left out, with their sub-items.
     *
     * @return array{handle: string, name: string, items: list<array<string, mixed>>}|null
     */
    public function menu(Site $site, string $handle): ?array
    {
        $menu = $site->menus()->where('handle', $handle)->first();
        if (! $menu instanceof Menu) {
            return null;
        }

        $items = $menu->items()
            ->with(['page' => fn ($q) => $q->published(), 'entry' => fn ($q) => $q->published()->with('collection:id,handle')])
            ->get();

        return ['handle' => $menu->handle, 'name' => $menu->name, 'items' => $this->tree($items->groupBy(fn (MenuItem $item) => $item->parent_id ?? 0)->all(), 0)];
    }

    /**
     * Every setting, with media turned into media objects.
     *
     * @return array<string, mixed>
     */
    public function settings(Site $site): array
    {
        $fields = $this->settings->fields();
        $values = $this->settings->values($site);

        // Links are validated when saved; checking again here means a value stored any other way
        // can never reach the site or the API as a javascript: (or other non-web) link.
        foreach ($fields as $field) {
            if ($field->type === 'url' && ! self::isWebAddress($values[$field->handle])) {
                $values[$field->handle] = null;
            }
        }

        return $this->blocks->resolveFields($site, $fields, $values);
    }

    /** An absolute http(s) address, the only kind of link a "url" setting may hold. */
    public static function isWebAddress(mixed $value): bool
    {
        return is_string($value) && preg_match('#^https?://[^\s]+\z#i', $value) === 1;
    }

    /** @param  array<int|string, Collection<int, MenuItem>>  $byParent */
    private function tree(array $byParent, int $parentId): array
    {
        $nodes = [];
        foreach ($byParent[$parentId] ?? [] as $item) {
            $node = match ($item->type) {
                'page' => $item->page ? ['url' => url($item->page->path), 'page' => ['id' => $item->page->id, 'path' => $item->page->path]] : null,
                'entry' => $item->entry ? ['url' => null, 'entry' => [
                    'id' => $item->entry->id, 'collection' => $item->entry->collection->handle, 'slug' => $item->entry->slug,
                ]] : null,
                default => ['url' => $item->url],
            };
            if ($node === null) {
                continue;
            }

            $nodes[] = [
                'id' => $item->id,
                'label' => $item->label,
                'type' => $item->type,
                'url' => $node['url'],
                'open_in_new_tab' => $item->open_in_new_tab,
                'page' => $node['page'] ?? null,
                'entry' => $node['entry'] ?? null,
                'children' => $this->tree($byParent, $item->id),
            ];
        }

        return $nodes;
    }
}
