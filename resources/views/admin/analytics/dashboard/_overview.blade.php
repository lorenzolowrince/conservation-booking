@php
    [$now, $before, $change] = [$overview['now'], $overview['before'], $overview['change']];
    $unitLabel = ['hour' => 'Hour', 'day' => 'Day', 'month' => 'Month'][$trend['unit']];
@endphp

<a href="{{ $link('live') }}" class="mb-4 inline-flex items-center gap-2 rounded-full bg-white border border-gray-200 px-3 py-1.5 text-sm text-gray-700 hover:border-forest-300">
    <span class="w-2 h-2 rounded-full {{ $active ? 'bg-forest-600 animate-pulse' : 'bg-gray-300' }}" aria-hidden="true"></span>
    <strong class="tabular-nums">{{ number_format($active) }}</strong> {{ $active === 1 ? 'visitor' : 'visitors' }} on the website now
</a>

<section aria-labelledby="kpi-h" class="mb-6">
    <h3 id="kpi-h" class="sr-only">Headline figures</h3>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @include('admin.analytics.dashboard._kpi', ['label' => 'Visitors', 'value' => $num($now['visitors']), 'change' => $change['visitors'], 'before' => $num($before['visitors'])])
        @include('admin.analytics.dashboard._kpi', ['label' => 'Visits', 'value' => $num($now['visits']), 'change' => $change['visits'], 'before' => $num($before['visits'])])
        @include('admin.analytics.dashboard._kpi', ['label' => 'Page views', 'value' => $num($now['views']), 'change' => $change['views'], 'before' => $num($before['views'])])
        @include('admin.analytics.dashboard._kpi', ['label' => 'Average visit length', 'value' => $dur($now['duration']), 'change' => $change['duration'], 'before' => $dur($before['duration'])])
        @include('admin.analytics.dashboard._kpi', ['label' => 'Pages per visit', 'value' => $now['pages_per_visit'] === null ? '—' : number_format($now['pages_per_visit'], 1), 'change' => $change['pages_per_visit'], 'before' => $before['pages_per_visit'] === null ? '—' : number_format($before['pages_per_visit'], 1)])
        @include('admin.analytics.dashboard._kpi', ['label' => 'Bounce rate', 'value' => $pct($now['bounce_rate'], 0), 'change' => $change['bounce_rate'], 'before' => $pct($before['bounce_rate'], 0), 'note' => 'Visits that saw one page and did nothing else'])
        @include('admin.analytics.dashboard._kpi', ['label' => 'New visitors', 'value' => $num($now['new']), 'change' => $change['new'], 'before' => $num($before['new'])])
        @include('admin.analytics.dashboard._kpi', ['label' => 'Returning visitors', 'value' => $num($now['returning']), 'change' => $change['returning'], 'before' => $num($before['returning'])])
    </div>
    <p class="mt-2 text-xs text-gray-500">
        Changes compare with {{ $period->previousLabel() }}.
        Visitors who did not allow statistics are counted once per day, so over several days one person can be counted more than once, and can only be recognised as returning within the same day.
        <a href="{{ $link('visitors') }}" class="text-forest-700 hover:underline">More about visitors</a>
    </p>
</section>

<section class="bg-white rounded-xl border border-gray-200 p-5 mb-6" aria-labelledby="trend-h">
    <h3 id="trend-h" class="font-semibold text-gray-900 text-sm mb-3">Visitors, this period and the one before</h3>
    <x-chart.line :labels="$trend['labels']" :unit="$unitLabel" title="Visitors per {{ strtolower($unitLabel) }}"
        :series="[
            ['name' => 'This period', 'values' => $trend['visitors'], 'color' => 'var(--series-1)'],
            ['name' => 'Period before', 'values' => $trend['previous_visitors'], 'color' => 'var(--viz-muted)', 'dash' => true],
        ]"
        empty="No visits in this period." />
</section>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-4 mb-6">
    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="ov-pages-h">
        <div class="flex items-center justify-between mb-3">
            <h3 id="ov-pages-h" class="font-semibold text-gray-900 text-sm">Most viewed pages</h3>
            <a href="{{ $link('pages') }}" class="text-xs text-forest-700 hover:underline">All pages</a>
        </div>
        @include('admin.analytics.dashboard._pages-table', ['rows' => $pages, 'compact' => true])
    </section>

    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="ov-countries-h">
        <div class="flex items-center justify-between mb-3">
            <h3 id="ov-countries-h" class="font-semibold text-gray-900 text-sm">Top countries</h3>
            <a href="{{ $link('countries') }}" class="text-xs text-forest-700 hover:underline">Map and all countries</a>
        </div>
        @include('admin.analytics.dashboard._countries-table', ['rows' => $countries, 'compact' => true])
    </section>

    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="ov-sources-h">
        <div class="flex items-center justify-between mb-3">
            <h3 id="ov-sources-h" class="font-semibold text-gray-900 text-sm">Where visits came from</h3>
            <a href="{{ $link('sources') }}" class="text-xs text-forest-700 hover:underline">All sources</a>
        </div>
        <x-chart.bars format="pct" title="Share of visits by traffic source" empty="No visits in this period."
            :rows="$sources->map(fn ($r) => ['label' => \App\Analytics\Models\Session::SOURCES[$r['key']] ?? $r['key'], 'value' => $r['share'], 'tip' => number_format($r['visits']).' visits'])" />
    </section>

    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="ov-devices-h">
        <div class="flex items-center justify-between mb-3">
            <h3 id="ov-devices-h" class="font-semibold text-gray-900 text-sm">Devices</h3>
            <a href="{{ $link('devices') }}" class="text-xs text-forest-700 hover:underline">Devices, browsers and systems</a>
        </div>
        <x-chart.bars format="pct" title="Share of visits by device" empty="No visits in this period."
            :rows="$devices->map(fn ($r) => ['label' => \App\Analytics\Reports\Report::DEVICES[$r['key']] ?? $r['key'], 'value' => $r['share'], 'tip' => number_format($r['visits']).' visits'])" />
    </section>
</div>

<p class="text-xs text-gray-500">
    {{ number_format($bots) }} {{ $bots === 1 ? 'request' : 'requests' }} from bots and automated browsers {{ $bots === 1 ? 'was' : 'were' }} filtered out in this period and {{ $bots === 1 ? 'is' : 'are' }} not counted above.
</p>
