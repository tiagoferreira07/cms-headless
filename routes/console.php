<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Scheduled entries: announce them (webhooks) when their publish date arrives.
Schedule::command('cms:publish-scheduled')->everyMinute()->withoutOverlapping();
