<?php

namespace App\Actions;

use App\Fields\FieldTypes;
use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Field;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a menu. When "items" is sent, it replaces the whole tree:
 * items with a known id are updated, items with any other id (the editor uses "new-…") are created,
 * and items left out are deleted. parent_id may point to the id of any item in the same request.
 */
final class SaveMenu
{
    public const MAX_DEPTH = 3;

    public const MAX_ITEMS = 500;

    /**
     * @param  array<string, mixed>  $input  handle, name, items: [{id, parent_id, label, type, page_id, entry_id, url, open_in_new_tab, sort_order}]
     *
     * @throws ValidationException
     */
    public function __invoke(Site $site, ?Menu $menu, array $input): Menu
    {
        // Items that link to a page or an entry in the trash still validate (the editor sends back what it read
        // after a page was deleted), and are left out once the tree is checked: see withoutDeadLinks.
        $deleted = $this->deletedTargets($site, is_array($input['items'] ?? null) ? array_slice($input['items'], 0, self::MAX_ITEMS) : []);
        $inSite = fn (string $table, array $trashed) => Rule::exists($table, 'id')->where('site_id', $site->id)
            ->where(fn ($query) => $query->whereNull('deleted_at')->orWhereIn('id', $trashed));

        $valid = Validator::make($input, [
            'handle' => [$menu ? 'sometimes' : 'required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_-]*\z/',
                Rule::unique('menus', 'handle')->where('site_id', $site->id)->ignore($menu?->id)],
            'name' => [$menu ? 'sometimes' : 'required', 'string', 'max:255'],
            'items' => ['sometimes', 'array', 'list', 'max:'.self::MAX_ITEMS],
            // Text or a number (the editor sends "new-…" for new items): never a list or an object.
            'items.*.id' => ['required', 'distinct', 'regex:/^[A-Za-z0-9_-]{1,64}\z/'],
            'items.*.parent_id' => ['present', 'nullable', 'regex:/^[A-Za-z0-9_-]{1,64}\z/'],
            'items.*.label' => ['required', 'string', 'max:255'],
            'items.*.type' => ['required', Rule::in(MenuItem::TYPES)],
            // A page or entry left over from the link's previous type is ignored, not checked.
            'items.*.page_id' => ['exclude_unless:items.*.type,page', 'nullable', 'required_if:items.*.type,page', 'uuid', $inSite('pages', $deleted['page'])],
            'items.*.entry_id' => ['exclude_unless:items.*.type,entry', 'nullable', 'required_if:items.*.type,entry', 'uuid', $inSite('entries', $deleted['entry'])],
            'items.*.open_in_new_tab' => ['sometimes', 'boolean'],
            'items.*.sort_order' => ['sometimes', 'integer', 'min:0'],
        ] + FieldTypes::valueRules(new Field(['handle' => 'url', 'label' => 'URL', 'type' => 'link']), new ContentCollection, 'items.*.'))->after(function ($validator) use ($input) {
            foreach ($input['items'] ?? [] as $i => $item) {
                if (($item['type'] ?? null) === 'url' && empty($item['url'])) {
                    $validator->errors()->add("items.$i.url", 'Indique o endereço desta ligação.');
                }
            }
        })->validate();

        if (isset($valid['items'])) {
            $this->checkTree($valid['items']);
            $valid['items'] = $this->withoutDeadLinks($valid['items'], $deleted);
        }

        return DB::transaction(function () use ($site, $menu, $valid) {
            $menu ??= tap(new Menu, fn (Menu $new) => $new->site_id = $site->id);
            $menu->fill(array_intersect_key($valid, array_flip(['handle', 'name'])))->save();

            if (isset($valid['items'])) {
                $this->replaceItems($menu, $valid['items']);
            }

            return $menu->load('items');
        });
    }

