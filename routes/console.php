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
