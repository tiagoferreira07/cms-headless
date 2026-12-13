<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Carbon;

/** A menu of the site with all its items as a flat list; the admin builds the tree from parent_id. */
#[PreserveKeys]
class MenuResource extends JsonResource
{
    /**
     * @return array{id: int, site_id: string, handle: string, name: string, created_at: ?Carbon, updated_at: ?Carbon, items: AnonymousResourceCollection|MissingValue}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_id' => $this->site_id,
            'handle' => $this->handle,
            'name' => $this->name,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'items' => MenuItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
