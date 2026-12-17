<?php

namespace App\Analytics\Reports;

use App\Analytics\Models\Session;
use App\Analytics\Models\Website;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Figures for one website's dashboard, read straight from the recorded
 * visits: nothing is estimated or filled in. Every query starts from
 * website_id, so a report can only ever contain that website's data.
 *
 * Definitions (also on the dashboard and in docs/analytics.md):
 * - visits: sessions that started in the period;
 * - visitors: distinct visitor IDs among those visits. Without consent a
 *   visitor's ID changes every day, so over several days one person can be
 *   counted more than once;
 * - page views: pages opened in the period;
 * - bounce: a visit with one page view and nothing else done.
 */
final class Report
{
    public const FILTERS = [
        'country' => 'Country',
        'device' => 'Device',
        'browser' => 'Browser',
        'os' => 'Operating system',
        'source' => 'Traffic source',
    ];

    public const DEVICES = ['desktop' => 'Desktop', 'mobile' => 'Mobile', 'tablet' => 'Tablet'];

    /** Visits with activity this recently count as "on the website now". */
    public const LIVE_MINUTES = 5;

    /** @param array<string, string> $filters */
    public function __construct(
        public readonly Website $website,
        public readonly Period $period,
        public readonly array $filters = [],
    ) {}

    public static function fromRequest(Website $website, Request $request): self
    {
        return new self($website, Period::fromRequest($request, $website->timezone ?: 'UTC'), self::filtersFrom($request));
    }

