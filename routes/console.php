<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Scheduled entries: announce them (webhooks) when their publish date arrives.
Schedule::command('cms:publish-scheduled')->everyMinute()->withoutOverlapping();

// Media trash: files deleted in the admin leave the disk after 30 days.
Schedule::command('cms:media-purge')->daily()->withoutOverlapping();

// Activity log: failed sign-ins (they keep the email that was tried) leave after 90 days.
Schedule::command('cms:activity-purge')->daily()->withoutOverlapping();
