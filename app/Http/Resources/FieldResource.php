<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** A field of a collection, as the collection builder and the entry form read it. */
#[PreserveKeys]
class FieldResource extends JsonResource
{
    /**
     * @return array{id: int, collection_id: string, handle: string, label: string, type: string, options: array<string, mixed>, is_required: bool, is_unique: bool, sort_order: int, created_at: ?Carbon, updated_at: ?Carbon}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'collection_id' => $this->collection_id,
            'handle' => $this->handle,
            'label' => $this->label,
            'type' => $this->type,
            'options' => $this->options,
            'is_required' => $this->is_required,
            'is_unique' => $this->is_unique,
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
