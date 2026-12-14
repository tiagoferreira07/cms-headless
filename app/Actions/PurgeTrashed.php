<?php

namespace App\Actions;

use App\Blocks\BlockRegistry;
use App\Fields\FieldTypes;
use App\Models\Entry;
use App\Models\Media;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Support\Activity;
use App\Support\ImageVariants;
use App\Support\MediaUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * "Apagar de vez": takes a page, an entry or a file out of the trash for good (the admin's "Caixote").
 *
 *  - page:  its versions go with it; sub-pages still in the trash lose their parent, and come back at the top
 *           of the tree;
 *  - entry: its versions go with it; entries and page blocks that name it in a relation field drop its id, so they can
 *           still be saved (they already did not show it, since it was in the trash);
 *  - page or entry: menu items that link to it go, and their sub-items take their place, as when a menu is saved;
 *  - file:  see media().
 *
 * No webhook: "*.deleted" went out when it was moved to the trash, and nothing changes now for the site or the
 * public API.
 */
final class PurgeTrashed
{
    public function __construct(private MediaUsage $usage, private BlockRegistry $blocks, private Activity $activity) {}

    public function __invoke(Site $site, Page|Entry|Media $item, ?User $user): void
    {
        DB::transaction(function () use ($site, $item, $user) {
            match (true) {
                $item instanceof Page => $this->page($item),
                $item instanceof Entry => $this->entry($item),
                default => $this->media($item),
            };

            $this->activity->record($site, $user, match (true) {
                $item instanceof Page => 'page.purged',
                $item instanceof Entry => 'entry.purged',
                default => 'media.purged',
            }, $item);
        });
    }

    /**
     * The file of a media row in the trash leaves the disk, once the transaction (if any) is committed. The row goes
     * too, unless a page, an entry (also one in the trash, which can be restored) or the settings still name it: then
     * it stays with file_deleted_at (out of the trash, cannot be restored), so that content still knows the id was a
     * deleted file and drops it the next time it is saved (FieldTypes::withoutMissingReferences).
     * cms:media-purge calls this every day for files 30 days in the trash, and for those rows, until nothing
     * names them.
     *
     * @return bool Whether the row went too.
     */
    public function media(Media $media): bool
    {
        if ($media->file_deleted_at === null) {
            [$disk, $paths] = [$media->disk, [$media->path, ...ImageVariants::paths($media)]];
            DB::afterCommit(fn () => Storage::disk($disk)->delete($paths));
        }

        if ($media->site === null || $this->usage->of($media->site, $media, includeTrashed: true) === []) {
            $media->forceDelete();

            return true;
        }

        if ($media->file_deleted_at === null) {
            $media->forceFill(['file_deleted_at' => now()])->saveQuietly();
        }

        return false;
    }

    private function page(Page $page): void
    {
        $this->dropMenuLinks('page_id', $page->id);
        // Pages with sub-pages outside the trash cannot be deleted, so only sub-pages in the trash are left.
        Page::onlyTrashed()->where('parent_id', $page->id)->update(['parent_id' => null]);
        $page->forceDelete();
    }

    private function entry(Entry $entry): void
    {
        $this->dropMenuLinks('entry_id', $entry->id);
        $this->dropRelationsTo($entry);
        $entry->forceDelete();
    }

    /**
     * Menu items that link to the page or entry go, and their sub-items take their place (SaveMenu does the same
     * when the editor saves a menu with a link to the trash). Left as they were, they would keep the type "page"
     * without a page (the foreign key empties page_id), and the menu could no longer be saved.
     */
    private function dropMenuLinks(string $column, string $id): void
    {
        foreach (MenuItem::where($column, $id)->pluck('id') as $itemId) {
            // Read again: removing an earlier item may have moved this one up.
            $item = MenuItem::findOrFail($itemId);
            MenuItem::where('parent_id', $item->id)->update(['parent_id' => $item->parent_id]);
            $item->delete();
        }
    }

    /**
     * Entries (in the trash too) and page blocks (also those in a page's draft) that name the entry in a relation field
     * lose its id, without a new version and without changing their "updated" date: saving them would do the same
     * (withoutMissingReferences), and what they show does not change. Without this, they would fail validation once the entry is gone for good.
     * The same portable LIKE as MediaUsage finds the candidates; the field types decide.
     */
    private function dropRelationsTo(Entry $entry): void
    {
        $pattern = '%'.strtolower($entry->id).'%';

        Entry::withTrashed()
            ->where('site_id', $entry->site_id)
            ->whereKeyNot($entry->id)
            ->whereRaw('LOWER(CAST(data AS TEXT)) LIKE ?', [$pattern])
            ->with('collection.fields')
            ->lazyById(100)
            ->each(function (Entry $other) use ($entry) {
                $data = FieldTypes::withoutIds($other->collection->fields, $other->data ?? [], 'relation', [$entry->id]);
                if ($data !== $other->data) {
                    $other->timestamps = false;
                    $other->data = $data;
                    $other->saveQuietly();
                }
            });

        $withoutEntry = fn (array $blocks): array => array_map(function (mixed $block) use ($entry) {
            $type = is_array($block) ? ($block['type'] ?? null) : null;
            if (! is_string($type) || ! $this->blocks->has($type) || ! is_array($block['data'] ?? null)) {
                return $block;
            }
            $block['data'] = FieldTypes::withoutIds($this->blocks->get($type)->fieldModels(), $block['data'], 'relation', [$entry->id]);

            return $block;
        }, $blocks);

        // The changes kept by "Gravar" on a live page (Page::$draft) are published later: they lose the id too.
        Page::withTrashed()
            ->where('site_id', $entry->site_id)
            ->where(fn ($query) => $query->whereRaw('LOWER(CAST(blocks AS TEXT)) LIKE ?', [$pattern])
                ->orWhereRaw('LOWER(CAST(draft AS TEXT)) LIKE ?', [$pattern]))
            ->lazyById(100)
            ->each(function (Page $page) use ($withoutEntry) {
                $blocks = $withoutEntry($page->blocks ?? []);
                $draft = $page->draft;
                if (is_array($draft['blocks'] ?? null)) {
                    $draft['blocks'] = $withoutEntry($draft['blocks']);
                }

                if ($blocks !== $page->blocks || $draft !== $page->draft) {
                    $page->timestamps = false;
                    $page->forceFill(['blocks' => $blocks, 'draft' => $draft])->saveQuietly();
                }
            });
    }
}
