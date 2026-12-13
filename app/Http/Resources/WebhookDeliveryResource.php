<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** One attempt to deliver an event to a webhook, for the delivery log. */
#[PreserveKeys]
class WebhookDeliveryResource extends JsonResource
{
    /**
     * @return array{id: int, webhook_id: int, delivery_id: string, event: string, payload: array<string, mixed>, attempt: int, status_code: ?int, response_body: ?string, error: ?string, duration_ms: ?int, created_at: ?Carbon}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'webhook_id' => $this->webhook_id,
            'delivery_id' => $this->delivery_id,
            'event' => $this->event,
            'payload' => $this->payload,
            'attempt' => $this->attempt,
            'status_code' => $this->status_code,
            'response_body' => $this->response_body,
            'error' => $this->error,
            'duration_ms' => $this->duration_ms,
            'created_at' => $this->created_at,
        ];
    }
}
