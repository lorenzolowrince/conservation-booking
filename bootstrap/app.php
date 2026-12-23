<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'role' => \App\Http\Middleware\EnsureRole::class,
            'system.available' => \App\Http\Middleware\EnsureSystemAvailable::class,
            'booking.open' => \App\Http\Middleware\EnsureBookingOpen::class,
            'can.module' => \App\Http\Middleware\AuthorizeModule::class,
        ]);

        // A deactivated account is signed out on its very next request.
        $middleware->web(append: [\App\Http\Middleware\EnsureAccountActive::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Record every refused request by a signed-in user (403), with the
        // URL and method, so attempts to reach other areas are visible.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 403 || ! $request->user()) {
                return null;
            }

            rescue(fn () => \App\Models\ActivityLog::record(
                \App\Models\ActivityLog::ACTION_ACCESS_DENIED,
                null,
                'Access denied: '.$request->method().' /'.ltrim($request->path(), '/'),
                ['route' => $request->route()?->getName(), 'message' => $e->getMessage() ?: null],
            ), report: false);

            return null;
        });
    })->create();
