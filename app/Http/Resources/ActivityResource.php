<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Carbon;

/**
 * A line of the activity log. collection_id comes only on the lines the controller gave it to (those about
 * an entry); "user" is null when nobody signed in did it (a failed sign-in, the scheduler) or the account is gone.
 */
#[PreserveKeys]
class ActivityResource extends JsonResource
{
    /**
     * @return array{id: int, site_id: ?string, user_id: ?int, action: string, subject_type: ?string, subject_id: ?string, subject_label: ?string, changes: array<string, mixed>, created_at: ?Carbon, collection_id: string|MissingValue|null, user: UserSummaryResource|MissingValue|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_id' => $this->site_id,
            'user_id' => $this->user_id,
            'action' => $this->action,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'subject_label' => $this->subject_label,
            'changes' => $this->changes,
            'created_at' => $this->created_at,
            'collection_id' => $this->whenHas('collection_id'),
            'user' => new UserSummaryResource($this->whenLoaded('user')),
        ];
    }
}
