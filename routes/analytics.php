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

/*
| Admin > Websites (docs/analytics.md). Every route is checked on the server
| against the analytics-website.* gates: a website the user is not allowed
| to see answers 403, whatever its ID.
*/
Route::prefix('admin/websites')->name('admin.websites.')
    ->middleware(['web', 'auth', \App\Http\Middleware\AdminMiddleware::class])
    ->group(function () {
        $c = \App\Analytics\Http\Admin\WebsiteController::class;

        Route::get('/', [$c, 'index'])->name('index')->middleware('can:analytics.view');
        Route::get('/create', [$c, 'create'])->name('create')->middleware('can:analytics-website.register');
        Route::post('/', [$c, 'store'])->name('store')->middleware('can:analytics-website.register');
        Route::get('/{website}', [$c, 'show'])->name('show')->middleware('can:analytics-website.view,website');

        $d = \App\Analytics\Http\Admin\DashboardController::class;
        Route::get('/{website}/live.json', [$d, 'live'])->name('live')->middleware(['can:analytics-website.view,website', 'throttle:30,1']);
        Route::get('/{website}/analytics/{tab?}', [$d, 'show'])->name('analytics')
            ->whereIn('tab', array_keys(\App\Analytics\Http\Admin\DashboardController::TABS))
            ->middleware('can:analytics-website.view,website');

        Route::get('/{website}/edit', [$c, 'edit'])->name('edit')->middleware('can:analytics-website.edit,website');
        Route::put('/{website}', [$c, 'update'])->name('update')->middleware('can:analytics-website.edit,website');
        Route::patch('/{website}/toggle', [$c, 'toggle'])->name('toggle')->middleware('can:analytics-website.edit,website');
        Route::post('/{website}/regenerate', [$c, 'regenerate'])->name('regenerate')->middleware('can:analytics-website.edit,website');
        Route::post('/{website}/check', [$c, 'check'])->name('check')->middleware(['can:analytics-website.edit,website', 'throttle:10,1']);
        Route::patch('/{website}/archive', [$c, 'archive'])->name('archive')->middleware('can:analytics-website.archive,website');
        Route::patch('/{website}/restore', [$c, 'restore'])->name('restore')->middleware('can:analytics-website.archive,website');
        Route::delete('/{website}', [$c, 'destroy'])->name('destroy')->middleware('can:analytics-website.archive,website');
        Route::post('/{website}/users', [$c, 'assign'])->name('users.store')->middleware('can:analytics-website.access,website');
        Route::delete('/{website}/users/{user}', [$c, 'unassign'])->name('users.destroy')->middleware('can:analytics-website.access,website');
    });
