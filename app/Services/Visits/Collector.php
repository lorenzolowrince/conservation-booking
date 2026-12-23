<?php

namespace App\Services\Visits;

use App\Models\SitePageView;
use App\Models\SiteVisit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Checks and records one hit from public/v.js (docs/website-visits.md).
 *
 * Payload (JSON): k kind (pv page view, en time on page); u page URL;
 * r referrer; p page view ID made by the browser; e seconds the page was
 * visible; m touch screen; wd automated browser.
 *
 * Returns [HTTP status, reason]. Bot traffic is dropped quietly with 202,
 * so bots learn nothing.
 */
class Collector
{
    public function __construct(private readonly DailySalt $salt, private readonly GeoLookup $geo)
    {
    }

    /** @return array{0: int, 1: string} */
    public function collect(array $data, string $siteHost, ?string $origin, ?string $ip, ?string $userAgent): array
    {
        $kind = $data['k'] ?? null;
        $url = is_string($data['u'] ?? null) ? $data['u'] : '';
        $parts = parse_url($url);

        if (! in_array($kind, ['pv', 'en'], true)) {
            return [422, 'invalid_payload'];
        }
        if (strlen($url) > 2000 || ! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            return [422, 'invalid_url'];
        }

        // Only pages of this website, sent from this website.
        $originHost = $origin && $origin !== 'null' ? parse_url($origin, PHP_URL_HOST) : null;
        if (! $this->sameSite($parts['host'], $siteHost) || ($originHost && ! $this->sameSite($originHost, $siteHost))) {
            return [403, 'other_site'];
        }

        if (UserAgent::isBot($userAgent) || ! empty($data['wd'])) {
            return [202, 'filtered'];
        }

        $path = $this->path($parts);
        if ($this->excluded($path)) {
            return [202, 'excluded'];
        }

        $now = Carbon::now();
        $hash = hash('sha256', $this->salt->forToday() . '|' . $ip . '|' . $userAgent);

        return DB::transaction(function () use ($kind, $data, $parts, $path, $hash, $userAgent, $siteHost, $now, $ip) {
            $visit = SiteVisit::query()
                ->where('visitor_hash', $hash)
                ->where('last_activity_at', '>=', $now->copy()->subMinutes((int) config('visits.visit_timeout')))
                ->latest('last_activity_at')
                ->lockForUpdate()
                ->first();

            if ($kind === 'en') {
                return $visit ? $this->engagement($visit, $data, $now) : [202, 'no_visit'];
            }

            $visit ??= $this->startVisit($hash, $data, $parts, $path, $userAgent, $siteHost, $now, $ip);

            return $this->pageView($visit, $data, $path, $now);
        });
    }

    private function startVisit(string $hash, array $data, array $parts, string $path, ?string $ua, string $siteHost, Carbon $now, ?string $ip): SiteVisit
    {
        parse_str($parts['query'] ?? '', $query);
        $query = array_filter($query, 'is_string');

        $referrer = is_string($data['r'] ?? null) ? parse_url($data['r'], PHP_URL_HOST) : null;
        if (! is_string($referrer) || $referrer === '' || $this->sameSite($referrer, $siteHost)) {
            $referrer = null; // none, or a link from this website itself
        }
        [$channel, $referrerDomain] = SourceClassifier::classify($referrer, $query);

        $agent = UserAgent::parse($ua, ! empty($data['m']));
        $utm = fn (string $k) => isset($query[$k]) && trim($query[$k]) !== '' ? mb_substr(trim($query[$k]), 0, 150) : null;

        return SiteVisit::create([
            'visitor_hash' => $hash,
            'started_at' => $now,
            'last_activity_at' => $now,
            'entry_path' => $path,
            'exit_path' => $path,
            'pageviews' => 0,
            'duration_seconds' => 0,
            'is_bounce' => true,
            'channel' => $channel,
            'referrer_domain' => $referrerDomain ? mb_substr($referrerDomain, 0, 190) : null,
            'utm_source' => $utm('utm_source'),
            'utm_medium' => $utm('utm_medium'),
            'utm_campaign' => $utm('utm_campaign'),
            'device' => $agent->device,
            'browser' => $agent->browser,
            'os' => $agent->os,
            'country' => $this->geo->country($ip),
        ]);
    }

    /** @return array{0: int, 1: string} */
    private function pageView(SiteVisit $visit, array $data, string $path, Carbon $now): array
    {
        SitePageView::create([
            'visit_id' => $visit->id,
            'client_id' => $this->clientId($data),
            'path' => $path,
            'viewed_at' => $now,
        ]);

        $visit->pageviews++;
        $visit->exit_path = $path;
        $visit->is_bounce = $visit->pageviews <= 1;
        $this->touch($visit, $now);

        return [202, 'ok'];
    }

    /**
     * How long the page was visible, sent when the visitor hides or leaves
     * it. Only raises the stored figure, and is capped at 30 minutes.
     *
     * @return array{0: int, 1: string}
     */
    private function engagement(SiteVisit $visit, array $data, Carbon $now): array
    {
        $clientId = $this->clientId($data);
        $seconds = is_numeric($data['e'] ?? null) ? max(0, min(1800, (int) $data['e'])) : null;
        if ($clientId === null || $seconds === null) {
            return [422, 'invalid_engagement'];
        }

        SitePageView::query()
            ->where('visit_id', $visit->id)
            ->where('client_id', $clientId)
            ->where('engaged_seconds', '<', $seconds)
            ->update(['engaged_seconds' => $seconds]);

        $this->touch($visit, $now);

        return [202, 'ok'];
    }

    private function touch(SiteVisit $visit, Carbon $now): void
    {
        $visit->last_activity_at = $now;
        $visit->duration_seconds = max($visit->duration_seconds, (int) $visit->started_at->diffInSeconds($now, true));
        $visit->save();
    }

    private function clientId(array $data): ?string
    {
        $id = $data['p'] ?? null;

        return is_string($id) && preg_match('/^[a-z0-9]{8,16}$/', $id) ? $id : null;
    }

    /** The path only: query strings can hold personal data, and fragments are not pages. */
    private function path(array $parts): string
    {
        $path = '/' . ltrim(mb_scrub(rawurldecode($parts['path'] ?? '/'), 'UTF-8'), '/');
        if (strlen($path) > 1) {
            $path = rtrim($path, '/');
        }
        foreach (config('visits.collapsed_paths') as $prefix) {
            if (str_starts_with($path, $prefix . '/')) {
                return $prefix;
            }
        }

        return mb_substr($path, 0, 255);
    }

    private function excluded(string $path): bool
    {
        foreach (config('visits.excluded_paths') as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    /** The website's own host, with or without "www.". */
    private function sameSite(string $host, string $siteHost): bool
    {
        $strip = fn (string $h) => (string) preg_replace('/^www\./', '', strtolower(rtrim($h, '.')));

        return $strip($host) === $strip($siteHost);
    }
}
