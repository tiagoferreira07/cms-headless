<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Carbon;

/** A saved version of an entry, with who saved it ("user" is null when the account is gone). */
#[PreserveKeys]
class EntryRevisionResource extends JsonResource
{
    /**
     * @return array{id: int, entry_id: string, status: string, data: array<string, mixed>, user_id: ?int, created_at: ?Carbon, user: UserSummaryResource|MissingValue|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entry_id' => $this->entry_id,
            'status' => $this->status,
            'data' => $this->data,
            'user_id' => $this->user_id,
            'created_at' => $this->created_at,
            'user' => new UserSummaryResource($this->whenLoaded('user')),
        ];
    }
}
