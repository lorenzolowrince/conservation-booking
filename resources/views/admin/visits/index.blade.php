@extends('layouts.admin')

@section('title', 'Website Visits')
@section('page_title', 'Website Visits')

@php
    use App\Services\Visits\Report;
    $n = fn ($v) => number_format((int) $v);
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 1) . '%';
    $dur = function ($s) {
        if ($s === null) { return '—'; }
        $s = (int) round($s);
        return $s >= 60 ? intdiv($s, 60) . 'm ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . 's' : $s . 's';
    };
    $now = $overview['now'];
    $filterUrl = fn (string $key, ?string $value) => route('admin.visits.index', $report->query([$key => $value]));
    $cards = [
        ['visitors', 'Visitors', $n($now['visitors']), false, 'Different visitors each day, added up over the period'],
        ['visits', 'Visits', $n($now['visits']), false, 'A visit ends after 30 minutes without activity'],
        ['views', 'Page views', $n($now['views']), false, null],
        ['pages_per_visit', 'Pages per visit', $now['pages_per_visit'] === null ? '—' : number_format($now['pages_per_visit'], 1), false, null],
        ['bounce_rate', 'Bounce rate', $pct($now['bounce_rate']), true, 'Visits that saw only one page'],
        ['duration', 'Average visit', $dur($now['duration']), false, null],
    ];
@endphp

