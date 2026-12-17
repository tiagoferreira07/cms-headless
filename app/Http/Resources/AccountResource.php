<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Attributes\PreserveKeys;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The signed-in user, for the panel ("user" in the answers of login, me and A minha conta).
 * "two_factor" says whether two-step verification is on, and "recovery_codes_left" how many recovery codes are
 * still unused (0 when it is off). Never the password, the secret or the codes themselves.
 */
#[PreserveKeys]
class AccountResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, email: string, is_super_admin: ?bool, two_factor: bool, recovery_codes_left: int, sites: Collection<int, array{id: string, name: string, role: string}>}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_super_admin' => $this->is_super_admin,
            'two_factor' => $this->hasTwoFactor(),
            'recovery_codes_left' => $this->hasTwoFactor() ? count($this->two_factor_recovery_codes ?? []) : 0,
            'sites' => $this->sites->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'role' => $s->pivot->role])->values(),
        ];
    }
}
