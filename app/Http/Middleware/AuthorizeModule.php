<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * "can.module:rates" needs rates.view to read (GET/HEAD) and rates.edit for
 * any change, so a long group of routes doesn't repeat the same two checks.
 */
class AuthorizeModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $action = $request->isMethodSafe() ? 'view' : 'edit';
        Gate::authorize("{$module}.{$action}");

        return $next($request);
    }
}
