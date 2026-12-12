<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A content type created in the admin ("Projects", "Blog posts"...).
 * Named ContentCollection so it does not clash with Laravel's Collection class.
 */
class ContentCollection extends Model
{
    use HasUuids;

    public const KINDS = ['collection', 'singleton'];

    protected $table = 'collections';

    protected $fillable = ['name', 'handle', 'kind', 'settings'];

    protected $attributes = ['kind' => 'collection', 'settings' => '{}'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function fields(): HasMany
    {
        return $this->hasMany(Field::class, 'collection_id')->orderBy('sort_order')->orderBy('id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'collection_id');
    }

    public function isSingleton(): bool
    {
        return $this->kind === 'singleton';
    }
}
