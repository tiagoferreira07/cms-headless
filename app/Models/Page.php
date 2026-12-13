<?php

namespace App\Models;

use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A page of the client's site, built from blocks (components) and placed in a tree.
 *
 * blocks: ordered list of {id, type, data, hidden}; see App\Blocks\BlockRegistry.
 * seo:    {title, description, image, noindex}
 */
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    public const STATUSES = ['draft', 'published', 'archived'];

    protected $fillable = ['title', 'slug', 'template', 'status', 'blocks', 'seo', 'sort_order', 'published_at'];

    protected $hidden = ['published_event_at'];

    protected $attributes = ['status' => 'draft', 'template' => 'default', 'slug' => '', 'blocks' => '[]', 'seo' => '{}'];

    protected function casts(): array
    {
        return [
            'blocks' => 'array',
            'seo' => 'array',
            'sort_order' => 'integer',
            'published_at' => 'datetime',
            'published_event_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PageRevision::class)->latest('id');
    }

    /** Published and with a publish date that has arrived. */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isLive(): bool
    {
        return ! $this->trashed()
            && $this->status === 'published'
            && $this->published_at !== null
            && $this->published_at->lte(now());
    }

    public function isHome(): bool
    {
        return $this->path === '/';
    }
}
