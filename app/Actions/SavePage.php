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
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Creates or updates a page: validates its fields, blocks and SEO, builds its path from its parent,
 * keeps the paths of its sub-pages in step, records a revision and sends the page webhooks.
 * The admin API, the demo seeder and the tests all save pages through here.
 *
 * A page that is live keeps what the site shows: a save that sends neither "status" nor "published_at" ("Gravar"
 * in the editor) puts the title, template, blocks and SEO in the page's draft, and the site goes on showing the
 * published ones. A save with a status ("Publicar", "Despublicar", "Arquivar", a schedule) moves the draft, with what
 * it sends on top, into the page. The address, the parent and the order apply at once, as before. A save that only
 * changes the draft leaves updated_at alone: the sitemap's lastmod and the public API's updated_at follow the site.
 *
 * Two people on one page: a save that sends "edit_version" (the editor always does) is refused with 409 when the
 * page changed since that version, so nobody overwrites someone else's work without knowing.
 */
final class SavePage
{
    public const KEEP_REVISIONS = 50;

    /** First path segments the site cannot use, because the app answers them itself. */
    public const RESERVED_SLUGS = ['admin', 'api', 'preview', 'up', 'storage', 'build', 'formularios', 'sitemap.xml', 'robots.txt'];

    public function __construct(private BlockValidator $blocks, private WebhookEvents $events, private Activity $activity) {}

    /**
     * @param  array<string, mixed>  $input  title, slug, parent_id, template, status, published_at, sort_order, blocks, seo, edit_version
     *
     * @throws ValidationException
     * @throws HttpException 409 when edit_version is not the page's current one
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
            'edit_version' => ['sometimes', 'integer', 'min:0'],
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
        $toDraft = $wasLive && ! array_key_exists('status', $valid) && ! array_key_exists('published_at', $valid);

        $content = array_intersect_key($valid, array_flip(['title', 'template']));
        if ($blocks !== null) {
            $content['blocks'] = $blocks;
        }
        if (array_key_exists('seo', $valid)) {
            $content['seo'] = $this->cleanSeo($valid['seo']);
        }

        return DB::transaction(function () use ($site, $page, $valid, $content, $parent, $slug, $path, $user, $wasLive, $toDraft) {
            $isNew = ! $page->exists;
            if (! $isNew && array_key_exists('edit_version', $valid)) {
                $this->ensureUnchangedSince($page, (int) $valid['edit_version']);
            }
            $oldPath = $page->path;
            $hadDraft = $page->draft !== null;
            $before = $page->workingContent();

            $page->fill(array_intersect_key($valid, array_flip(['status', 'published_at', 'sort_order'])));
            $page->parent_id = $parent?->id;
            $page->slug = $slug;
            $page->path = $path;
            if ($toDraft) {
                $this->keepInDraft($page, $content, $user);
            } else {
                // The draft (if any) with what this save sends on top becomes the page.
                $page->forceFill(array_replace($page->workingContent(), $content));
                $page->draft = null;
            }
            if ($page->status === 'published' && ! $page->published_at) {
                $page->published_at = now();
            }

            // Only the draft changed: the site did not, so neither do updated_at and updated_by (the draft has saved_by).
            if ($toDraft && array_diff(array_keys($page->getDirty()), ['draft']) === []) {
                $page->timestamps = false;
            } else {
                $page->updated_by = $user?->id;
            }
            $page->save();
            $page->timestamps = true;
            $changes = $this->activity->changedFields($page);
            $liveChanged = $isNew || array_diff($changes['fields'] ?? [], ['draft']) !== [];

            if (! $isNew && $oldPath !== $path) {
                $this->movePaths($page);
            }

            // The version as the editor now shows it: the draft's, marked "draft", while there is one.
            $working = $page->workingContent();
            $page->revisions()->create([
                'status' => $page->draft !== null ? 'draft' : $page->status,
                'title' => $working['title'], 'blocks' => $working['blocks'], 'seo' => $working['seo'], 'user_id' => $user?->id,
            ]);
            self::pruneRevisions($page);

            // A save that only changed the draft of a live page changes nothing on the site: no webhook.
            if (! $toDraft || $liveChanged) {
                $this->events->page($isNew ? 'page.created' : 'page.updated', $page);
                $this->events->pageVisibility($page, $wasLive);
            }

            $action = match (true) {
                $isNew => 'page.created',
                ! $wasLive && $page->isLive() => 'page.published',
                $wasLive && ! $page->isLive() => 'page.unpublished',
                $hadDraft && ! $toDraft && $page->isLive() => 'page.published',
                $toDraft && ! $liveChanged => 'page.draft_saved',
                default => 'page.updated',
            };
            $before['seo'] = $this->cleanSeo($before['seo'] ?? []);
            $draftFields = array_keys(array_filter($content, fn ($value, $field) => ! self::sameContent($before[$field], $value), ARRAY_FILTER_USE_BOTH));
            $this->activity->record($site, $user, $action, $page, match ($action) {
                'page.created' => [],
                'page.draft_saved' => ['fields' => $draftFields],
                default => $changes,
            });

            return $page->refresh();
        });
    }

    /**
     * Refuses the save when the page changed after the version the editor opened (someone else saved it). The row is
     * locked until the end of the save, so two saves sent at the same moment cannot both pass.
     */
    private function ensureUnchangedSince(Page $page, int $version): void
    {
        $current = (int) Page::withTrashed()->whereKey($page->getKey())->lockForUpdate()->value('edit_version');
        if ($current !== $version) {
            throw new HttpException(409, 'Outra pessoa gravou esta página depois de a abrir. Recarregue a página para ver a versão atual; as suas alterações ficam guardadas neste navegador.');
        }
    }

    /**
     * Puts what this save sends into the draft of a live page. A draft that ends up the same as what the site
     * shows (every change undone) is dropped.
     *
     * @param  array<string, mixed>  $content
     */
    private function keepInDraft(Page $page, array $content, ?User $user): void
    {
        if ($content === []) {
            return;
        }

        $working = array_replace($page->workingContent(), $content);
        $live = $page->liveContent();
        // A page saved without SEO has "seo": {}, and the editor always sends the four SEO fields.
        [$working['seo'], $live['seo']] = [$this->cleanSeo($working['seo'] ?? []), $this->cleanSeo($live['seo'] ?? [])];

        $page->draft = self::sameContent($working, $live)
            ? null
            : [...array_replace($page->workingContent(), $content), 'saved_at' => now()->toIso8601String(), 'saved_by' => $user?->id];
    }

    /**
     * Whether two values of a page's content are the same: strictly ("10" is not "10.0", null is not ""), and
     * whatever the order of the keys of an object (PostgreSQL's jsonb keeps its own order). Lists keep their order.
     */
    public static function sameContent(mixed $a, mixed $b): bool
    {
        return self::canonical($a) === self::canonical($b);
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::canonical(...), $value);
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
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

    /** Keeps the newest KEEP_REVISIONS versions of the page. */
    public static function pruneRevisions(Page $page): void
    {
        $keep = $page->revisions()->limit(self::KEEP_REVISIONS)->pluck('id');
        $page->revisions()->whereNotIn('id', $keep)->delete();
    }
}
