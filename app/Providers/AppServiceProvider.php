<?php

namespace App\Providers;

use App\Listeners\RecordAuthenticationEvents;
use App\Models\User;
use App\Services\AccessControl;
use App\Support\Access\Catalogue;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One status lookup per request (reset between requests and jobs).
        $this->app->scoped(\App\Services\SystemStatus::class);
        $this->app->scoped(\App\Services\PreLaunch::class);
        $this->app->singleton(\App\Services\Visits\GeoLookup::class, fn () => new \App\Services\Visits\GeoLookup((string) config('visits.geo.path')));

        // Permissions are read once per request, so a change made by a
        // Super Admin applies from the affected user's next request.
        $this->app->scoped(AccessControl::class);
        $this->app->scoped(\App\Services\Rates\PackageDisplayPrices::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Times are stored in UTC; staff and guests read them in Malaysia time.
        // Use ->toMalaysia() wherever a stored time is shown.
        \Illuminate\Support\Carbon::macro('toMalaysia', function () {
            /** @var \Illuminate\Support\Carbon $this */
            return $this->copy()->setTimezone(\App\Services\SystemStatus::DISPLAY_TIMEZONE);
        });

        // Laravel's password reset email, with our name, logo and colours.
        ResetPassword::toMailUsing(fn (User $user, string $token) => (new MailMessage)
            ->from(config('mail.from.address'), 'Borneo Refugia Adventure')
            ->subject('Reset your password')
            ->theme('brand')
            ->markdown('mail.password-reset', [
                'url' => url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)),
                'minutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
            ]));

        // Every "module.action" ability in the catalogue is decided by the
        // access-control service: role defaults, area assignments and
        // per-user overrides. The optional argument is the area, or any
        // record that belongs to an area (booking, package, quotation...).
        Gate::before(function (?User $user, string $ability, array $arguments = []) {
            if (! Catalogue::exists($ability)) {
                return null;
            }

            return app(AccessControl::class)->allows($user, $ability, $arguments[0] ?? null);
        });

        Event::listen(Login::class, [RecordAuthenticationEvents::class, 'login']);
        Event::listen(Logout::class, [RecordAuthenticationEvents::class, 'logout']);
        Event::listen(Failed::class, [RecordAuthenticationEvents::class, 'failed']);
    }
}
