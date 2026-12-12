<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Entry extends Model
{
    use HasUuids, SoftDeletes;

    public const STATUSES = ['draft', 'published', 'archived'];

    protected $fillable = ['status', 'slug', 'data', 'published_at'];

    protected $attributes = ['status' => 'draft', 'data' => '{}'];

    protected function casts(): array
    {
        return ['data' => 'array', 'published_at' => 'datetime', 'published_event_at' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(ContentCollection::class, 'collection_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(EntryRevision::class)->latest('id');
    }

    /** Published and with a publish date that has arrived. */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }
}
