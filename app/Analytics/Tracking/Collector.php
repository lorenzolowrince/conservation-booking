<?php

namespace App\Analytics\Tracking;

use App\Analytics\Models\Event;
use App\Analytics\Models\PageView;
use App\Analytics\Models\Session;
use App\Analytics\Models\Visitor;
use App\Analytics\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checks and records one hit from /a/script.js.
 *
 * Payload (JSON): s tracking ID; k kind (pv page view, ev event, en
 * engagement); u page URL; r referrer; t title; p page view client ID;
 * v persistent visitor ID (only with consent); n event name; d event
 * properties; e engaged seconds; m touch screen; wd automated browser.
 *
 * Returns [HTTP status, reason]. 202 = accepted (also for quietly dropped
 * bot traffic, so bots learn nothing).
 */
class Collector
{
    public function __construct(private readonly GeoLookup $geo) {}

    /** @return array{0: int, 1: string, 2: ?Website} */
    public function collect(array $data, ?string $origin, ?string $ip, ?string $userAgent): array
    {
        $kind = $data['k'] ?? null;
        $siteId = $data['s'] ?? null;
        $url = is_string($data['u'] ?? null) ? $data['u'] : '';

        if (! is_string($siteId) || ! preg_match('/^TRK-[A-Z0-9]{12}$/', $siteId) || ! in_array($kind, ['pv', 'ev', 'en'], true)) {
            return [422, 'invalid_payload', null];
        }

        $parts = parse_url($url);
        if (strlen($url) > 2000 || ! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            return [422, 'invalid_url', null];
        }

        $website = Website::query()->receiving()->where('tracking_id', $siteId)->first();
        if (! $website) {
            return [404, 'unknown_or_inactive_site', null];
        }

        // The page, and the page that sent the request, must be on an allowed domain.
        $originHost = $origin && $origin !== 'null' ? parse_url($origin, PHP_URL_HOST) : null;
        if (! $website->allowsHost($parts['host']) || ($originHost && ! $website->allowsHost($originHost))) {
            return [403, 'domain_not_allowed', $website];
        }

        if (RateLimiter::tooManyAttempts('analytics-site:'.$website->id, (int) config('analytics.rate_limit.per_website'))) {
            return [429, 'rate_limited', $website];
        }
        RateLimiter::hit('analytics-site:'.$website->id, 60);

        if (UserAgent::isBot($userAgent) || ! empty($data['wd'])) {
            $this->countFiltered($website, 'bot');

            return [202, 'filtered', $website];
        }

        $now = Carbon::now();
        $path = $this->path($parts);

        $result = DB::transaction(function () use ($website, $kind, $data, $parts, $path, $ip, $userAgent, $now) {
            $visitor = $this->visitor($website, $data['v'] ?? null, $ip, $userAgent, $now);
            $session = $this->currentSession($visitor, $now);

            if ($kind === 'en') {
                return $session ? $this->engagement($session, $data, $now) : 'no_session';
            }

            $session ??= $this->startSession($website, $visitor, $data, $parts, $path, $ip, $userAgent, $now);

            return $kind === 'pv'
                ? $this->pageView($session, $data, $path, $now)
                : $this->event($session, $data, $path, $now);
        });

        if (! $website->last_event_at || $website->last_event_at->lt($now->copy()->subMinute())) {
            $website->forceFill(['last_event_at' => $now])->saveQuietly();
        }

        return [$result === 'ok' ? 202 : 422, $result, $website];
    }

    /**
     * With consent the browser sends a random ID (kept on the device) so
     * return visits are recognised. Without it, the ID is a hash of the
     * website, the day, the IP address and the browser, with the app's
     * secret key: it changes every day and cannot be turned back into an IP.
     */
    private function visitor(Website $website, mixed $persistentId, ?string $ip, ?string $ua, Carbon $now): Visitor
    {
        $key = (string) config('app.key');
        $persistent = is_string($persistentId) && preg_match('/^[a-z0-9]{16,64}$/', $persistentId);
        $hash = $persistent
            ? hash_hmac('sha256', 'p|'.$website->id.'|'.$persistentId, $key)
            : hash_hmac('sha256', 'd|'.$website->id.'|'.$now->toDateString().'|'.$ip.'|'.$ua, $key);

        $visitor = Visitor::query()->createOrFirst(
            ['website_id' => $website->id, 'visitor_hash' => $hash],
            ['is_persistent' => $persistent, 'first_seen_at' => $now, 'last_seen_at' => $now, 'sessions_count' => 0],
        );

        // Consent given just now: today's visits so far belong to this ID too,
        // so the visit carries on instead of starting again as a new visitor.
        if ($persistent && $visitor->wasRecentlyCreated) {
            $daily = Visitor::query()
                ->where('website_id', $website->id)
                ->where('visitor_hash', hash_hmac('sha256', 'd|'.$website->id.'|'.$now->toDateString().'|'.$ip.'|'.$ua, $key))
                ->first();
            if ($daily) {
                Session::query()->where('visitor_id', $daily->id)->update(['visitor_id' => $visitor->id]);
                $visitor->forceFill(['first_seen_at' => $daily->first_seen_at, 'sessions_count' => $daily->sessions_count])->save();
                $daily->delete();
            }
        }

        // Kept roughly up to date without a write on every hit.
        if (! $visitor->wasRecentlyCreated && $visitor->last_seen_at->lt($now->copy()->subMinute())) {
            $visitor->last_seen_at = $now;
            $visitor->saveQuietly();
        }

        return $visitor;
    }

