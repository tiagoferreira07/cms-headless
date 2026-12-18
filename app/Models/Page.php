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
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A page of the client's site, built from blocks (components) and placed in a tree.
 *
 * blocks: ordered list of {id, type, data, hidden}; see App\Blocks\BlockRegistry.
 * seo:    {title, description, image, noindex}
 * edit_version: goes up on every change; the editor sends it back so a save never overwrites someone else's.
 * draft:  while the page is live, what "Gravar" kept and the site does not show yet: {title, template, blocks, seo,
 *         saved_at, saved_by}, or null. "Publicar" moves it into the columns above (App\Actions\SavePage).
 */
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    public const STATUSES = ['draft', 'published', 'archived'];

    /** The fields that wait in the draft while the page is live. The address and the place in the tree do not. */
    public const DRAFT_FIELDS = ['title', 'template', 'blocks', 'seo'];

    protected $fillable = ['title', 'slug', 'template', 'status', 'blocks', 'seo', 'sort_order', 'published_at'];

    protected $hidden = ['published_event_at', 'draft'];

    protected $attributes = ['status' => 'draft', 'template' => 'default', 'slug' => '', 'blocks' => '[]', 'seo' => '{}'];

    protected function casts(): array
    {
        return [
            'blocks' => 'array',
            'seo' => 'array',
            'draft' => 'array',
            'sort_order' => 'integer',
            'edit_version' => 'integer',
            'published_at' => 'datetime',
            'published_event_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Every change, whoever makes it (editor, API, a restore, the trash): the editor's "Gravar" checks this.
        static::updating(function (Page $page) {
            $page->edit_version = (int) $page->getOriginal('edit_version') + 1;
        });
    }

    /**
     * Refuses a change (409) when the page changed after the version the editor opened: someone else saved it. Call
     * it inside the transaction: the row stays locked until the end, so two saves at the same moment cannot both pass.
     * This model must also be the current version (not loaded before another save in the meantime).
     *
     * @throws HttpException
     */
    public function ensureUnchangedSince(int $version): void
    {
        $current = (int) self::withTrashed()->whereKey($this->getKey())->lockForUpdate()->value('edit_version');
        if ($current !== $version || (int) $this->edit_version !== $version) {
            throw new HttpException(409, 'Outra pessoa gravou esta página depois de a abrir. Recarregue a página para ver a versão atual; as suas alterações ficam guardadas neste navegador.');
        }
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

    /**
     * Title, template, blocks and SEO as the site shows them.
     *
     * @return array{title: string, template: string, blocks: list<array<string, mixed>>, seo: array<string, mixed>}
     */
    public function liveContent(): array
    {
        return ['title' => $this->title, 'template' => $this->template, 'blocks' => $this->blocks ?? [], 'seo' => $this->seo ?? []];
    }

    /**
     * Title, template, blocks and SEO as the editor shows them: the draft's, when there is one.
     *
     * @return array{title: string, template: string, blocks: list<array<string, mixed>>, seo: array<string, mixed>}
     */
    public function workingContent(): array
    {
        return array_replace($this->liveContent(), array_intersect_key($this->draft ?? [], array_flip(self::DRAFT_FIELDS)));
    }

    /** A copy of the page with the draft in place, for the signed preview. Never saved. */
    public function withDraftApplied(): static
    {
        $copy = clone $this;
        if ($this->draft !== null) {
            $copy->forceFill($this->workingContent());
        }

        return $copy;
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
