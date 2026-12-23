<?php

namespace App\Http\Controllers;

use App\Services\Visits\Collector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /v: receives page views from public/v.js (docs/website-visits.md).
 * Runs without sessions, cookies or CSRF (see routes/web.php). The script
 * sends JSON as text/plain, which needs no CORS preflight.
 */
class VisitCollectController extends Controller
{
    public function __invoke(Request $request, Collector $collector): JsonResponse
    {
        if (! config('visits.enabled')) {
            return $this->respond(503, 'disabled');
        }

        $key = 'visits:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 120)) {
            return $this->respond(429, 'rate_limited');
        }
        RateLimiter::hit($key, 60);

        $body = $request->getContent();
        if (strlen($body) > (int) config('visits.max_payload')) {
            return $this->respond(413, 'payload_too_large');
        }

        $data = json_decode($body, true);
        if (! is_array($data)) {
            return $this->respond(422, 'invalid_json');
        }

        [$status, $reason] = $collector->collect(
            $data,
            $request->getHost(),
            $request->headers->get('Origin'),
            $request->ip(),
            $request->userAgent(),
        );

        return $this->respond($status, $reason);
    }

    private function respond(int $status, string $reason): JsonResponse
    {
        return response()->json(['ok' => $status === 202, 'result' => $reason], $status, [
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