    private function currentSession(Visitor $visitor, Carbon $now): ?Session
    {
        return Session::query()
            ->where('visitor_id', $visitor->id)
            ->where('last_activity_at', '>=', $now->copy()->subMinutes((int) config('analytics.session_timeout')))
            ->latest('last_activity_at')
            ->lockForUpdate()
            ->first();
    }

    private function startSession(Website $website, Visitor $visitor, array $data, array $parts, string $path, ?string $ip, ?string $ua, Carbon $now): Session
    {
        parse_str($parts['query'] ?? '', $query);
        $query = array_filter($query, 'is_string');

        $referrer = is_string($data['r'] ?? null) ? parse_url($data['r'], PHP_URL_HOST) : null;
        if ($referrer && $website->allowsHost($referrer)) {
            $referrer = null; // a link from the website itself
        }
        [$sourceType, $referrerDomain] = SourceClassifier::classify($referrer ?: null, $query);

        $agent = UserAgent::parse($ua, ! empty($data['m']));
        $geo = $this->geo->lookup($ip);
        $utm = fn (string $k) => isset($query[$k]) && trim($query[$k]) !== '' ? mb_substr(trim($query[$k]), 0, 150) : null;

        $isNew = $visitor->sessions_count === 0;
        $visitor->sessions_count++;
        $visitor->last_seen_at = $now;
        $visitor->save();

        return Session::create([
            'website_id' => $website->id,
            'visitor_id' => $visitor->id,
            'started_at' => $now,
            'last_activity_at' => $now,
            'landing_path' => $path,
            'exit_path' => $path,
            'country' => $geo['country'] ?? null,
            'continent' => $geo['continent'] ?? null,
            'device' => $agent->device,
            'browser' => $agent->browser,
            'os' => $agent->os,
            'source_type' => $sourceType,
            'referrer_domain' => $referrerDomain ? mb_substr($referrerDomain, 0, 190) : null,
            'utm_source' => $utm('utm_source'),
            'utm_medium' => $utm('utm_medium'),
            'utm_campaign' => $utm('utm_campaign'),
            'utm_term' => $utm('utm_term'),
            'utm_content' => $utm('utm_content'),
            'is_new' => $isNew,
            'is_bounce' => true,
        ]);
    }

    private function pageView(Session $session, array $data, string $path, Carbon $now): string
    {
        $clientId = is_string($data['p'] ?? null) && preg_match('/^[a-z0-9]{8,16}$/', $data['p']) ? $data['p'] : null;
        $title = is_string($data['t'] ?? null) ? trim(mb_substr(strip_tags($data['t']), 0, 300)) : null;

        PageView::create([
            'website_id' => $session->website_id,
            'session_id' => $session->id,
            'client_id' => $clientId,
            'path' => $path,
            'title' => $title ?: null,
            'viewed_at' => $now,
        ]);

        $session->page_views++;
        $session->exit_path = $path;
        $this->touch($session, $now);

        return 'ok';
    }

    private function event(Session $session, array $data, string $path, Carbon $now): string
    {
        $name = is_string($data['n'] ?? null) ? trim($data['n']) : '';
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:\- ]{0,63}$/', $name)) {
            return 'invalid_event_name';
        }

        Event::create([
            'website_id' => $session->website_id,
            'session_id' => $session->id,
            'name' => $name,
            'path' => $path,
            'properties' => PropertySanitiser::clean($data['d'] ?? null, (int) config('analytics.max_properties')),
            'occurred_at' => $now,
        ]);

        $session->events_count++;
        $this->touch($session, $now);

        return 'ok';
    }

    /** Time the page was visible, sent when the visitor leaves or hides it. */
    private function engagement(Session $session, array $data, Carbon $now): string
    {
        $clientId = $data['p'] ?? null;
        $seconds = is_numeric($data['e'] ?? null) ? max(0, min(1800, (int) $data['e'])) : null;
        if (! is_string($clientId) || $seconds === null) {
            return 'invalid_engagement';
        }

        PageView::query()
            ->where('session_id', $session->id)
            ->where('client_id', $clientId)
            ->where('engaged_seconds', '<', $seconds)
            ->update(['engaged_seconds' => $seconds]);

        $this->touch($session, $now);

        return 'ok';
    }

    private function touch(Session $session, Carbon $now): void
    {
        $session->last_activity_at = $now;
        $session->duration_seconds = max($session->duration_seconds, (int) $session->started_at->diffInSeconds($now, true));
        // A bounce is a visit with a single page view and nothing else done.
        $session->is_bounce = $session->page_views <= 1 && $session->events_count === 0;
        $session->save();
    }

    /** Path only: query strings can hold personal data, and fragments are not pages. */
    private function path(array $parts): string
    {
        $path = '/'.ltrim(mb_scrub(rawurldecode($parts['path'] ?? '/'), 'UTF-8'), '/');

        return mb_substr($path, 0, 500);
    }

    private function countFiltered(Website $website, string $reason): void
    {
        $date = now()->toDateString();
        $updated = DB::table('analytics_daily_filtered')
            ->where(['website_id' => $website->id, 'date' => $date, 'reason' => $reason])
            ->increment('hits');

        if (! $updated) {
            DB::table('analytics_daily_filtered')->insertOrIgnore(['website_id' => $website->id, 'date' => $date, 'reason' => $reason, 'hits' => 1]);
        }
    }
}
