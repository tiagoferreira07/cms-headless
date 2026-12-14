<?php

namespace App\Models;

use App\Notifications\ResetPassword;
use App\Support\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Whether signing in asks for a code from the authenticator app (set up and confirmed: App\Support\TwoFactor).
     * It does not read the secret, so it still answers after the APP_KEY changed (and cms:two-factor-off works).
     */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    public function sites(): BelongsToMany
    {
        return $this->belongsToMany(Site::class)->withPivot('role')->withTimestamps();
    }

    public function roleIn(Site $site): ?string
    {
        if ($this->is_super_admin) {
            return Role::OWNER;
        }

        return $this->sites()->whereKey($site->getKey())->first()?->pivot->role;
    }

    /** Ability is one of Role::VIEW, Role::EDIT, Role::MANAGE. */
    public function canInSite(Site $site, string $ability): bool
    {
        $role = $this->roleIn($site);

        return $role !== null && Role::allows($role, $ability);
    }

    /**
     * Signs the user out of their other devices after a password change: deletes their API tokens and,
     * with the database session driver, their other sessions. Sessions kept in other stores (file, redis)
     * end on their next request, because Sanctum's AuthenticateSession sees that the password changed.
     */
    public function endOtherSessions(?string $keepSessionId = null, ?int $keepTokenId = null): void
    {
        $this->tokens()->when($keepTokenId, fn ($query, int $id) => $query->whereKeyNot($id))->delete();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $this->getKey())
                ->when($keepSessionId, fn ($query, string $id) => $query->where('id', '!=', $id))
                ->delete();
        }
    }

    /** The link points to the panel's own screen; see App\Notifications\ResetPassword. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPassword($token));
    }
}