    /** @return array<string, string> only valid values; anything else is ignored */
    public static function filtersFrom(Request $request): array
    {
        $out = [];
        foreach (array_keys(self::FILTERS) as $key) {
            $value = $request->query($key);
            if (! is_string($value) || $value === '' || mb_strlen($value) > 30) {
                continue;
            }
            $ok = match ($key) {
                'country' => preg_match('/^([A-Z]{2}|unknown)$/', $value) === 1,
                'device' => array_key_exists($value, self::DEVICES),
                'source' => array_key_exists($value, Session::SOURCES),
                default => true,
            };
            if ($ok) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    public function filterLabel(string $key, string $value): string
    {
        return match ($key) {
            'country' => $value === 'unknown' ? 'Unknown' : Places::country($value),
            'device' => self::DEVICES[$value] ?? $value,
            'source' => Session::SOURCES[$value] ?? $value,
            default => $value,
        };
    }

    // ---- Building blocks ---------------------------------------------------

    /** Visits of this website that started in the range, with the filters applied. */
    private function sessions(array $range): Builder
    {
        $q = DB::table('analytics_sessions as s')
            ->where('s.website_id', $this->website->id)
            ->where('s.started_at', '>=', $range[0])
            ->where('s.started_at', '<', $range[1]);

        return $this->applyFilters($q);
    }

    /** Page views of this website in the range (joined to their visit, for filters and visitor IDs). */
    private function pageViews(array $range): Builder
    {
        $q = DB::table('analytics_page_views as pv')
            ->join('analytics_sessions as s', 's.id', '=', 'pv.session_id')
            ->where('pv.website_id', $this->website->id)
            ->where('pv.viewed_at', '>=', $range[0])
            ->where('pv.viewed_at', '<', $range[1]);

        return $this->applyFilters($q);
    }

    private function applyFilters(Builder $q): Builder
    {
        foreach ($this->filters as $key => $value) {
            $column = ['country' => 's.country', 'device' => 's.device', 'browser' => 's.browser', 'os' => 's.os', 'source' => 's.source_type'][$key];
            $key === 'country' && $value === 'unknown' ? $q->whereNull($column) : $q->where($column, $value);
        }

        return $q;
    }

    /** SQL for the local-time bucket (hour, day or month) a timestamp falls in. */
    private function bucket(string $column, string $unit): string
    {
        $format = ['hour' => '%Y-%m-%d %H', 'day' => '%Y-%m-%d', 'month' => '%Y-%m', 'minute' => '%Y-%m-%d %H:%i'][$unit];
        $minutes = $this->period->offsetMinutes();

        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('".str_replace('%i', '%M', $format)."', {$column}, '".($minutes >= 0 ? '+' : '').$minutes." minutes')"
            : "DATE_FORMAT(DATE_ADD({$column}, INTERVAL {$minutes} MINUTE), '{$format}')";
    }

    // ---- Overview ----------------------------------------------------------

    /** @return array<string, float|int|null> */
    public function summary(array $range): array
    {
        $visits = $this->sessions($range)->selectRaw(
            'COUNT(*) as visits, COUNT(DISTINCT s.visitor_id) as visitors, AVG(s.duration_seconds) as duration,
             SUM(s.page_views) as pages, SUM(CASE WHEN s.is_bounce THEN 1 ELSE 0 END) as bounces'
        )->first();
        $newVisitors = (int) $this->sessions($range)->where('s.is_new', true)->distinct()->count('s.visitor_id');
        $visitors = (int) $visits->visitors;
        $count = (int) $visits->visits;

        return [
            'views' => $this->pageViews($range)->count(),
            'visitors' => $visitors,
            'visits' => $count,
            'duration' => $count ? (float) $visits->duration : null,
            'pages_per_visit' => $count ? (int) $visits->pages / $count : null,
            'bounce_rate' => $count ? (int) $visits->bounces / $count * 100 : null,
            'new' => $newVisitors,
            'returning' => max(0, $visitors - $newVisitors),
        ];
    }

    /**
     * This period, the one before and the change in per cent (null when the
     * earlier figure is 0 or missing, so there is nothing to compare with).
     */
    public function overview(): array
    {
        $now = $this->summary($this->period->utc());
        $before = $this->summary($this->period->previousUtc());
        $change = [];
        foreach ($now as $key => $value) {
            $old = $before[$key];
            $change[$key] = $value === null || $old === null || (float) $old === 0.0 ? null : ($value - $old) / $old * 100;
        }

        return ['now' => $now, 'before' => $before, 'change' => $change];
    }

    /**
     * Visitors, visits and page views per hour, day or month, plus visitors
     * in the comparison period lined up point by point.
     */
    public function trend(): array
    {
        $unit = $this->period->unit();
        $buckets = $this->period->buckets();
        $fill = fn (Collection $rows, string $field) => array_map(fn ($key) => (int) ($rows[$key]->{$field} ?? 0), array_keys($buckets));

        $visits = $this->sessions($this->period->utc())
            ->selectRaw($this->bucket('s.started_at', $unit).' as b, COUNT(*) as visits, COUNT(DISTINCT s.visitor_id) as visitors')
            ->groupBy('b')->get()->keyBy('b');
        $views = $this->pageViews($this->period->utc())
            ->selectRaw($this->bucket('pv.viewed_at', $unit).' as b, COUNT(*) as views')
            ->groupBy('b')->get()->keyBy('b');

        // The comparison period, shifted forward so its points line up.
        [$prevStart] = $this->period->previousUtc();
        $shift = (int) $prevStart->diffInSeconds($this->period->start->utc(), true);
        $previous = $this->sessions($this->period->previousUtc())
            ->selectRaw($this->bucket('s.started_at', $unit).' as b, COUNT(DISTINCT s.visitor_id) as visitors')
            ->groupBy('b')->get()
            ->mapWithKeys(fn ($r) => [$this->shiftKey($r->b, $unit, $shift) => $r]);

        // Points after "now" have no data yet: shown as gaps, not as zero.
        $cut = $this->period->effectiveEnd();
        $future = array_map(fn ($key) => $this->keyStart($key, $unit)->gte($cut), array_keys($buckets));
        $gap = fn (array $values) => array_map(fn ($v, $f) => $f ? null : $v, $values, $future);

        return [
            'labels' => array_values($buckets),
            'unit' => $unit,
            'visitors' => $gap($fill($visits, 'visitors')),
            'visits' => $gap($fill($visits, 'visits')),
            'views' => $gap($fill($views, 'views')),
            'previous_visitors' => $gap($fill($previous, 'visitors')),
        ];
    }

    private function keyStart(string $key, string $unit): CarbonImmutable
    {
        $format = ['hour' => '!Y-m-d H', 'day' => '!Y-m-d', 'month' => '!Y-m'][$unit];

        return CarbonImmutable::createFromFormat($format, $key, $this->period->timezone);
    }

    private function shiftKey(string $key, string $unit, int $seconds): string
    {
        $t = $this->keyStart($key, $unit);
        $t = $unit === 'month'
            ? $t->addMonthsNoOverflow((int) round($seconds / (86400 * 30.4)))
            : $t->addSeconds($seconds);

        return $t->format(['hour' => 'Y-m-d H', 'day' => 'Y-m-d', 'month' => 'Y-m'][$unit]);
    }

    public function botsFiltered(): int
    {
        return (int) DB::table('analytics_daily_filtered')
            ->where('website_id', $this->website->id)
            ->whereBetween('date', [$this->period->start->toDateString(), $this->period->effectiveEnd()->toDateString()])
            ->sum('hits');
    }

    // ---- Breakdowns of visits ----------------------------------------------

    /**
     * Visits grouped by one column of the visit, largest first, with visitors,
     * share of all visits and bounce rate.
     */
    public function breakdown(string $column, int $limit = 10): Collection
    {
        $range = $this->period->utc();
        $total = max(1, $this->sessions($range)->count());

        return $this->sessions($range)
            ->selectRaw("s.{$column} as k, COUNT(*) as visits, COUNT(DISTINCT s.visitor_id) as visitors,
                SUM(CASE WHEN s.is_bounce THEN 1 ELSE 0 END) as bounces, AVG(s.duration_seconds) as duration")
            ->groupBy("s.{$column}")
            ->orderByDesc('visits')->orderBy('k')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'key' => $r->k,
                'visits' => (int) $r->visits,
                'visitors' => (int) $r->visitors,
                'share' => $r->visits / $total * 100,
                'bounce_rate' => $r->bounces / max(1, $r->visits) * 100,
                'duration' => (float) $r->duration,
            ]);
    }

    public function countries(int $limit = 250): Collection
    {
        return $this->breakdown('country', $limit)->map(fn ($r) => $r + [
            'label' => Places::country($r['key']),
            'flag' => Places::flag($r['key']),
        ]);
    }

    public function continents(): Collection
    {
        return $this->breakdown('continent', 10)->map(fn ($r) => $r + ['label' => Places::continent($r['key'])]);
    }

    public function referrers(int $limit = 25): Collection
    {
        $range = $this->period->utc();

        return $this->sessions($range)
            ->whereNotNull('s.referrer_domain')
            ->selectRaw('s.referrer_domain as k, s.source_type as type, COUNT(*) as visits, COUNT(DISTINCT s.visitor_id) as visitors,
                SUM(CASE WHEN s.is_bounce THEN 1 ELSE 0 END) as bounces')
            ->groupBy('s.referrer_domain', 's.source_type')
            ->orderByDesc('visits')->orderBy('k')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['key' => $r->k, 'type' => $r->type, 'visits' => (int) $r->visits, 'visitors' => (int) $r->visitors, 'bounce_rate' => $r->bounces / max(1, $r->visits) * 100]);
    }

    public function campaigns(int $limit = 25): Collection
    {
        return $this->sessions($this->period->utc())
            ->where(fn ($q) => $q->whereNotNull('s.utm_source')->orWhereNotNull('s.utm_medium')->orWhereNotNull('s.utm_campaign'))
            ->selectRaw('s.utm_source as source, s.utm_medium as medium, s.utm_campaign as campaign, COUNT(*) as visits,
                COUNT(DISTINCT s.visitor_id) as visitors, SUM(CASE WHEN s.is_bounce THEN 1 ELSE 0 END) as bounces')
            ->groupBy('s.utm_source', 's.utm_medium', 's.utm_campaign')
            ->orderByDesc('visits')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['source' => $r->source, 'medium' => $r->medium, 'campaign' => $r->campaign, 'visits' => (int) $r->visits, 'visitors' => (int) $r->visitors, 'bounce_rate' => $r->bounces / max(1, $r->visits) * 100]);
    }

    // ---- Pages ---------------------------------------------------------------

    /** Most viewed pages: views, visitors and average time on page (where it could be measured). */
    public function pages(int $limit = 25): Collection
    {
        return $this->pageViews($this->period->utc())
            ->selectRaw('pv.path as path, MAX(pv.title) as title, COUNT(*) as views, COUNT(DISTINCT s.visitor_id) as visitors,
                AVG(CASE WHEN pv.engaged_seconds > 0 THEN pv.engaged_seconds END) as engaged')
            ->groupBy('pv.path')
            ->orderByDesc('views')->orderBy('pv.path')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['path' => $r->path, 'title' => $r->title, 'views' => (int) $r->views, 'visitors' => (int) $r->visitors, 'engaged' => $r->engaged === null ? null : (float) $r->engaged]);
    }

    /** Pages visits started on, with their bounce rate. */
    public function landingPages(int $limit = 25): Collection
    {
        return $this->breakdown('landing_path', $limit)->map(fn ($r) => $r + ['path' => $r['key']]);
    }

    /** Pages visits ended on; exit rate is exits out of all views of that page. */
    public function exitPages(int $limit = 25): Collection
    {
        $rows = $this->breakdown('exit_path', $limit);
        $views = $this->pageViews($this->period->utc())
            ->whereIn('pv.path', $rows->pluck('key')->filter()->all())
            ->selectRaw('pv.path as path, COUNT(*) as views')->groupBy('pv.path')
            ->pluck('views', 'path');

        return $rows->map(fn ($r) => $r + [
            'path' => $r['key'],
            'views' => (int) ($views[$r['key']] ?? 0),
            'exit_rate' => ($views[$r['key']] ?? 0) > 0 ? min(100, $r['visits'] / $views[$r['key']] * 100) : null,
        ]);
    }

    // ---- Visitor behaviour ---------------------------------------------------

    /** The most common moves from one page to the next within a visit. */
    public function journeys(int $limit = 15): Collection
    {
        $steps = $this->pageViews($this->period->utc())
            ->selectRaw('pv.path as path, LAG(pv.path) OVER (PARTITION BY pv.session_id ORDER BY pv.viewed_at, pv.id) as previous');

        return DB::query()->fromSub($steps, 't')
            ->whereNotNull('previous')
            ->whereColumn('previous', '<>', 'path')
            ->selectRaw('previous, path, COUNT(*) as moves')
            ->groupBy('previous', 'path')
            ->orderByDesc('moves')->orderBy('previous')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['from' => $r->previous, 'to' => $r->path, 'moves' => (int) $r->moves]);
    }

