<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Carbon;

/** A saved version of a page, with who saved it ("user" is null when the account is gone). */
#[PreserveKeys]
class PageRevisionResource extends JsonResource
{
    /**
     * @return array{id: int, page_id: string, status: string, title: string, blocks: list<array<string, mixed>>, seo: array<string, mixed>, user_id: ?int, created_at: ?Carbon, user: UserSummaryResource|MissingValue|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'page_id' => $this->page_id,
            'status' => $this->status,
            'title' => $this->title,
            'blocks' => $this->blocks,
            'seo' => $this->seo,
            'user_id' => $this->user_id,
            'created_at' => $this->created_at,
            'user' => new UserSummaryResource($this->whenLoaded('user')),
        ];
    }
}
