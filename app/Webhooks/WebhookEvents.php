<?php

namespace App\Webhooks;

use App\Jobs\SendWebhook;
use App\Models\ContentCollection;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Site;
use Illuminate\Support\Str;

/**
 * Sends CMS events to the site's webhooks. Each webhook gets a queued, signed delivery,
 * dispatched after the database transaction commits.
 *
 * Payloads carry ids and metadata only, never the content itself:
 * a receiver fetches what it needs from the public API (so drafts never leak through a webhook).
 */
final class WebhookEvents
{
    public function dispatch(Site $site, string $event, array $data): void
    {
        $webhooks = $site->webhooks()->where('is_active', true)->get()->filter->listensTo($event);

        foreach ($webhooks as $webhook) {
            SendWebhook::dispatch($webhook, $event, [
                'id' => (string) Str::uuid(),
                'event' => $event,
                'occurred_at' => now()->toIso8601String(),
                'site' => ['id' => $site->id, 'slug' => $site->slug],
                'data' => $data,
            ])->afterCommit();
        }
    }

    public function entry(string $event, Entry $entry): void
    {
        $entry->loadMissing('collection', 'site');

        $this->dispatch($entry->site, $event, ['entry' => [
            'id' => $entry->id,
            'collection' => $entry->collection->handle,
            'slug' => $entry->slug,
            'status' => $entry->status,
            'published_at' => $entry->published_at?->toIso8601String(),
        ]]);
    }

    /**
     * Sends entry.published when the entry has just become visible in the public API,
     * and entry.unpublished when it has just stopped being visible.
     */
    public function entryVisibility(Entry $entry, bool $wasLive): void
    {
        $isLive = $this->isLive($entry);

        if ($isLive && (! $wasLive || $entry->published_event_at === null)) {
            $entry->forceFill(['published_event_at' => now()])->saveQuietly();
            $this->entry('entry.published', $entry);
        } elseif (! $isLive && $wasLive) {
            $entry->forceFill(['published_event_at' => null])->saveQuietly();
            $this->entry('entry.unpublished', $entry);
        }
    }

    public function isLive(Entry $entry): bool
    {
        return ! $entry->trashed()
            && $entry->status === 'published'
            && $entry->published_at !== null
            && $entry->published_at->lte(now());
    }

    public function collection(string $event, ContentCollection $collection): void
    {
        $this->dispatch($collection->site, $event, ['collection' => [
            'id' => $collection->id, 'handle' => $collection->handle, 'kind' => $collection->kind,
        ]]);
    }

    public function media(string $event, Media $media): void
    {
        $this->dispatch($media->site, $event, ['media' => [
            'id' => $media->id, 'filename' => $media->filename, 'mime_type' => $media->mime_type,
        ]]);
    }
}
