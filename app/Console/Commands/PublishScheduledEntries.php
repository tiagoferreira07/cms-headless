<?php

namespace App\Console\Commands;

use App\Models\Entry;
use App\Webhooks\WebhookEvents;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cms:publish-scheduled')]
#[Description('Send "entry.published" for scheduled entries whose publish date has arrived')]
class PublishScheduledEntries extends Command
{
    public function handle(WebhookEvents $events): int
    {
        $count = 0;

        Entry::query()
            ->published()
            ->where(fn ($q) => $q->whereNull('published_event_at')->orWhereColumn('published_event_at', '<', 'published_at'))
            ->with('collection', 'site')
            ->chunkById(100, function ($entries) use ($events, &$count) {
                foreach ($entries as $entry) {
                    $entry->published_event_at = null; // force the event
                    $events->entryVisibility($entry, false);
                    $count++;
                }
            });

        $this->info("Announced $count entries.");

        return self::SUCCESS;
    }
}