    /** How many pages visits had, in bands. */
    public function depth(): array
    {
        $bands = ['1 page' => [1, 1], '2 pages' => [2, 2], '3 pages' => [3, 3], '4–5 pages' => [4, 5], '6–10 pages' => [6, 10], '11 or more' => [11, PHP_INT_MAX]];

        return $this->bands('s.page_views', $bands);
    }

    /** How long visits lasted, in bands. */
    public function durations(): array
    {
        $bands = ['Under 10 seconds' => [0, 9], '10–29 seconds' => [10, 29], '30–59 seconds' => [30, 59], '1–3 minutes' => [60, 179], '3–10 minutes' => [180, 599], '10 minutes or more' => [600, PHP_INT_MAX]];

        return $this->bands('s.duration_seconds', $bands);
    }

    private function bands(string $column, array $bands): array
    {
        $select = [];
        $i = 0;
        foreach ($bands as [$min, $max]) {
            $cond = $max === PHP_INT_MAX ? "{$column} >= {$min}" : "{$column} BETWEEN {$min} AND {$max}";
            $select[] = "SUM(CASE WHEN {$cond} THEN 1 ELSE 0 END) as b".$i++;
        }
        $row = $this->sessions($this->period->utc())->selectRaw(implode(', ', $select))->first();

        $out = [];
        $i = 0;
        foreach (array_keys($bands) as $label) {
            $out[] = ['label' => $label, 'value' => (int) ($row->{'b'.$i++} ?? 0)];
        }

        return $out;
    }

