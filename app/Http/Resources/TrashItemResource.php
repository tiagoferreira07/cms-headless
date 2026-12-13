<?php

namespace App\Http\Resources;

use App\Models\Entry;
use App\Models\Media;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Carbon;

/**
 * A line of the trash (GET …/trash): a page, an entry or a file, with what the "Caixote" screen shows.
 * Pages need "parent" loaded with trashed parents, entries need "collection.fields" (for the label).
 *
 * @property Page|Entry|Media $resource
 */
#[PreserveKeys]
class TrashItemResource extends JsonResource
{
    /**
     * @return array{type: 'page'|'entry'|'media', id: string, label: string, deleted_at: ?Carbon, path?: string, status?: string, parent?: array{id: string, title: string, in_trash: bool}|MissingValue|null, slug?: ?string, collection?: array{id: string, name: string}|MissingValue, url?: string, mime_type?: string, size?: int, purge_at?: ?Carbon}
     */
    public function toArray(Request $request): array
    {
        return match (true) {
            $this->resource instanceof Page => [
                'type' => 'page',
                'id' => $this->id,
                'label' => $this->title,
                'deleted_at' => $this->deleted_at,
                'path' => $this->path,
                'status' => $this->status,
                'parent' => $this->whenLoaded('parent', fn (Page $parent) => [
                    'id' => $parent->id, 'title' => $parent->title, 'in_trash' => $parent->trashed(),
                ]),
            ],
            $this->resource instanceof Entry => [
                'type' => 'entry',
                'id' => $this->id,
                'label' => $this->resource->label(),
                'deleted_at' => $this->deleted_at,
                'slug' => $this->slug,
                'status' => $this->status,
                'collection' => $this->whenLoaded('collection', fn ($collection) => ['id' => $collection->id, 'name' => $collection->name]),
            ],
            default => [
                'type' => 'media',
                'id' => $this->id,
                'label' => $this->filename,
                'deleted_at' => $this->deleted_at,
                'url' => $this->resource->url(),
                'mime_type' => $this->mime_type,
                'size' => $this->size,
                // When cms:media-purge takes the file off the disk (it runs at midnight).
                'purge_at' => $this->deleted_at?->copy()->addDays((int) config('cms.media.trash_days')),
            ],
        };
    }
}
