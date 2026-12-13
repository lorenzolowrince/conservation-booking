<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    /**
     * Only active accounts whose role opens the admin panel get past here.
     * What they can see or change inside it is decided per permission.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->canAccessAdminPanel()) {
            abort(403, 'Access denied. Staff only area.');
        }

        return $next($request);
    }
}
