<?php

namespace App\Http\Resources;

use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Carbon;

/**
 * A webhook of the site, never with its secret (the controller adds it only when it is created or rotated).
 * With latestDelivery loaded (the list), last_delivery sums up the latest attempt, or is null when there was none.
 */
#[PreserveKeys]
class WebhookResource extends JsonResource
{
    /**
     * @return array{id: int, site_id: string, name: string, url: string, events: list<string>, is_active: bool, last_delivery_at: ?Carbon, last_status: ?int, created_at: ?Carbon, updated_at: ?Carbon, last_delivery: array{ok: bool, status_code: ?int, error: ?string, created_at: ?Carbon}|MissingValue|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_id' => $this->site_id,
            'name' => $this->name,
            'url' => $this->url,
            'events' => $this->events,
            'is_active' => $this->is_active,
            'last_delivery_at' => $this->last_delivery_at,
            'last_status' => $this->last_status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'last_delivery' => $this->whenLoaded('latestDelivery', fn (WebhookDelivery $delivery) => [
                'ok' => $delivery->succeeded(),
                'status_code' => $delivery->status_code,
                'error' => $delivery->error,
                'created_at' => $delivery->created_at,
            ]),
        ];
    }
}
