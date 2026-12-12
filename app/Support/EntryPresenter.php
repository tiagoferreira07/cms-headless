<?php

namespace App\Support;

use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Media;
use Illuminate\Support\Collection;

/**
 * Shapes entries for the public API: media ids become media objects,
 * relation fields listed in ?include= become the related entries (one level).
 */
final class EntryPresenter
{
    /** @var array<string, Media> */
    private array $media = [];

    /** @var array<string, Entry> */
    private array $related = [];

    public function __construct(
        private ContentCollection $collection,
        private array $only = [],      // ?fields=title,image
        private array $include = [],   // ?include=author
        private bool $preview = false,
    ) {}

    /** @param  iterable<Entry>  $entries */
    public function load(iterable $entries): self
    {
        $entries = collect($entries);
        $fields = $this->collection->fields;

        $mediaIds = $this->idsFor($entries, $fields->where('type', 'media'));
        $this->media = Media::where('site_id', $this->collection->site_id)->whereIn('id', $mediaIds)->get()->keyBy('id')->all();

        $relationFields = $fields->where('type', 'relation')->whereIn('handle', $this->include);
        $relatedIds = $this->idsFor($entries, $relationFields);
        $related = Entry::where('site_id', $this->collection->site_id)->whereIn('id', $relatedIds)
            ->when(! $this->preview, fn ($q) => $q->published())->with('collection.fields')->get();
        $this->related = $related->keyBy('id')->all();

        // media used by the related entries too
        foreach ($related as $entry) {
            $ids = $this->idsFor(collect([$entry]), $entry->collection->fields->where('type', 'media'));
            $missing = array_diff($ids, array_keys($this->media));
            if ($missing) {
                $this->media += Media::where('site_id', $this->collection->site_id)->whereIn('id', $missing)->get()->keyBy('id')->all();
            }
        }

        return $this;
    }

    public function present(Entry $entry, ?ContentCollection $collection = null, bool $nested = false): array
    {
        $collection ??= $this->collection;
        $data = [];

        foreach ($collection->fields as $field) {
            if (! $nested && $this->only && ! in_array($field->handle, $this->only, true)) {
                continue;
            }
            $value = $entry->data[$field->handle] ?? null;

            $data[$field->handle] = match ($field->type) {
                'media' => $this->mapIds($value, fn ($id) => isset($this->media[$id]) ? $this->media[$id]->toPublicArray() : null),
                'relation' => ! $nested && in_array($field->handle, $this->include, true)
                    ? $this->mapIds($value, fn ($id) => isset($this->related[$id])
                        ? $this->present($this->related[$id], $this->related[$id]->collection, true) : null)
                    : $value,
                default => $value,
            };
        }

        return array_filter([
            'id' => $entry->id,
            'slug' => $entry->slug,
            'status' => $this->preview ? $entry->status : null,
            'published_at' => $entry->published_at?->toIso8601String(),
            'created_at' => $entry->created_at?->toIso8601String(),
            'updated_at' => $entry->updated_at?->toIso8601String(),
        ], fn ($v) => $v !== null) + ['data' => $data];
    }

    private function mapIds(mixed $value, callable $map): mixed
    {
        if ($value === null) {
            return null;
        }

        return is_array($value) ? array_values(array_filter(array_map($map, $value))) : $map($value);
    }

    private function idsFor(Collection $entries, Collection $fields): array
    {
        return $entries->flatMap(fn (Entry $e) => $fields->flatMap(fn ($f) => (array) ($e->data[$f->handle] ?? [])))
            ->filter(fn ($id) => is_string($id))->unique()->values()->all();
    }
}
