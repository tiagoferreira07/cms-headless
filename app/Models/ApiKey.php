<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ApiKey extends Model
{
    public const ABILITIES = ['read', 'preview'];

    protected $fillable = ['name', 'abilities', 'expires_at'];

    protected $hidden = ['key_hash'];

    protected $attributes = ['abilities' => '["read"]'];

    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * Create a key for a site. Returns the model and the plain key,
     * which is shown once and never stored.
     *
     * @return array{0: self, 1: string}
     */
    public static function generate(Site $site, string $name, array $abilities = ['read'], ?Carbon $expiresAt = null): array
    {
        $prefix = 'cms_'.Str::lower(Str::random(8));
        $plain = $prefix.'_'.Str::random(40);

        $key = new self(['name' => $name, 'abilities' => array_values($abilities), 'expires_at' => $expiresAt]);
        $key->site()->associate($site);
        $key->prefix = $prefix;
        $key->key_hash = self::hash($plain);
        $key->save();

        return [$key, $plain];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function findActive(string $plain): ?self
    {
        $key = self::where('key_hash', self::hash($plain))->with('site')->first();

        return $key && $key->isActive() && $key->site ? $key : null;
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function allows(string $ability): bool
    {
        return in_array($ability, $this->abilities ?? [], true);
    }
}
