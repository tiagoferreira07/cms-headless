<?php

namespace App\Actions;

use App\Blocks\BlockValidator;
use App\Fields\FieldTypes;
use App\Models\Field;
use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Support\Activity;
use App\Webhooks\WebhookEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a page: validates its fields, blocks and SEO, builds its path from its parent,
 * keeps the paths of its sub-pages in step, records a revision and sends the page webhooks.
 * The admin API, the demo seeder and the tests all save pages through here.
 */
final class SavePage
{
    public const KEEP_REVISIONS = 50;

    /** First path segments the site cannot use, because the app answers them itself. */
    public const RESERVED_SLUGS = ['admin', 'api', 'preview', 'up', 'storage', 'build', 'formularios', 'sitemap.xml', 'robots.txt'];

    public function __construct(private BlockValidator $blocks, private WebhookEvents $events, private Activity $activity) {}

    /**
     * @param  array<string, mixed>  $input  title, slug, parent_id, template, status, published_at, sort_order, blocks, seo
     *
     * @throws ValidationException
     */
    public function __invoke(Site $site, ?Page $page, array $input, ?User $user): Page
    {
        if (is_array($input['seo'] ?? null)) {
            $input['seo'] = FieldTypes::withoutMissingReferences([new Field(['handle' => 'image', 'type' => 'media'])], $input['seo'], (string) $site->id);
        }

        $valid = Validator::make($input, [
            'title' => [$page ? 'sometimes' : 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:200', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            'parent_id' => ['sometimes', 'nullable', 'uuid',
                Rule::exists('pages', 'id')->where('site_id', $site->id)->whereNull('deleted_at')],
            'template' => ['sometimes', 'string', Rule::in(config('cms.pages.templates'))],
            'status' => ['sometimes', Rule::in(Page::STATUSES)],
            'published_at' => ['sometimes', 'nullable', 'date'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'blocks' => ['sometimes', 'array'],
            'seo' => ['sometimes', 'array:title,description,image,noindex'],
            'seo.title' => ['nullable', 'string', 'max:255'],
            'seo.description' => ['nullable', 'string', 'max:500'],
            'seo.image' => ['nullable', 'uuid', Rule::exists('media', 'id')->where('site_id', $site->id)->whereNull('deleted_at')],
            'seo.noindex' => ['sometimes', 'boolean'],
        ])->validate();

        $blocks = array_key_exists('blocks', $valid) ? $this->blocks->validate($site, $input['blocks']) : null;

        $page ??= tap(new Page, function (Page $new) use ($site, $user, $valid) {
            $new->site_id = $site->id;
            $new->created_by = $user?->id;
            $new->sort_order = $valid['sort_order'] ?? (int) $site->pages()->where('parent_id', $valid['parent_id'] ?? null)->max('sort_order') + 1;
        });

        $parentId = array_key_exists('parent_id', $valid) ? $valid['parent_id'] : $page->parent_id;
        $parent = $parentId ? $site->pages()->find($parentId) : null;
        $slug = array_key_exists('slug', $valid) ? (string) $valid['slug'] : ($page->exists ? $page->slug : Str::limit(Str::slug($valid['title']), 200, ''));
        $path = $this->pathFor($site, $page, $parent, $slug);

        $wasLive = $page->exists && $page->isLive();

        return DB::transaction(function () use ($site, $page, $valid, $blocks, $parent, $slug, $path, $user, $wasLive) {
            $isNew = ! $page->exists;
            $oldPath = $page->path;

            $page->fill(array_intersect_key($valid, array_flip(['title', 'template', 'status', 'published_at', 'sort_order'])));
            $page->parent_id = $parent?->id;
            $page->slug = $slug;
            $page->path = $path;
            if ($blocks !== null) {
                $page->blocks = $blocks;
            }
            if (array_key_exists('seo', $valid)) {
                $page->seo = $this->cleanSeo($valid['seo']);
            }
            if ($page->status === 'published' && ! $page->published_at) {
                $page->published_at = now();
            }

            $page->updated_by = $user?->id;
            $page->save();
            $changes = $this->activity->changedFields($page);

            if (! $isNew && $oldPath !== $path) {
                $this->movePaths($page);
            }

            $page->revisions()->create([
                'status' => $page->status, 'title' => $page->title, 'blocks' => $page->blocks, 'seo' => $page->seo, 'user_id' => $user?->id,
            ]);
            $this->pruneRevisions($page);

            $this->events->page($isNew ? 'page.created' : 'page.updated', $page);
            $this->events->pageVisibility($page, $wasLive);

            $action = match (true) {
                $isNew => 'page.created',
                ! $wasLive && $page->isLive() => 'page.published',
                $wasLive && ! $page->isLive() => 'page.unpublished',
                default => 'page.updated',
            };
            $this->activity->record($site, $user, $action, $page, $isNew ? [] : $changes);

            return $page->refresh();
        });
    }

    /** Builds the page's full path and checks it is free, not reserved, and not inside the page itself. */
    private function pathFor(Site $site, Page $page, ?Page $parent, string $slug): string
    {
        if ($parent && $page->exists && $this->isSelfOrDescendant($page, $parent)) {
            throw ValidationException::withMessages(['parent_id' => 'Uma página não pode ficar dentro de si própria nem de uma das suas subpáginas.']);
        }
        if ($parent?->isHome()) {
            throw ValidationException::withMessages(['parent_id' => 'A página inicial não pode ter subpáginas.']);
        }
        if ($slug === '' && $parent) {
            throw ValidationException::withMessages(['slug' => 'Só a página inicial (uma página de topo) pode ter o endereço vazio.']);
        }
        if ($slug === '' && $page->exists && $page->children()->exists()) {
            throw ValidationException::withMessages(['slug' => 'Uma página com subpáginas não pode ser a página inicial. Mude primeiro as subpáginas de sítio.']);
        }
        if (! $parent && in_array($slug, self::RESERVED_SLUGS, true)) {
            throw ValidationException::withMessages(['slug' => "O endereço /$slug está reservado pelo CMS."]);
        }

        $path = self::joinPath($parent?->path, $slug);

        $taken = $site->pages()->where('path', $path)->when($page->exists, fn ($q) => $q->whereKeyNot($page->id))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['slug' => "Outra página já usa o endereço $path."]);
        }

        return $path;
    }

    public static function joinPath(?string $parentPath, string $slug): string
    {
        return $parentPath === null ? '/'.$slug : rtrim($parentPath, '/').'/'.$slug;
    }

    private function isSelfOrDescendant(Page $page, Page $candidate): bool
    {
        for ($node = $candidate; $node !== null; $node = $node->parent) {
            if ($node->is($page)) {
                return true;
            }
        }

        return false;
    }

    /** After a page's path changes, rebuild its sub-pages' paths. */
    private function movePaths(Page $page): void
    {
        foreach ($page->children()->get() as $child) {
            $child->path = self::joinPath($page->path, $child->slug);
            $child->saveQuietly();
            $this->movePaths($child);
        }
    }

    /** @param  array<string, mixed>  $seo */
    private function cleanSeo(array $seo): array
    {
        return [
            'title' => $seo['title'] ?? null,
            'description' => $seo['description'] ?? null,
            'image' => $seo['image'] ?? null,
            'noindex' => (bool) ($seo['noindex'] ?? false),
        ];
    }

    private function pruneRevisions(Page $page): void
    {
        $keep = $page->revisions()->limit(self::KEEP_REVISIONS)->pluck('id');
        $page->revisions()->whereNotIn('id', $keep)->delete();
    }
}