    /** Share of visitors with a lasting ID (they allowed statistics, or the site collects consent itself). */
    public function lastingIdShare(): ?float
    {
        $row = $this->sessions($this->period->utc())
            ->join('analytics_visitors as v', 'v.id', '=', 's.visitor_id')
            ->selectRaw('COUNT(DISTINCT s.visitor_id) as visitors, COUNT(DISTINCT CASE WHEN v.is_persistent THEN s.visitor_id END) as lasting')
            ->first();

        return $row && $row->visitors ? $row->lasting / $row->visitors * 100 : null;
    }

    // ---- Live ----------------------------------------------------------------

    /** Who is on the website now (activity in the last few minutes). Filters do not apply. */
    public function live(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        $since = $now->subMinutes(self::LIVE_MINUTES);
        $base = fn () => DB::table('analytics_sessions as s')
            ->where('s.website_id', $this->website->id)
            ->where('s.last_activity_at', '>=', $since);

        $tz = $this->period->timezone;
        $visits = $base()
            ->orderByDesc('s.last_activity_at')
            ->limit(50)
            ->get(['s.country', 's.device', 's.browser', 's.os', 's.source_type', 's.referrer_domain', 's.exit_path', 's.landing_path', 's.page_views', 's.started_at', 's.last_activity_at'])
            ->map(fn ($r) => [
                'country' => Places::country($r->country),
                'flag' => Places::flag($r->country),
                'page' => $r->exit_path,
                'landing' => $r->landing_path,
                'device' => self::DEVICES[$r->device] ?? $r->device,
                'browser' => $r->browser,
                'os' => $r->os,
                'source' => Session::SOURCES[$r->source_type] ?? $r->source_type,
                'referrer' => $r->referrer_domain,
                'pages' => (int) $r->page_views,
                'started' => CarbonImmutable::parse($r->started_at, 'UTC')->setTimezone($tz)->format('g:i a'),
                'minutes' => (int) floor(CarbonImmutable::parse($r->started_at, 'UTC')->diffInSeconds($now, true) / 60),
                'last' => (int) CarbonImmutable::parse($r->last_activity_at, 'UTC')->diffInSeconds($now, true),
            ]);

        // Page views per minute over the last 30 minutes (UTC minutes, labelled in local time).
        $from = $now->subMinutes(29)->startOfMinute();
        $perMinute = DB::table('analytics_page_views')
            ->where('website_id', $this->website->id)
            ->where('viewed_at', '>=', $from)
            ->pluck('viewed_at')
            ->countBy(fn ($t) => CarbonImmutable::parse($t, 'UTC')->format('Y-m-d H:i'));
        $minutes = [];
        for ($t = $from; $t->lte($now); $t = $t->addMinute()) {
            $minutes[] = ['label' => $t->setTimezone($tz)->format('g:i a'), 'value' => (int) ($perMinute[$t->format('Y-m-d H:i')] ?? 0)];
        }

        return [
            'active' => $base()->distinct()->count('s.visitor_id'),
            'visits' => $visits->all(),
            'pages' => $base()->selectRaw('s.exit_path as path, COUNT(*) as visits')->groupBy('s.exit_path')->orderByDesc('visits')->limit(10)->get()->map(fn ($r) => ['path' => $r->path, 'visits' => (int) $r->visits])->all(),
            'minutes' => $minutes,
            'updated' => $now->setTimezone($tz)->format('g:i:s a'),
        ];
    }
}
