<?php

namespace App\Http\Middleware;

use App\Services\PreLaunch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes the public booking form and its endpoints while pre-launch mode is
 * on (see App\Services\PreLaunch). Enforced on the server, so a request sent
 * straight to an endpoint is refused too. Staff are let through to test.
 */
class EnsureBookingOpen
{
    public function __construct(private PreLaunch $preLaunch)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->preLaunch->blocksPublicBooking($request->user())) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => $this->preLaunch->message(),
                'prelaunch' => true,
            ], 503);
        }

        return response()->view('booking.coming-soon', [
            'message' => $this->preLaunch->message(),
        ], 503);
    }
}
