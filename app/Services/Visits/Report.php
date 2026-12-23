<?php

namespace App\Services\Visits;

use App\Models\SiteVisit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Figures for Admin › Website Visits, read straight from the recorded visits
 * (docs/website-visits.md). Nothing is estimated or filled in.
 *
 * Definitions (also shown on the page):
 * - visits: visits that started in the period;
 * - visitors: different visitors per day, added up over the days of the
 *   period. A visitor is only recognised within one day, so someone who comes
 *   on three days counts three times;
 * - page views: pages opened in the period;
 * - bounce: a visit with only one page.
 */
final class Report
{
    public const FILTERS = [
        'channel' => 'Channel',
        'referrer' => 'Referring site',
        'page' => 'Entry page',
        'device' => 'Device',
        'browser' => 'Browser',
        'os' => 'Operating system',
        'country' => 'Country',
    ];

    private const COLUMNS = [
        'channel' => 'channel', 'referrer' => 'referrer_domain', 'page' => 'entry_path',
        'device' => 'device', 'browser' => 'browser', 'os' => 'os', 'country' => 'country',
    ];

    public const DEVICES = ['desktop' => 'Desktop', 'mobile' => 'Mobile', 'tablet' => 'Tablet'];

    /** Visits with activity this recently count as "on the website now". */
    public const LIVE_MINUTES = 5;

    /** @param array<string, string> $filters */
    public function __construct(
        public readonly Period $period,
        public readonly array $filters = [],
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(Period::fromRequest($request, config('visits.timezone')), self::filtersFrom($request));
    }

