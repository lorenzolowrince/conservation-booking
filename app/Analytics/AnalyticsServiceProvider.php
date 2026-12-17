<?php

namespace App\Analytics;

use App\Analytics\Access\WebsiteAccess;
use App\Analytics\Console\UpdateGeoDatabase;
use App\Analytics\Models\Website;
use App\Models\User;
use App\Analytics\Tracking\GeoLookup;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Website analytics module. See docs/analytics.md. */
class AnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Not shared: role answers are memoised per instance, so a fresh one per use.
        $this->app->bind(WebsiteAccess::class);
        $this->app->singleton(GeoLookup::class, fn () => new GeoLookup((string) config('analytics.geo.path')));
    }

    public function boot(): void
    {
        RateLimiter::for('analytics-collect', fn (Request $request) => Limit::perMinute((int) config('analytics.rate_limit.per_ip'))
            ->by('analytics-ip:'.$request->ip())
            ->response(fn () => response()->json(['ok' => false, 'result' => 'rate_limited'], 429)));

        // Per-website access (App\Analytics\Access\WebsiteAccess), used by the admin routes.
        $access = fn () => $this->app->make(WebsiteAccess::class);
        Gate::define('analytics-website.register', fn (User $user) => $access()->seesAll($user));
        Gate::define('analytics-website.view', fn (User $user, Website $website) => $access()->canView($user, $website));
        Gate::define('analytics-website.edit', fn (User $user, Website $website) => $access()->canEdit($user, $website));
        Gate::define('analytics-website.export', fn (User $user, Website $website) => $access()->canExport($user, $website));
        Gate::define('analytics-website.access', fn (User $user, Website $website) => $access()->canManageAccess($user, $website));
        Gate::define('analytics-website.archive', fn (User $user, Website $website) => $access()->canArchive($user, $website));

        Route::model('website', Website::class);

        $this->loadRoutesFrom(base_path('routes/analytics.php'));

        if ($this->app->runningInConsole()) {
            $this->commands([UpdateGeoDatabase::class]);
        }
    }
}
