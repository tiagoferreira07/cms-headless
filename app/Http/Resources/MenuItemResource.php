<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** A link in a menu: to a page, to an entry or to a URL. */
#[PreserveKeys]
class MenuItemResource extends JsonResource
{
    /**
     * @return array{id: int, menu_id: int, parent_id: ?int, label: string, type: string, page_id: ?string, entry_id: ?string, url: ?string, open_in_new_tab: bool, sort_order: int, created_at: ?Carbon, updated_at: ?Carbon}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'menu_id' => $this->menu_id,
            'parent_id' => $this->parent_id,
            'label' => $this->label,
            'type' => $this->type,
            'page_id' => $this->page_id,
            'entry_id' => $this->entry_id,
            'url' => $this->url,
            'open_in_new_tab' => $this->open_in_new_tab,
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