    /** @return array<string, string> only valid values; anything else is ignored */
    public static function filtersFrom(Request $request): array
    {
        $out = [];
        foreach (array_keys(self::FILTERS) as $key) {
            $value = $request->query($key);
            if (! is_string($value) || $value === '' || mb_strlen($value) > 255) {
                continue;
            }
            $ok = match ($key) {
                'channel' => array_key_exists($value, SiteVisit::CHANNELS),
                'device' => array_key_exists($value, self::DEVICES),
                'country' => preg_match('/^([A-Z]{2}|unknown)$/', $value) === 1,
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
            'channel' => SiteVisit::CHANNELS[$value] ?? $value,
            'device' => self::DEVICES[$value] ?? $value,
            'country' => GeoLookup::name($value === 'unknown' ? null : $value),
            default => $value,
        };
    }

    /** Query string for links: this period and these filters, with $changes applied (null removes). */
    public function query(array $changes = []): array
    {
        return array_filter(array_merge($this->period->query(), $this->filters, $changes), fn ($v) => $v !== null);
    }

    // ---- Building blocks ---------------------------------------------------

    private function visits(array $range): Builder
    {
        $q = DB::table('site_visits as s')
            ->where('s.started_at', '>=', $range[0])
            ->where('s.started_at', '<', $range[1]);

        return $this->applyFilters($q);
    }

    private function pageViews(array $range): Builder
    {
        $q = DB::table('site_page_views as pv')
            ->join('site_visits as s', 's.id', '=', 'pv.visit_id')
            ->where('pv.viewed_at', '>=', $range[0])
            ->where('pv.viewed_at', '<', $range[1]);

        return $this->applyFilters($q);
    }

    private function applyFilters(Builder $q): Builder
    {
        foreach ($this->filters as $key => $value) {
            $key === 'country' && $value === 'unknown'
                ? $q->whereNull('s.country')
                : $q->where('s.' . self::COLUMNS[$key], $value);
        }

        return $q;
    }

    /** SQL for the local-time bucket (hour, day or month) a timestamp falls in. */
    private function bucket(string $column, string $unit): string
    {
        $format = ['hour' => '%Y-%m-%d %H', 'day' => '%Y-%m-%d', 'month' => '%Y-%m'][$unit];
        $minutes = $this->period->offsetMinutes();

        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('{$format}', {$column}, '" . ($minutes >= 0 ? '+' : '') . $minutes . " minutes')"
            : "DATE_FORMAT(DATE_ADD({$column}, INTERVAL {$minutes} MINUTE), '{$format}')";
    }

    /**
     * Visitors: different visitor hashes. A hash is made with that Malaysian
     * day's salt, so this is the number of different visitors each day,
     * added up over the period.
     */
    private function visitorsSql(): string
    {
        return 'COUNT(DISTINCT s.visitor_hash)';
    }

    // ---- Overview ----------------------------------------------------------

    /** @return array<string, float|int|null> */
    public function summary(array $range): array
    {
        $row = $this->visits($range)->selectRaw(
            'COUNT(*) as visits, ' . $this->visitorsSql() . ' as visitors, AVG(s.duration_seconds) as duration,
             SUM(s.pageviews) as pages, SUM(CASE WHEN s.is_bounce THEN 1 ELSE 0 END) as bounces'
        )->first();
        $count = (int) $row->visits;

        return [
            'visitors' => (int) $row->visitors,
            'visits' => $count,
            'views' => $this->pageViews($range)->count(),
            'pages_per_visit' => $count ? (int) $row->pages / $count : null,
            'bounce_rate' => $count ? (int) $row->bounces / $count * 100 : null,
            'duration' => $count ? (float) $row->duration : null,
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

    /** Visitors and page views per hour, day or month; points after now are gaps. */
    public function trend(): array
    {
        $unit = $this->period->unit();
        $buckets = $this->period->buckets();

        $visits = $this->visits($this->period->utc())
            ->selectRaw($this->bucket('s.started_at', $unit) . ' as b, COUNT(*) as visits, ' . $this->visitorsSql() . ' as visitors')
            ->groupBy('b')->get()->keyBy('b');
        $views = $this->pageViews($this->period->utc())
            ->selectRaw($this->bucket('pv.viewed_at', $unit) . ' as b, COUNT(*) as views')
            ->groupBy('b')->get()->keyBy('b');

        $cut = $this->period->effectiveEnd();
        $format = ['hour' => '!Y-m-d H', 'day' => '!Y-m-d', 'month' => '!Y-m'][$unit];
        $series = fn (Collection $rows, string $field) => array_map(
            fn ($key) => CarbonImmutable::createFromFormat($format, $key, $this->period->timezone)->gte($cut) ? null : (int) ($rows[$key]->{$field} ?? 0),
            array_keys($buckets),
        );

        return [
            'labels' => array_values($buckets),
            'unit' => ['hour' => 'Hour', 'day' => 'Day', 'month' => 'Month'][$unit],
            'visitors' => $series($visits, 'visitors'),
            'visits' => $series($visits, 'visits'),
            'views' => $series($views, 'views'),
        ];
    }

    // ---- Breakdowns ----------------------------------------------------------

    /** Visits grouped by one column, largest first, with share and bounce rate. */
    public function breakdown(string $column, int $limit = 10): Collection
    {
        $range = $this->period->utc();
        $total = max(1, $this->visits($range)->count());

        return $this->visits($range)
            ->selectRaw("s.{$column} as k, COUNT(*) as visits, " . $this->visitorsSql() . ' as visitors,
                SUM(CASE WHEN s.is_bounce THEN 1 ELSE 0 END) as bounces, AVG(s.duration_seconds) as duration')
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

    public function channels(): Collection
    {
        return $this->breakdown('channel', 10)->map(fn ($r) => $r + ['label' => SiteVisit::CHANNELS[$r['key']] ?? $r['key']]);
    }

    public function devices(): Collection
    {
        return $this->breakdown('device', 5)->map(fn ($r) => $r + ['label' => self::DEVICES[$r['key']] ?? $r['key']]);
    }

    public function countries(int $limit = 15): Collection
    {
        return $this->breakdown('country', $limit)->map(fn ($r) => $r + [
            'label' => GeoLookup::name($r['key']),
            'filter' => $r['key'] ?? 'unknown',
        ]);
    }

    public function referrers(int $limit = 15): Collection
    {
        return $this->visits($this->period->utc())
            ->whereNotNull('s.referrer_domain')
            ->selectRaw('s.referrer_domain as k, s.channel as channel, COUNT(*) as visits, ' . $this->visitorsSql() . ' as visitors')
            ->groupBy('s.referrer_domain', 's.channel')
            ->orderByDesc('visits')->orderBy('k')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['key' => $r->k, 'channel' => SiteVisit::CHANNELS[$r->channel] ?? $r->channel, 'visits' => (int) $r->visits, 'visitors' => (int) $r->visitors]);
    }

    public function campaigns(int $limit = 15): Collection
    {
        return $this->visits($this->period->utc())
            ->where(fn ($q) => $q->whereNotNull('s.utm_source')->orWhereNotNull('s.utm_medium')->orWhereNotNull('s.utm_campaign'))
            ->selectRaw('s.utm_source as source, s.utm_medium as medium, s.utm_campaign as campaign, COUNT(*) as visits, ' . $this->visitorsSql() . ' as visitors')
            ->groupBy('s.utm_source', 's.utm_medium', 's.utm_campaign')
            ->orderByDesc('visits')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['source' => $r->source, 'medium' => $r->medium, 'campaign' => $r->campaign, 'visits' => (int) $r->visits, 'visitors' => (int) $r->visitors]);
    }

    /** Most viewed pages: views, visitors and average time on page (where it could be measured). */
    public function pages(int $limit = 20): Collection
    {
        return $this->pageViews($this->period->utc())
            ->selectRaw('pv.path as path, COUNT(*) as views, ' . $this->visitorsSql() . ' as visitors,
                AVG(CASE WHEN pv.engaged_seconds > 0 THEN pv.engaged_seconds END) as engaged')
            ->groupBy('pv.path')
            ->orderByDesc('views')->orderBy('pv.path')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['path' => $r->path, 'views' => (int) $r->views, 'visitors' => (int) $r->visitors, 'engaged' => $r->engaged === null ? null : (float) $r->engaged]);
    }

    public function entryPages(int $limit = 20): Collection
    {
        return $this->breakdown('entry_path', $limit);
    }

    public function exitPages(int $limit = 20): Collection
    {
        return $this->breakdown('exit_path', $limit);
    }

    // ---- Bookings (phase 3) ----------------------------------------------------

    /**
     * Steps from a visit to a booking request, counted in visits that started
     * in the period (filters apply). Each step counts visits that reached that
     * page at any point; the pages are listed in FUNNEL_STEPS.
     */
    public const FUNNEL_STEPS = [
        'visits' => ['Visited the website', null],
        'browsed' => ['Looked at a destination or area', ['/destinations/%', '/areas/%']],
        'form' => ['Opened the booking form', ['/booking/create']],
        'sent' => ['Sent a booking request', ['/booking/confirmation']],
    ];

    /** @return array<int, array{key: string, label: string, visits: int, of_first: ?float, of_previous: ?float}> */
    public function funnel(): array
    {
        $range = $this->period->utc();
        $out = [];
        $first = null;
        $previous = null;
        foreach (self::FUNNEL_STEPS as $key => [$label, $paths]) {
            $q = $this->visits($range);
            if ($paths) {
                $q->whereExists(fn ($sub) => $sub->selectRaw('1')->from('site_page_views as fp')
                    ->whereColumn('fp.visit_id', 's.id')
                    ->where(fn ($w) => collect($paths)->each(fn ($p) => str_contains($p, '%') ? $w->orWhere('fp.path', 'like', $p) : $w->orWhere('fp.path', $p))));
            }
            $count = $q->count();
            $first ??= $count;
            $out[] = [
                'key' => $key,
                'label' => $label,
                'visits' => $count,
                'of_first' => $first ? $count / $first * 100 : null,
                'of_previous' => $previous ? $count / $previous * 100 : null,
            ];
            $previous = $count;
        }

        return $out;
    }

    /**
     * Public bookings made in the period, by how the guest found the website,
     * with visits of that channel for the conversion rate. Bookings are
     * limited to $areaIds (null = every area). Of the filters only Channel
     * applies, since bookings keep nothing else about the visit.
     */
    public function bookingsByChannel(?array $areaIds): Collection
    {
        [$from, $to] = $this->period->utc();
        $rows = DB::table('bookings')
            ->where('source', \App\Models\Booking::SOURCE_PUBLIC)
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->when($areaIds !== null, fn ($q) => $q->whereIn('conservation_area_id', $areaIds ?: [0]))
            ->when(isset($this->filters['channel']), fn ($q) => $q->where('visit_channel', $this->filters['channel']))
            ->selectRaw("visit_channel as k, COUNT(*) as sent,
                SUM(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN 1 ELSE 0 END) as confirmed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->groupBy('visit_channel')
            ->get();

        $visits = (new self($this->period, array_intersect_key($this->filters, ['channel' => 1])))->breakdown('channel', 20)->keyBy('key');

        return $rows->map(fn ($r) => [
            'key' => $r->k,
            'label' => $r->k === null ? 'Not known' : (SiteVisit::CHANNELS[$r->k] ?? $r->k),
            'sent' => (int) $r->sent,
            'confirmed' => (int) $r->confirmed,
            'cancelled' => (int) $r->cancelled,
            'visits' => $r->k === null ? null : (int) ($visits[$r->k]['visits'] ?? 0),
            'conversion' => $r->k !== null && ($visits[$r->k]['visits'] ?? 0) > 0 ? $r->sent / $visits[$r->k]['visits'] * 100 : null,
        ])->sortByDesc('sent')->values();
    }

    // ---- Right now ----------------------------------------------------------

    /** Visitors active in the last few minutes, and the pages they are on. Filters do not apply. */
    public function live(?CarbonImmutable $now = null): array
    {
        $since = ($now ?? CarbonImmutable::now())->utc()->subMinutes(self::LIVE_MINUTES);
        $base = fn () => DB::table('site_visits')->where('last_activity_at', '>=', $since);

        return [
            'active' => $base()->distinct()->count('visitor_hash'),
            'pages' => $base()->selectRaw('exit_path as path, COUNT(*) as visits')->groupBy('exit_path')
                ->orderByDesc('visits')->limit(5)->get()->map(fn ($r) => ['path' => $r->path, 'visits' => (int) $r->visits])->all(),
        ];
    }

    // ---- Export ---------------------------------------------------------------

    /** @return array<string, array{0: array, 1: array}> title => [head, rows] */
    public function tables(): array
    {
        $o = $this->overview();
        $n = fn ($v, $d = 1) => $v === null ? '' : round($v, $d);
        $trend = $this->trend();

        return [
            'Summary' => [['Measure', 'This period', 'Previous period', 'Change %'], [
                ['Visitors', $o['now']['visitors'], $o['before']['visitors'], $n($o['change']['visitors'])],
                ['Visits', $o['now']['visits'], $o['before']['visits'], $n($o['change']['visits'])],
                ['Page views', $o['now']['views'], $o['before']['views'], $n($o['change']['views'])],
                ['Pages per visit', $n($o['now']['pages_per_visit'], 2), $n($o['before']['pages_per_visit'], 2), $n($o['change']['pages_per_visit'])],
                ['Bounce rate %', $n($o['now']['bounce_rate']), $n($o['before']['bounce_rate']), $n($o['change']['bounce_rate'])],
                ['Average visit (seconds)', $n($o['now']['duration'], 0), $n($o['before']['duration'], 0), $n($o['change']['duration'])],
            ]],
            'Over time' => [[$trend['unit'], 'Visitors', 'Visits', 'Page views'], array_map(
                fn ($label, $a, $b, $c) => [$label, $a ?? '', $b ?? '', $c ?? ''],
                $trend['labels'], $trend['visitors'], $trend['visits'], $trend['views'],
            )],
            'Pages' => [['Page', 'Views', 'Visitors', 'Average seconds on page'],
                $this->pages(500)->map(fn ($r) => [$r['path'], $r['views'], $r['visitors'], $n($r['engaged'], 0)])->all()],
            'Entry pages' => [['Page', 'Visits', 'Visitors', 'Bounce rate %'],
                $this->entryPages(500)->map(fn ($r) => [$r['key'], $r['visits'], $r['visitors'], $n($r['bounce_rate'])])->all()],
            'Exit pages' => [['Page', 'Visits', 'Visitors'],
                $this->exitPages(500)->map(fn ($r) => [$r['key'], $r['visits'], $r['visitors']])->all()],
            'Channels' => [['Channel', 'Visits', 'Visitors', 'Share %', 'Bounce rate %'],
                $this->channels()->map(fn ($r) => [$r['label'], $r['visits'], $r['visitors'], $n($r['share']), $n($r['bounce_rate'])])->all()],
            'Referring sites' => [['Site', 'Channel', 'Visits', 'Visitors'],
                $this->referrers(500)->map(fn ($r) => [$r['key'], $r['channel'], $r['visits'], $r['visitors']])->all()],
            'Campaigns' => [['Source', 'Medium', 'Campaign', 'Visits', 'Visitors'],
                $this->campaigns(500)->map(fn ($r) => [$r['source'], $r['medium'], $r['campaign'], $r['visits'], $r['visitors']])->all()],
            'Booking steps' => [['Step', 'Visits', '% of all visits', '% of previous step'],
                array_map(fn ($s) => [$s['label'], $s['visits'], $n($s['of_first']), $n($s['of_previous'])], $this->funnel())],
            'Countries' => [['Country', 'Visits', 'Visitors', 'Share %'], $this->countries(300)->map(fn ($r) => [$r['label'], $r['visits'], $r['visitors'], $n($r['share'])])->all()],
            'Devices' => [['Device', 'Visits', 'Share %'], $this->devices()->map(fn ($r) => [$r['label'], $r['visits'], $n($r['share'])])->all()],
            'Browsers' => [['Browser', 'Visits', 'Share %'], $this->breakdown('browser', 50)->map(fn ($r) => [$r['key'], $r['visits'], $n($r['share'])])->all()],
            'Operating systems' => [['System', 'Visits', 'Share %'], $this->breakdown('os', 50)->map(fn ($r) => [$r['key'], $r['visits'], $n($r['share'])])->all()],
        ];
    }

    public function filtersText(): string
    {
        return collect($this->filters)->map(fn ($v, $k) => self::FILTERS[$k] . ': ' . $this->filterLabel($k, $v))->join('; ') ?: 'None';
    }
}
