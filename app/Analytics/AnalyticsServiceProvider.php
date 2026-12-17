<?php

namespace App\Analytics;

use App\Analytics\Console\UpdateGeoDatabase;
use App\Analytics\Tracking\GeoLookup;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Website analytics module. See docs/analytics.md. */
class AnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GeoLookup::class, fn () => new GeoLookup((string) config('analytics.geo.path')));
    }

    public function boot(): void
    {
        RateLimiter::for('analytics-collect', fn (Request $request) => Limit::perMinute((int) config('analytics.rate_limit.per_ip'))
            ->by('analytics-ip:'.$request->ip())
            ->response(fn () => response()->json(['ok' => false, 'result' => 'rate_limited'], 429)));

        $this->loadRoutesFrom(base_path('routes/analytics.php'));

        if ($this->app->runningInConsole()) {
            $this->commands([UpdateGeoDatabase::class]);
        }
    }
}
