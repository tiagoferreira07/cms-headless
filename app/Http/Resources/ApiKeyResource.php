<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** An API key of the site: the prefix identifies it, the hash never leaves the server. */
#[PreserveKeys]
class ApiKeyResource extends JsonResource
{
    /**
     * @return array{id: int, site_id: string, name: string, prefix: string, abilities: list<string>, last_used_at: ?Carbon, expires_at: ?Carbon, revoked_at: ?Carbon, created_at: ?Carbon, updated_at: ?Carbon}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_id' => $this->site_id,
            'name' => $this->name,
            'prefix' => $this->prefix,
            'abilities' => $this->abilities,
            'last_used_at' => $this->last_used_at,
            'expires_at' => $this->expires_at,
            'revoked_at' => $this->revoked_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