@section('content')
<div class="space-y-6">

    {{-- Period and filters --}}
    <form method="GET" action="{{ route('admin.visits.index') }}" class="bg-white rounded-xl border border-gray-200 p-4 flex flex-wrap items-end gap-3"
          x-data="{ period: @js($period->key) }">
        <div>
            <label for="period" class="form-label">Period</label>
            <select id="period" name="period" class="form-input" x-model="period" @change="period !== 'custom' && $el.form.submit()">
                @foreach($presets as $key => $label)
                <option value="{{ $key }}" @selected($period->key === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <template x-if="period === 'custom'">
            <div class="flex flex-wrap items-end gap-3">
                <div><label for="from" class="form-label">From</label><input id="from" type="date" name="from" class="form-input" value="{{ $period->start->format('Y-m-d') }}"></div>
                <div><label for="to" class="form-label">To</label><input id="to" type="date" name="to" class="form-input" value="{{ $period->end->subDay()->format('Y-m-d') }}"></div>
                <button type="submit" class="btn-primary">Show</button>
            </div>
        </template>
        @foreach($report->filters as $key => $value)
        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <p class="text-sm text-gray-500 ml-auto">{{ $period->label() }} · compared with {{ $period->previousLabel() }} · Malaysian time</p>
    </form>

    @if($report->filters)
    <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Active filters">
        <span class="text-gray-500">Showing only:</span>
        @foreach($report->filters as $key => $value)
        <a href="{{ $filterUrl($key, null) }}" class="inline-flex items-center gap-1.5 rounded-full bg-forest-50 ring-1 ring-forest-200 px-3 py-1 text-forest-900 hover:bg-forest-100"
           aria-label="Remove filter {{ Report::FILTERS[$key] }}: {{ $report->filterLabel($key, $value) }}">
            <span class="text-forest-700">{{ Report::FILTERS[$key] }}:</span> {{ $report->filterLabel($key, $value) }}
            <x-icon name="x" class="w-3.5 h-3.5" />
        </a>
        @endforeach
        <a href="{{ route('admin.visits.index', $period->query()) }}" class="text-forest-700 hover:underline">Clear all</a>
    </div>
    @endif

    @if(! $firstVisit)
    <div class="bg-blue-50 border border-blue-200 text-blue-900 rounded-xl p-4 text-sm">
        No visits have been recorded yet. Counting starts when visitors open the public website. Visits by signed-in staff are not counted.
    </div>
    @endif

    {{-- Overview --}}
    <section aria-labelledby="ov-h">
        <h2 id="ov-h" class="sr-only">Overview</h2>
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
            @foreach($cards as [$key, $label, $value, $lowerIsBetter, $help])
            @php
                $change = $overview['change'][$key];
                $good = $change === null ? null : ($lowerIsBetter ? $change < 0 : $change > 0);
            @endphp
            <div class="bg-white rounded-xl border border-gray-200 p-4" @if($help) title="{{ $help }}" @endif>
                <p class="text-xs text-gray-500 uppercase tracking-wide">{{ $label }}</p>
                <p class="text-2xl font-bold text-gray-900 mt-1 tabular-nums">{{ $value }}</p>
                <p @class(['text-xs mt-1 tabular-nums', 'text-green-700' => $good === true, 'text-red-700' => $good === false, 'text-gray-400' => $good === null])>
                    @if($change === null) No earlier figure
                    @else {{ $change >= 0 ? '▲' : '▼' }} {{ number_format(abs($change), 0) }}% <span class="sr-only">compared with the previous period</span>
                    @endif
                </p>
            </div>
            @endforeach
        </div>
        <p class="text-xs text-gray-500 mt-2">A visitor is recognised only within one day, so someone who visits on three days counts as three visitors. Bots and signed-in staff are not counted.</p>
    </section>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        {{-- Trend --}}
        <section class="xl:col-span-2 bg-white rounded-xl border border-gray-200 p-5" aria-labelledby="tr-h">
            <h2 id="tr-h" class="font-semibold text-gray-900 text-sm">Visitors and page views</h2>
            <p class="text-xs text-gray-500 mb-4">Per {{ strtolower($trend['unit']) }}</p>
            <x-chart.line :labels="$trend['labels']" :unit="$trend['unit']" title="Visitors and page views over time"
                :series="[
                    ['name' => 'Visitors', 'values' => $trend['visitors'], 'color' => 'var(--series-1)'],
                    ['name' => 'Page views', 'values' => $trend['views'], 'color' => 'var(--series-2)'],
                ]" />
        </section>

        {{-- Right now --}}
        <section class="bg-white rounded-xl border border-gray-200 p-5" aria-labelledby="live-h"
                 x-data="{ live: @js($live), refresh() { fetch(@js(route('admin.visits.live')), { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : null).then(d => { if (d) this.live = d }).catch(() => {}) } }"
                 x-init="setInterval(() => refresh(), 30000)">
            <h2 id="live-h" class="font-semibold text-gray-900 text-sm">Right now</h2>
            <p class="text-xs text-gray-500">Estimate: visitors active in the last {{ Report::LIVE_MINUTES }} minutes. Updates every 30 seconds.</p>
            <p class="text-4xl font-bold text-gray-900 mt-4 tabular-nums" aria-live="polite"><span x-text="live.active">{{ $live['active'] }}</span></p>
            <p class="text-sm text-gray-600">on the website</p>
            <ul class="mt-4 divide-y divide-gray-100 text-sm">
                <template x-for="p in live.pages" :key="p.path">
                    <li class="flex justify-between gap-3 py-1.5"><span class="truncate" x-text="p.path"></span><span class="tabular-nums text-gray-600" x-text="p.visits"></span></li>
                </template>
            </ul>
        </section>
    </div>

    {{-- Pages --}}
    <section class="bg-white rounded-xl border border-gray-200 overflow-hidden" aria-labelledby="pg-h">
        <h2 id="pg-h" class="font-semibold text-gray-900 text-sm p-5 pb-3">Most viewed pages</h2>
        @if($pages->isEmpty())
        <p class="px-5 pb-5 text-sm text-gray-500">No page views in this period.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-y border-gray-200"><tr>
                    <th scope="col" class="text-left px-5 py-2 font-semibold text-gray-600 text-xs uppercase">Page</th>
                    <th scope="col" class="text-right px-5 py-2 font-semibold text-gray-600 text-xs uppercase">Views</th>
                    <th scope="col" class="text-right px-5 py-2 font-semibold text-gray-600 text-xs uppercase">Visitors</th>
                    <th scope="col" class="text-right px-5 py-2 font-semibold text-gray-600 text-xs uppercase">Average time on page</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($pages as $p)
                    <tr>
                        <td class="px-5 py-2 max-w-md truncate"><a href="{{ url($p['path']) }}" target="_blank" rel="noopener" class="hover:underline">{{ $p['path'] }}</a></td>
                        <td class="px-5 py-2 text-right tabular-nums">{{ $n($p['views']) }}</td>
                        <td class="px-5 py-2 text-right tabular-nums">{{ $n($p['visitors']) }}</td>
                        <td class="px-5 py-2 text-right tabular-nums">{{ $dur($p['engaged']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        @include('admin.visits._table', ['title' => 'Entry pages', 'help' => 'The first page of each visit. Select one to see only those visits.', 'rows' => $entryPages, 'filter' => 'page', 'label' => fn ($r) => $r['key'], 'extra' => ['Bounce rate', fn ($r) => $pct($r['bounce_rate'])]])
        @include('admin.visits._table', ['title' => 'Exit pages', 'help' => 'The last page of each visit.', 'rows' => $exitPages, 'filter' => null, 'label' => fn ($r) => $r['key'], 'extra' => null])
    </div>

    {{-- Sources --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <section class="bg-white rounded-xl border border-gray-200 p-5" aria-labelledby="ch-h">
            <h2 id="ch-h" class="font-semibold text-gray-900 text-sm">Channels</h2>
            <p class="text-xs text-gray-500 mb-4">How visitors found the website. Select one to see only those visits.</p>
            <x-chart.bars title="Visits by channel" :rows="$channels->map(fn ($r) => ['label' => $r['label'], 'value' => $r['visits'], 'sub' => $pct($r['share']) . ' of visits · bounce ' . $pct($r['bounce_rate'])])" />
            @if($channels->isNotEmpty())
            <ul class="mt-4 flex flex-wrap gap-2 text-sm">
                @foreach($channels as $r)
                <li><a href="{{ $filterUrl('channel', $r['key']) }}" class="inline-flex rounded-full ring-1 ring-gray-200 px-3 py-1 hover:bg-gray-50">{{ $r['label'] }}</a></li>
                @endforeach
            </ul>
            @endif
        </section>
        @include('admin.visits._table', ['title' => 'Referring sites', 'help' => 'Other websites that linked visitors here.', 'rows' => $referrers, 'filter' => 'referrer', 'label' => fn ($r) => $r['key'], 'extra' => ['Channel', fn ($r) => $r['channel']]])
    </div>

    <section class="bg-white rounded-xl border border-gray-200 overflow-hidden" aria-labelledby="cp-h">
        <h2 id="cp-h" class="font-semibold text-gray-900 text-sm p-5 pb-1">Campaigns</h2>
        <p class="text-xs text-gray-500 px-5 pb-3">Visits from links tagged with utm_source, utm_medium or utm_campaign, for example in emails, posts or adverts.</p>
        @if($campaigns->isEmpty())
        <p class="px-5 pb-5 text-sm text-gray-500">No tagged visits in this period.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-y border-gray-200"><tr>
                    @foreach(['Source', 'Medium', 'Campaign'] as $h)<th scope="col" class="text-left px-5 py-2 font-semibold text-gray-600 text-xs uppercase">{{ $h }}</th>@endforeach
                    <th scope="col" class="text-right px-5 py-2 font-semibold text-gray-600 text-xs uppercase">Visits</th>
                    <th scope="col" class="text-right px-5 py-2 font-semibold text-gray-600 text-xs uppercase">Visitors</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($campaigns as $c)
                    <tr>
                        <td class="px-5 py-2">{{ $c['source'] ?? '—' }}</td><td class="px-5 py-2">{{ $c['medium'] ?? '—' }}</td><td class="px-5 py-2">{{ $c['campaign'] ?? '—' }}</td>
                        <td class="px-5 py-2 text-right tabular-nums">{{ $n($c['visits']) }}</td><td class="px-5 py-2 text-right tabular-nums">{{ $n($c['visitors']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>

    {{-- From visit to booking (phase 3) --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <section class="bg-white rounded-xl border border-gray-200 p-5" aria-labelledby="fn-h">
            <h2 id="fn-h" class="font-semibold text-gray-900 text-sm">From visit to booking request</h2>
            <p class="text-xs text-gray-500 mb-4">Visits in this period that reached each step.</p>
            <x-chart.bars title="Visits reaching each booking step"
                :rows="collect($funnel)->map(fn ($s) => ['label' => $s['label'], 'value' => $s['visits'], 'sub' => $s['of_first'] === null ? null : $pct($s['of_first']) . ' of visits' . ($s['of_previous'] !== null && $s['key'] !== 'browsed' ? ' · ' . $pct($s['of_previous']) . ' of the step before' : '')])" />
        </section>

        <section class="bg-white rounded-xl border border-gray-200 overflow-hidden" aria-labelledby="bc-h">
            <h2 id="bc-h" class="font-semibold text-gray-900 text-sm px-5 pt-5">Booking requests by channel</h2>
            <p class="text-xs text-gray-500 px-5 pb-3">Booking requests sent from the website in this period, by how the guest found the website.@if($bookingsByChannel !== null) Only the conservation areas you can see bookings for.@endif</p>
            @if($bookingsByChannel === null)
            <p class="px-5 pb-5 text-sm text-gray-500">Booking figures are not part of your access.</p>
            @elseif($bookingsByChannel->isEmpty())
            <p class="px-5 pb-5 text-sm text-gray-500">No booking requests from the website in this period.</p>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-y border-gray-200"><tr>
                        <th scope="col" class="text-left px-5 py-2 font-semibold text-gray-600 text-xs uppercase">Channel</th>
                        @foreach(['Requests', 'Confirmed', 'Cancelled', 'Per 100 visits'] as $h)<th scope="col" class="text-right px-5 py-2 font-semibold text-gray-600 text-xs uppercase">{{ $h }}</th>@endforeach
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($bookingsByChannel as $r)
                        <tr>
                            <td class="px-5 py-2">{{ $r['label'] }}</td>
                            <td class="px-5 py-2 text-right tabular-nums">{{ $n($r['sent']) }}</td>
                            <td class="px-5 py-2 text-right tabular-nums">{{ $n($r['confirmed']) }}</td>
                            <td class="px-5 py-2 text-right tabular-nums">{{ $n($r['cancelled']) }}</td>
                            <td class="px-5 py-2 text-right tabular-nums">{{ $r['conversion'] === null ? '—' : number_format($r['conversion'], 1) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-gray-500 px-5 py-3">"Not known": the visit was not counted (sent before counting began, from a browser with Global Privacy Control or Do Not Track, or by staff).</p>
            @endif
        </section>
    </div>

    {{-- Audience --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div>
            @include('admin.visits._table', ['title' => 'Countries', 'help' => $geoAvailable ? null : 'The country database has not been downloaded yet, so countries show as Unknown. It is fetched automatically overnight.', 'rows' => $countries, 'filter' => 'country', 'label' => fn ($r) => $r['label'], 'extra' => ['Share', fn ($r) => $pct($r['share'])], 'filterKey' => 'filter'])
            <p class="text-xs text-gray-500 mt-1"><a href="https://db-ip.com" target="_blank" rel="noopener" class="underline">IP Geolocation by DB-IP</a> (CC BY 4.0). Only the country is kept, never the IP address.</p>
        </div>
        @include('admin.visits._table', ['title' => 'Devices', 'help' => null, 'rows' => $devices, 'filter' => 'device', 'label' => fn ($r) => $r['label'], 'extra' => ['Share', fn ($r) => $pct($r['share'])]])
        @include('admin.visits._table', ['title' => 'Browsers', 'help' => null, 'rows' => $browsers, 'filter' => 'browser', 'label' => fn ($r) => $r['key'], 'extra' => ['Share', fn ($r) => $pct($r['share'])]])
        @include('admin.visits._table', ['title' => 'Operating systems', 'help' => null, 'rows' => $systems, 'filter' => 'os', 'label' => fn ($r) => $r['key'], 'extra' => ['Share', fn ($r) => $pct($r['share'])]])
    </div>

    {{-- Export --}}
    <div class="flex flex-wrap items-center gap-3 text-sm">
        @can('visits.export')
        <a href="{{ route('admin.visits.export', $report->query(['format' => 'xlsx'])) }}" class="btn-primary">Download Excel</a>
        <a href="{{ route('admin.visits.export', $report->query(['format' => 'csv'])) }}" class="btn-secondary">Download CSV</a>
        @endcan
        <p class="text-gray-500">
            @if($firstVisit) Counting since {{ \Illuminate\Support\Carbon::parse($firstVisit)->timezone(config('visits.timezone'))->format('j M Y') }}. @endif
            No personal data is kept: see <a href="{{ route('privacy') }}" target="_blank" class="underline">the Privacy Notice</a>.
            Visit data older than {{ config('visits.keep_months') }} months is deleted automatically.
        </p>
    </div>

    @if($monthly)
    <section id="public-counter" class="bg-white rounded-xl border border-gray-200 p-5 scroll-mt-20" aria-labelledby="pc-h">
        <h2 id="pc-h" class="font-semibold text-gray-900 text-sm">Counter in the website footer</h2>
        <p class="text-xs text-gray-500 mb-4">
            The public website footer shows the total number of visitors since counting started (the same figure as here, without bots or staff; it updates every 10 minutes).
            It is currently <strong class="text-gray-700">{{ $publicCounter ? 'shown' : 'hidden' }}</strong>.
        </p>
        <form method="POST" action="{{ route('admin.visits.public-counter') }}">
            @csrf @method('PUT')
            <input type="hidden" name="enabled" value="{{ $publicCounter ? 0 : 1 }}">
            <button type="submit" class="btn-secondary">{{ $publicCounter ? 'Hide the counter' : 'Show the counter' }}</button>
        </form>
    </section>

    <section id="monthly-email" class="bg-white rounded-xl border border-gray-200 p-5 scroll-mt-20" aria-labelledby="me-h">
        <h2 id="me-h" class="font-semibold text-gray-900 text-sm">Monthly email</h2>
        <p class="text-xs text-gray-500 mb-4">On the 1st of each month, last month's figures (visitors, pages, channels and countries) are emailed to the people ticked here. Only people who can see Website Visits are listed. Leave everyone unticked to switch it off.</p>
        <form method="POST" action="{{ route('admin.visits.monthly-report') }}" class="space-y-3">
            @csrf @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                @foreach($monthly['people'] as $person)
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="recipients[]" value="{{ $person->id }}" @checked(in_array($person->id, $monthly['chosen'], true))>
                    <span>{{ $person->name }} <span class="text-gray-500">· {{ $person->roleLabel() }}</span></span>
                </label>
                @endforeach
            </div>
            <button type="submit" class="btn-secondary">Save recipients</button>
        </form>
    </section>
    @endif
</div>
@endsection
