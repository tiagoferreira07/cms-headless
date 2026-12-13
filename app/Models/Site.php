<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Site extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = ['name', 'slug', 'domains', 'settings'];

    protected $attributes = ['domains' => '[]', 'settings' => '{}'];

    /** The settings are read through their own route (GET …/settings, for those who manage the site) and the public API. */
    protected $hidden = ['settings'];

    protected function casts(): array
    {
        return ['domains' => 'array', 'settings' => 'array'];
    }

    /**
     * Each install of the CMS serves one client site. Returns it, creating it on first use
     * with the name from config('cms.site.name').
     */
    public static function current(): self
    {
        return static::query()->oldest()->first()
            ?? static::create(['name' => config('cms.site.name'), 'slug' => Str::slug(config('cms.site.name')) ?: 'site']);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    public function collections(): HasMany
    {
        return $this->hasMany(ContentCollection::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    public function webhooks(): HasMany
    {
        return $this->hasMany(Webhook::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class);
    }

    public function activity(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /** Messages sent through the site's forms (the contact form). */
    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }
}
