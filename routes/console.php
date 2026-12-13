<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automated backup every day at midnight
Schedule::command('backup:run --type=scheduled')
    ->dailyAt('00:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/backup.log'));

// Release inventory held by pending bookings that exceeded the hold window
Schedule::command('bookings:expire-stale')
    ->everyFiveMinutes()
    // Leave bookings alone while an update or maintenance is under way.
    ->skip(fn () => ! app(\App\Services\SystemStatus::class)->isNormal())
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/bookings-expire.log'));

// Send booking emails that could not go out straight away (mail server
// unreachable). Hostinger has no long-running worker, so drain the queue
// once a minute and stop.
Schedule::command('queue:work --stop-when-empty --tries=5 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/queue.log'));
