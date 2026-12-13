<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** An entry of a collection, with its data as stored (keys and all). */
#[PreserveKeys]
class EntryResource extends JsonResource
{
    /**
     * @return array{id: string, site_id: string, collection_id: string, status: string, slug: ?string, data: array<string, mixed>, published_at: ?Carbon, created_by: ?int, updated_by: ?int, created_at: ?Carbon, updated_at: ?Carbon, deleted_at: ?Carbon}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_id' => $this->site_id,
            'collection_id' => $this->collection_id,
            'status' => $this->status,
            'slug' => $this->slug,
            'data' => $this->data,
            'published_at' => $this->published_at,
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
        ];
    }
}
