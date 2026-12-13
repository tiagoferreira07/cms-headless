<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Carbon;

/**
 * A site in the admin API. The settings stay out: they have their own route (…/settings), only for those who manage the site.
 * The counts come only when the controller asked for them (withCount / loadCount).
 */
#[PreserveKeys]
class SiteResource extends JsonResource
{
    /**
     * @return array{id: string, name: string, slug: string, domains: list<string>, created_at: ?Carbon, updated_at: ?Carbon, deleted_at: ?Carbon, collections_count: int|MissingValue, entries_count: int|MissingValue, media_count: int|MissingValue}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'domains' => $this->domains,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'collections_count' => $this->whenCounted('collections'),
            'entries_count' => $this->whenCounted('entries'),
            'media_count' => $this->whenCounted('media'),
        ];
    }
}
