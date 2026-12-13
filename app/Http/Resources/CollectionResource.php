<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Carbon;

/** A collection (content type) with its fields and, in the list, how many entries it has. */
#[PreserveKeys]
class CollectionResource extends JsonResource
{
    /**
     * @return array{id: string, site_id: string, name: string, handle: string, kind: string, settings: array<string, mixed>, created_at: ?Carbon, updated_at: ?Carbon, entries_count: int|MissingValue, fields: AnonymousResourceCollection|MissingValue}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_id' => $this->site_id,
            'name' => $this->name,
            'handle' => $this->handle,
            'kind' => $this->kind,
            'settings' => $this->settings,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'entries_count' => $this->whenCounted('entries'),
            'fields' => FieldResource::collection($this->whenLoaded('fields')),
        ];
    }
}
