<?php

namespace App\Actions;

use App\Fields\EntryDataValidator;
use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\User;
use App\Support\Activity;
use App\Webhooks\WebhookEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates an entry: validates the meta fields and the dynamic data,
 * fills slug and publish date, and records a revision.
 */
final class SaveEntry
{
    public const KEEP_REVISIONS = 50;

    public function __construct(private EntryDataValidator $validator, private WebhookEvents $events, private Activity $activity) {}

    public function __invoke(ContentCollection $collection, ?Entry $entry, array $input, ?User $user): Entry
    {
        if (! $entry && $collection->isSingleton() && $collection->entries()->exists()) {
            throw ValidationException::withMessages(['collection' => 'Este singleton já tem o seu registo: altere esse registo.']);
        }

        $meta = Validator::make($input, [
            'status' => ['sometimes', Rule::in(Entry::STATUSES)],
            'slug' => ['sometimes', 'nullable', 'string', 'max:200', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*\z/',
                // Entries in the trash do not hold their slug (see RestoreTrashed).
                Rule::unique('entries', 'slug')->where('collection_id', $collection->id)->withoutTrashed()->ignore($entry?->id)],
            'published_at' => ['sometimes', 'nullable', 'date'],
            'data' => [$entry ? 'sometimes' : 'present', 'array'],
        ])->validate();

        $data = array_merge($entry?->data ?? [], $meta['data'] ?? []);
        $clean = $this->validator->validate($collection, $data, $entry);

        $wasLive = $entry !== null && $this->events->isLive($entry);

        return DB::transaction(function () use ($collection, $entry, $meta, $clean, $user, $wasLive) {
            $isNew = $entry === null;
            $entry ??= tap(new Entry, function (Entry $e) use ($collection, $user) {
                $e->site_id = $collection->site_id;
                $e->collection_id = $collection->id;
                $e->created_by = $user?->id;
            });

            $entry->data = $clean;
            $entry->fill(array_intersect_key($meta, array_flip(['status', 'published_at'])));

            if (array_key_exists('slug', $meta)) {
                $entry->slug = $meta['slug'];
            } elseif (! $entry->exists && ! $collection->isSingleton()) {
                $entry->slug = $this->slugFrom($collection, $clean);
            }

            if ($entry->status === 'published' && ! $entry->published_at) {
                $entry->published_at = now();
            }

            $entry->updated_by = $user?->id;
            $entry->save();
            $changes = $this->activity->changedFields($entry);

            $entry->revisions()->create(['status' => $entry->status, 'data' => $entry->data, 'user_id' => $user?->id]);
            $this->pruneRevisions($entry);

            $this->events->entry($isNew ? 'entry.created' : 'entry.updated', $entry);
            $this->events->entryVisibility($entry, $wasLive);

            $isLive = $this->events->isLive($entry);
            $action = match (true) {
                $isNew => 'entry.created',
                ! $wasLive && $isLive => 'entry.published',
                $wasLive && ! $isLive => 'entry.unpublished',
                default => 'entry.updated',
            };
            $this->activity->record($collection->site, $user, $action, $entry, $isNew ? [] : $changes);

            return $entry->refresh();
        });
    }

    /** A slug free among the collection's entries (the trash holds none), from the field named in settings.slug_from, if any. */
    private function slugFrom(ContentCollection $collection, array $data): ?string
    {
        $source = $data[$collection->settings['slug_from'] ?? ''] ?? null;
        if (! is_string($source) || ($base = Str::slug($source)) === '') {
            return null;
        }

        $base = Str::limit($base, 180, '');
        $slug = $base;
        for ($i = 2; $collection->entries()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    private function pruneRevisions(Entry $entry): void
    {
        $keep = $entry->revisions()->limit(self::KEEP_REVISIONS)->pluck('id');
        $entry->revisions()->whereNotIn('id', $keep)->delete();
    }
}
