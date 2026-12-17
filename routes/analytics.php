<?php

use App\Analytics\Http\CollectController;
use Illuminate\Support\Facades\Route;

/*
| Website analytics receiving endpoint. Loaded by AnalyticsServiceProvider
| outside the "web" group: no session, cookies or CSRF, so it stays fast
| and other websites can post to it. The script is public/a/script.js.
*/

Route::post('/a/event', CollectController::class)
    ->middleware('throttle:analytics-collect')
    ->name('analytics.collect');

Route::options('/a/event', [CollectController::class, 'preflight']);
