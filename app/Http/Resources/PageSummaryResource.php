<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** A page in the flat list the admin builds the page tree from (PageController::LIST_COLUMNS). */
#[PreserveKeys]
class PageSummaryResource extends JsonResource
{
    /**
     * @return array{id: string, parent_id: ?string, title: string, slug: string, path: string, template: string, status: string, has_draft: bool, sort_order: int, published_at: ?Carbon, updated_at: ?Carbon}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'title' => $this->title,
            'slug' => $this->slug,
            'path' => $this->path,
            'template' => $this->template,
            'status' => $this->status,
            // A live page with changes kept by "Gravar" that the site does not show yet.
            'has_draft' => (bool) $this->has_draft,
            'sort_order' => $this->sort_order,
            'published_at' => $this->published_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
