<?php

namespace App\Analytics\Http;

use App\Analytics\Tracking\Collector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /a/event: receives hits from /a/script.js on any registered website.
 * Runs without sessions, cookies or CSRF (see routes/analytics.php). The
 * script sends the JSON as text/plain, so browsers need no CORS preflight.
 */
class CollectController
{
    public function __invoke(Request $request, Collector $collector): JsonResponse
    {
        if (! config('analytics.enabled')) {
            return $this->respond($request, 503, 'disabled');
        }

        $body = $request->getContent();
        if (strlen($body) > (int) config('analytics.max_payload')) {
            return $this->respond($request, 413, 'payload_too_large');
        }

        $data = json_decode($body, true);
        if (! is_array($data)) {
            return $this->respond($request, 422, 'invalid_json');
        }

        [$status, $reason, $website] = $collector->collect(
            $data,
            $request->headers->get('Origin'),
            $request->ip(),
            $request->userAgent(),
        );

        // Debug mode in the script reads the reply, which needs CORS for other sites.
        $origin = $request->headers->get('Origin');
        $allowOrigin = $website && $origin && $website->allowsHost(parse_url($origin, PHP_URL_HOST)) ? $origin : null;

        return $this->respond($request, $status, $reason, $allowOrigin);
    }

    /** CORS preflight, for sites that send the events with fetch() and JSON. */
    public function preflight(): Response
    {
        return response('', 204, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'POST',
            'Access-Control-Allow-Headers' => 'Content-Type',
            'Access-Control-Max-Age' => '86400',
        ]);
    }

    private function respond(Request $request, int $status, string $reason, ?string $allowOrigin = null): JsonResponse
    {
        $response = response()->json(['ok' => $status === 202, 'result' => $reason], $status, [
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
        if ($allowOrigin) {
            $response->headers->set('Access-Control-Allow-Origin', $allowOrigin);
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }
}
