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

// Store the day's occupancy forecast so its accuracy can be measured later
// (Admin > Occupancy & Forecasting, docs/occupancy-forecasting.md).
Schedule::command('occupancy:snapshot')
    ->dailyAt('01:15')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/occupancy.log'));

// Send booking emails that could not go out straight away (mail server
// unreachable). Hostinger has no long-running worker, so drain the queue
// once a minute and stop.
Schedule::command('queue:work --stop-when-empty --tries=5 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/queue.log'));

// Copies of MyKad / passport uploaded on the customised tour form but never
// used for a booking (docs/customised-tours.md).
Artisan::command('guests:prune-documents', function () {
    $this->info(app(\App\Services\GuestDocuments::class)->prune().' pending guest document(s) deleted.');
})->purpose('Delete guest identity documents uploaded more than a day ago but never used');

Schedule::command('guests:prune-documents')->hourly()->withoutOverlapping();

// Website analytics: refresh the DB-IP country database each month, and
// fetch it straight away if it is missing (docs/analytics.md).
Schedule::command('analytics:geo-update')
    ->monthlyOn(5, '03:40')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/analytics.log'));
Schedule::command('analytics:geo-update --if-missing')
    ->dailyAt('03:50')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/analytics.log'));