    /**
     * The ids of the pages and entries in the site's trash that the items link to.
     *
     * @param  array<int, mixed>  $items
     * @return array{page: list<string>, entry: list<string>}
     */
    private function deletedTargets(Site $site, array $items): array
    {
        $targets = ['page' => [], 'entry' => []];
        foreach ($items as $item) {
            [$type, $id] = self::linkOf($item);
            if ($type !== null && Str::isUuid($id)) {
                $targets[$type][] = $id;
            }
        }

        return [
            'page' => $targets['page'] === [] ? [] : Page::onlyTrashed()->where('site_id', $site->id)->whereIn('id', $targets['page'])->pluck('id')->map(fn ($id) => (string) $id)->all(),
            'entry' => $targets['entry'] === [] ? [] : Entry::onlyTrashed()->where('site_id', $site->id)->whereIn('id', $targets['entry'])->pluck('id')->map(fn ($id) => (string) $id)->all(),
        ];
    }

    /**
     * The checked tree without the items that link to a deleted page or entry; their children move up to the
     * removed item's place. The editor can then save a menu again after a page in it was deleted.
     * checkTree has already refused loops, so climbing the parents always ends.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array{page: list<string>, entry: list<string>}  $deleted
     * @return list<array<string, mixed>>
     */
    private function withoutDeadLinks(array $items, array $deleted): array
    {
        $removed = [];
        foreach ($items as $i => $item) {
            [$type, $id] = self::linkOf($item);
            if ($type !== null && in_array($id, $deleted[$type], true)) {
                $removed[(string) $item['id']] = $item['parent_id'];
                unset($items[$i]);
            }
        }

        foreach ($items as $i => $item) {
            $parent = $item['parent_id'];
            while ($parent !== null && array_key_exists((string) $parent, $removed)) {
                $parent = $removed[(string) $parent];
            }
            $items[$i]['parent_id'] = $parent;
        }

        return array_values($items);
    }

    /**
     * The kind ("page" or "entry") and the id an item links to, or [null, ''] for any other item,
     * including one whose values are not text (validation answers those).
     *
     * @return array{0: 'page'|'entry'|null, 1: string}
     */
    private static function linkOf(mixed $item): array
    {
        $type = is_array($item) ? ($item['type'] ?? null) : null;
        if (! in_array($type, ['page', 'entry'], true) || ! is_string($item[$type.'_id'] ?? null)) {
            return [null, ''];
        }

        return [$type, $item[$type.'_id']];
    }

    /** @param  list<array<string, mixed>>  $items */
    private function checkTree(array $items): void
    {
        $parents = [];
        foreach ($items as $item) {
            $parents[(string) $item['id']] = $item['parent_id'] === null ? null : (string) $item['parent_id'];
        }

        foreach ($items as $i => $item) {
            $depth = 0;
            for ($id = (string) $item['id']; $id !== null; $id = $parents[$id]) {
                if (! array_key_exists($id, $parents)) {
                    throw ValidationException::withMessages(["items.$i.parent_id" => 'O item de cima não está neste menu.']);
                }
                if (++$depth > self::MAX_DEPTH) {
                    throw ValidationException::withMessages(["items.$i.parent_id" => 'Um menu pode ter até '.self::MAX_DEPTH.' níveis, e um item não pode ficar dentro de si próprio.']);
                }
            }
        }
    }

    /** @param  list<array<string, mixed>>  $items */
    private function replaceItems(Menu $menu, array $items): void
    {
        $existing = $menu->items()->get()->keyBy(fn (MenuItem $item) => (string) $item->id);
        $saved = [];

        foreach ($items as $position => $item) {
            $model = $existing[(string) $item['id']] ?? new MenuItem;
            $model->menu_id = $menu->id;
            $model->fill([
                'parent_id' => null,
                'label' => $item['label'],
                'type' => $item['type'],
                'page_id' => $item['type'] === 'page' ? $item['page_id'] : null,
                'entry_id' => $item['type'] === 'entry' ? $item['entry_id'] : null,
                'url' => $item['type'] === 'url' ? $item['url'] : null,
                'open_in_new_tab' => $item['open_in_new_tab'] ?? false,
                'sort_order' => $item['sort_order'] ?? $position,
            ])->save();
            $saved[(string) $item['id']] = $model;
        }

        foreach ($items as $item) {
            if ($item['parent_id'] !== null) {
                $saved[(string) $item['id']]->update(['parent_id' => $saved[(string) $item['parent_id']]->id]);
            }
        }

        $keep = array_map(fn (MenuItem $item) => $item->id, $saved);
        $menu->items()->whereNotIn('id', $keep ?: [0])->delete();
    }
}
