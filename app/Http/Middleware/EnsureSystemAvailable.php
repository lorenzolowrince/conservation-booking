<?php

namespace App\Http\Middleware;

use App\Services\SystemStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pauses booking while a system update or maintenance is under way, on the
 * server, so direct requests to the booking endpoints are refused too.
 *
 *   system.available:public  public booking routes: paused in every state but normal
 *   system.available:admin   admin booking changes: paused during an update or after a failure
 */
class EnsureSystemAvailable
{
    public function __construct(private SystemStatus $status)
    {
    }

    public function handle(Request $request, Closure $next, string $audience = 'public'): Response
    {
        $blocked = $audience === 'admin'
            ? $this->status->blocksAdminBooking()
            : $this->status->blocksPublicBooking();

        if (! $blocked) {
            return $next($request);
        }

        $notice = $this->status->publicNotice();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => $notice['message'],
                'state' => $this->status->state(),
                'blocked' => true,
            ], 503, ['Retry-After' => '30']);
        }

        if ($audience === 'admin') {
            return back()->withInput()->with('error',
                'Booking changes are paused while the system is being updated (' . SystemStatus::LABELS[$this->status->state()] . '). See System Status.');
        }

        return response()->view('system.maintenance', [
            'state' => $this->status->state(),
            'title' => $notice['title'],
            'message' => $notice['message'],
        ], 503, ['Retry-After' => '30']);
    }
}
