<?php

namespace App\Actions;

use App\Fields\EntryDataValidator;
use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Support\Activity;
use App\Webhooks\WebhookEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * "Repor": brings a page, an entry or a file back from the trash (the admin's "Caixote").
 *
 * The trash holds no addresses: while a page or an entry is in it, another one may take its path or slug.
 * Restoring it then gives it the first free one ("-2", "-3"…; a home page whose "/" is taken becomes /inicio),
 * and the answer says so. A page comes back under its parent, whose path may have changed meanwhile.
 *
 * Refused with 409, changing nothing:
 *  - a page whose parent is still in the trash: the parent comes back first;
 *  - an entry of a singleton that has another entry now;
 *  - an entry with a "Valor único na coleção" value that another entry has now.
 *
 * Webhooks see a save that brings the item back: page.updated or entry.updated, then page.published or
 * entry.published when it is visible again (as SavePage and SaveEntry do); a file sends media.uploaded, since it is
 * available again. The activity log gets page.restored, entry.restored or media.restored.
 */
final class RestoreTrashed
{
    public function __construct(private EntryDataValidator $entryData, private WebhookEvents $events, private Activity $activity) {}

    /**
     * What to tell the user, and the old and new address when it changed (null when it did not).
     *
     * @return array{message: string, address: array{from: string, to: string}|null}
     *
     * @throws HttpException 409 with a message in Portuguese
     */
    public function __invoke(Site $site, Page|Entry|Media $item, ?User $user): array
    {
        return DB::transaction(fn () => match (true) {
            $item instanceof Page => $this->page($site, $item, $user),
            $item instanceof Entry => $this->entry($site, $item, $user),
            default => $this->media($site, $item, $user),
        });
    }

    /** @return array{message: string, address: array{from: string, to: string}|null} */
    private function page(Site $site, Page $page, ?User $user): array
    {
        // The parent may be gone for good (the page then comes back at the top), but not in the trash.
        $parent = $page->parent_id === null ? null : Page::withTrashed()->where('site_id', $site->id)->find($page->parent_id);
        if ($parent?->trashed()) {
            abort(409, "A página-mãe «{$parent->title}» também está no caixote. Reponha-a primeiro.");
        }
        // A parent that has since become the home page cannot have sub-pages: the page comes back at the top.
        if ($parent?->isHome()) {
            $parent = null;
        }

        $oldPath = $page->path;
        $wanted = SavePage::joinPath($parent?->path, $page->slug);
        $reserved = $parent === null && in_array($page->slug, SavePage::RESERVED_SLUGS, true);
        $slug = $this->freePageSlug($site, $parent, $page->slug);

        $page->parent_id = $parent?->id;
        $page->setRelation('parent', $parent);
        $page->slug = $slug;
        $page->path = SavePage::joinPath($parent?->path, $slug);
        $page->restore();

        $this->events->page('page.updated', $page);
        $this->events->pageVisibility($page, false);

        $address = $oldPath === $page->path ? null : ['from' => $oldPath, 'to' => $page->path];
        $this->activity->record($site, $user, 'page.restored', $page, $address ? ['address' => $address] : []);

        return ['address' => $address, 'message' => match (true) {
            $address === null => 'Página reposta.',
            $reserved => "Página reposta com o endereço {$page->path}, porque {$wanted} está reservado pelo CMS.",
            $page->path !== $wanted => "Página reposta com o endereço {$page->path}, porque {$wanted} já está ocupado.",
            default => "Página reposta com o endereço {$page->path}.",
        }];
    }

    /** @return array{message: string, address: array{from: string, to: string}|null} */
    private function entry(Site $site, Entry $entry, ?User $user): array
    {
        $collection = $entry->loadMissing('collection.fields')->collection;

        if ($collection->isSingleton() && $collection->entries()->exists()) {
            abort(409, "«{$collection->name}» só pode ter um registo e já tem outro. Apague esse registo antes de repor este.");
        }

        $taken = array_map(fn ($field) => "«{$field->label}»", $this->entryData->takenUniqueFields($collection, $entry->data ?? [], $entry));
        if ($taken !== []) {
            abort(409, count($taken) === 1
                ? "O valor de {$taken[0]} deste registo já está a ser usado noutro registo. Mude-o nesse registo antes de repor este."
                : 'Os valores de '.implode(' e ', $taken).' deste registo já estão a ser usados noutros registos. Mude-os nesses registos antes de repor este.');
        }

        $oldSlug = $entry->slug;
        if ($oldSlug !== null) {
            $entry->slug = $this->freeEntrySlug($collection, $oldSlug);
        }
        $entry->restore();

        $this->events->entry('entry.updated', $entry);
        $this->events->entryVisibility($entry, false);

        $address = $oldSlug === $entry->slug ? null : ['from' => $oldSlug, 'to' => $entry->slug];
        $this->activity->record($site, $user, 'entry.restored', $entry, $address ? ['address' => $address] : []);

        return ['address' => $address, 'message' => $address === null
            ? 'Registo reposto.'
            : "Registo reposto com o endereço {$entry->slug}, porque {$oldSlug} já está ocupado."];
    }

    /** @return array{message: string, address: null} */
    private function media(Site $site, Media $media, ?User $user): array
    {
        $media->restore();

        $this->events->media('media.uploaded', $media);
        $this->activity->record($site, $user, 'media.restored', $media);

        return ['address' => null, 'message' => 'Ficheiro reposto.'];
    }

    /** The page's own slug if its path is free, otherwise "<slug>-2", "-3"… (a home page tries "inicio" first). */
    private function freePageSlug(Site $site, ?Page $parent, string $slug): string
    {
        $base = Str::limit($slug === '' ? 'inicio' : $slug, 190, '');
        $candidate = $slug;
        for ($i = $slug === '' ? 1 : 2; ! $this->pageSlugIsFree($site, $parent, $candidate); $i++) {
            $candidate = $i === 1 ? $base : "$base-$i";
        }

        return $candidate;
    }

    /** As SavePage checks it: the path is not used by a page outside the trash, nor reserved at the top. */
    private function pageSlugIsFree(Site $site, ?Page $parent, string $slug): bool
    {
        if ($parent === null && in_array($slug, SavePage::RESERVED_SLUGS, true)) {
            return false;
        }

        return ! $site->pages()->where('path', SavePage::joinPath($parent?->path, $slug))->exists();
    }

    private function freeEntrySlug(ContentCollection $collection, string $slug): string
    {
        $base = Str::limit($slug, 190, '');
        $candidate = $slug;
        for ($i = 2; $collection->entries()->where('slug', $candidate)->exists(); $i++) {
            $candidate = "$base-$i";
        }

        return $candidate;
    }
}
