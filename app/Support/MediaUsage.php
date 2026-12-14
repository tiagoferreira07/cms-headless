<?php

namespace App\Support;

use App\Blocks\BlockRegistry;
use App\Fields\FieldTypes;
use App\Models\Entry;
use App\Models\Field;
use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use App\Settings\SiteSettings;

/**
 * Where a file of the media library is used, so the admin can warn before it is deleted:
 *  - pages: media fields of the blocks (also inside repeaters, also in hidden blocks) and seo.image, in what the
 *    site shows and in the draft of a live page (changes not published yet);
 *  - entries: media fields, inside repeaters, and anywhere in the data of "blocks" fields;
 *  - the site settings (logo, icon, share image, light logo: every media field of App\Settings\SiteSettings).
 * Pages and entries in the trash are left out, unless includeTrashed: they can be restored, so a file they name
 * must keep its row when it is deleted for good (App\Actions\PurgeTrashed::media).
 *
 * Works the same on SQLite and PostgreSQL: a portable LIKE on the JSON as text finds the candidates,
 * and PHP checks that the id really is in a media field.
 */
final class MediaUsage
{
    public function __construct(private BlockRegistry $blocks, private SiteSettings $settings) {}

    /**
     * @return list<array{type: 'page'|'entry'|'settings', id: string, label: string, collection_id?: string}>
     */
    public function of(Site $site, Media $media, bool $includeTrashed = false): array
    {
        $id = strtolower((string) $media->getKey());

        return [...$this->pages($site, $id, $includeTrashed), ...$this->entries($site, $id, $includeTrashed), ...$this->settingsUsing($site, $id)];
    }

    /** @return list<array{type: 'page', id: string, label: string}> */
    private function pages(Site $site, string $id, bool $includeTrashed): array
    {
        return $site->pages()
            ->when($includeTrashed, fn ($query) => $query->withTrashed())
            ->where(fn ($query) => $query->whereRaw(self::containsSql('blocks'), [self::pattern($id)])
                ->orWhereRaw(self::containsSql('seo'), [self::pattern($id)])
                ->orWhereRaw(self::containsSql('draft'), [self::pattern($id)]))
            ->orderBy('title')
            ->get(['id', 'title', 'blocks', 'seo', 'draft'])
            ->filter(fn (Page $page) => $this->pageUses($page->blocks ?? [], $page->seo ?? [], $id)
                || ($page->draft !== null && $this->pageUses($page->draft['blocks'] ?? [], $page->draft['seo'] ?? [], $id)))
            ->map(fn (Page $page) => ['type' => 'page', 'id' => $page->id, 'label' => $page->title])
            ->values()
            ->all();
    }

    /** @return list<array{type: 'entry', id: string, collection_id: string, label: string}> */
    private function entries(Site $site, string $id, bool $includeTrashed): array
    {
        return $site->entries()
            ->when($includeTrashed, fn ($query) => $query->withTrashed())
            ->whereRaw(self::containsSql('data'), [self::pattern($id)])
            ->with('collection.fields')
            ->get()
            ->filter(fn (Entry $entry) => $this->fieldsUse($entry->collection->fields, $entry->data ?? [], $id))
            ->map(fn (Entry $entry) => [
                'type' => 'entry',
                'id' => $entry->id,
                'collection_id' => $entry->collection_id,
                'label' => $entry->label(),
            ])
            ->sortBy('label')
            ->values()
            ->all();
    }

    /** @return list<array{type: 'settings', id: string, label: string}> */
    private function settingsUsing(Site $site, string $id): array
    {
        $usage = [];
        foreach ($this->settings->fields() as $field) {
            if ($field->type === 'media' && $this->holds($site->settings[$field->handle] ?? null, $id)) {
                $usage[] = ['type' => 'settings', 'id' => $field->handle, 'label' => $field->label];
            }
        }

        return $usage;
    }

    /**
     * @param  array<int, array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $seo
     */
    private function pageUses(array $blocks, array $seo, string $id): bool
    {
        return $this->holds($seo['image'] ?? null, $id) || $this->blocksUse($blocks, $id);
    }

    /** @param  array<int, array<string, mixed>>  $blocks */
    private function blocksUse(array $blocks, string $id): bool
    {
        foreach ($blocks as $block) {
            $type = $block['type'] ?? null;
            if (is_string($type) && $this->blocks->has($type)
                && $this->fieldsUse($this->blocks->get($type)->fieldModels(), (array) ($block['data'] ?? []), $id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  iterable<Field>  $fields
     * @param  array<string, mixed>  $data
     */
    private function fieldsUse(iterable $fields, array $data, string $id): bool
    {
        foreach ($fields as $field) {
            $value = $data[$field->handle] ?? null;
            $found = match ($field->type) {
                'media' => $this->holds($value, $id),
                'repeater' => is_array($value) && collect($value)->contains(
                    fn ($item) => is_array($item) && $this->fieldsUse(FieldTypes::subFields($field), $item, $id),
                ),
                // A collection's "blocks" field keeps free-form data: any value equal to the id counts.
                'blocks' => $this->anywhere($value, $id),
                default => false,
            };
            if ($found) {
                return true;
            }
        }

        return false;
    }

    /** A media field's value: one id or a list of ids. */
    private function holds(mixed $value, string $id): bool
    {
        foreach ((array) $value as $item) {
            if (is_string($item) && strtolower($item) === $id) {
                return true;
            }
        }

        return false;
    }

    private function anywhere(mixed $value, string $id): bool
    {
        if (is_string($value)) {
            return strtolower($value) === $id;
        }

        return is_array($value) && collect($value)->contains(fn ($item) => $this->anywhere($item, $id));
    }

    /** Portable on SQLite and PostgreSQL (jsonb cast to text). The column is never user input. */
    private static function containsSql(string $column): string
    {
        return "LOWER(CAST({$column} AS TEXT)) LIKE ?";
    }

    /** A uuid has only hex digits and dashes, so nothing in it is a LIKE wildcard. */
    private static function pattern(string $id): string
    {
        return '%'.$id.'%';
    }
}
