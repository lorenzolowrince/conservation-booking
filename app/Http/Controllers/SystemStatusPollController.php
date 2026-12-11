<?php

namespace App\Http\Controllers;

use App\Services\SystemStatus;
use Illuminate\Http\JsonResponse;

/** GET /system-status: the current state for the public site and admin panel to poll. */
class SystemStatusPollController extends Controller
{
    public function __invoke(SystemStatus $status): JsonResponse
    {
        return response()->json($status->publicPayload())
            ->header('Cache-Control', 'no-store, max-age=0');
    }
}
