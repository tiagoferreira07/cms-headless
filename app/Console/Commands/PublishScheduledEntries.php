<?php

namespace App\Console\Commands;

use App\Models\Entry;
use App\Models\Page;
use App\Webhooks\WebhookEvents;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cms:publish-scheduled')]
#[Description('Send "entry.published" / "page.published" for scheduled entries and pages whose publish date has arrived')]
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

        $pages = 0;
        Page::query()
            ->published()
            ->where(fn ($q) => $q->whereNull('published_event_at')->orWhereColumn('published_event_at', '<', 'published_at'))
            ->with('site')
            ->chunkById(100, function ($found) use ($events, &$pages) {
                foreach ($found as $page) {
                    $page->published_event_at = null; // force the event
                    $events->pageVisibility($page, false);
                    $pages++;
                }
            });

        $this->info("Announced $count entries and $pages pages.");

        return self::SUCCESS;
    }
}
