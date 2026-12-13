<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** An admin account, for the super admin's Utilizadores screen. Never the password or the remember token. */
#[PreserveKeys]
class UserResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, email: string, email_verified_at: ?Carbon, is_super_admin: ?bool, created_at: ?Carbon, updated_at: ?Carbon}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified_at' => $this->email_verified_at,
            'is_super_admin' => $this->is_super_admin,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
