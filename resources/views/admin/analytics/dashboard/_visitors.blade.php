@php
    [$now, $before, $change] = [$overview['now'], $overview['before'], $overview['change']];
    $unitLabel = ['hour' => 'Hour', 'day' => 'Day', 'month' => 'Month'][$trend['unit']];
    $newShare = $now['visitors'] ? $now['new'] / $now['visitors'] * 100 : null;
@endphp

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
    @include('admin.analytics.dashboard._kpi', ['label' => 'Visitors', 'value' => $num($now['visitors']), 'change' => $change['visitors'], 'before' => $num($before['visitors'])])
    @include('admin.analytics.dashboard._kpi', ['label' => 'New visitors', 'value' => $num($now['new']), 'change' => $change['new'], 'before' => $num($before['new']), 'note' => $newShare === null ? null : number_format($newShare, 0).'% of visitors'])
    @include('admin.analytics.dashboard._kpi', ['label' => 'Returning visitors', 'value' => $num($now['returning']), 'change' => $change['returning'], 'before' => $num($before['returning']), 'note' => $newShare === null ? null : number_format(100 - $newShare, 0).'% of visitors'])
    @include('admin.analytics.dashboard._kpi', ['label' => 'Visits per visitor', 'value' => $now['visitors'] ? number_format($now['visits'] / $now['visitors'], 2) : '—', 'change' => null, 'before' => $before['visitors'] ? number_format($before['visits'] / $before['visitors'], 2) : '—'])
</div>

<div class="mb-6 rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-700">
    <p class="font-medium text-gray-900">How visitors are counted</p>
    <p class="mt-1">
        A visitor who allows statistics gets a random ID kept in their browser, so they are recognised when they come back.
        Everyone else is counted with an ID that changes every day: they are recognised as returning only within the same day, and over several days one person can be counted more than once.
        @if($lasting !== null)
            In this period, <strong>{{ number_format($lasting, 0) }}%</strong> of visitors had a lasting ID.
        @endif
    </p>
</div>

<section class="bg-white rounded-xl border border-gray-200 p-5 mb-6" aria-labelledby="v-trend-h">
    <h3 id="v-trend-h" class="font-semibold text-gray-900 text-sm mb-3">Visits and page views</h3>
    <x-chart.line :labels="$trend['labels']" :unit="$unitLabel" title="Visits and page views per {{ strtolower($unitLabel) }}"
        :series="[
            ['name' => 'Visits', 'values' => $trend['visits'], 'color' => 'var(--series-1)'],
            ['name' => 'Page views', 'values' => $trend['views'], 'color' => 'var(--series-2)'],
        ]"
        empty="No visits in this period." />
</section>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-4 mb-6">
    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="v-depth-h">
        <h3 id="v-depth-h" class="font-semibold text-gray-900 text-sm">Pages seen per visit</h3>
        <p class="text-xs text-gray-500 mb-3">Average {{ $now['pages_per_visit'] === null ? '—' : number_format($now['pages_per_visit'], 1) }} pages · bounce rate {{ $pct($now['bounce_rate'], 0) }}</p>
        <x-chart.bars title="Visits by number of pages seen" empty="No visits in this period." :rows="$depth" />
    </section>
    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="v-dur-h">
        <h3 id="v-dur-h" class="font-semibold text-gray-900 text-sm">How long visits lasted</h3>
        <p class="text-xs text-gray-500 mb-3">Average {{ $dur($now['duration']) }}, from the first page opened to the last activity</p>
        <x-chart.bars title="Visits by length" empty="No visits in this period." :rows="$durations" />
    </section>
</div>

<section class="bg-white rounded-xl border border-gray-200 p-5" aria-labelledby="v-journeys-h">
    <h3 id="v-journeys-h" class="font-semibold text-gray-900 text-sm">Where visitors go next</h3>
    <p class="text-xs text-gray-500 mb-3">The most common moves from one page to another during a visit. Landing and exit pages are on the <a href="{{ $link('pages') }}" class="text-forest-700 hover:underline">Pages</a> tab.</p>
    @if($journeys->isEmpty())
        <p class="text-sm text-gray-500 py-6 text-center">No visits in this period went on to a second page.</p>
    @else
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                    <th class="py-2 pr-3 font-medium">From page</th>
                    <th class="py-2 pr-3 font-medium"><span class="sr-only">then</span></th>
                    <th class="py-2 pr-3 font-medium">To page</th>
                    <th class="py-2 pl-2 font-medium text-right">Times</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @foreach($journeys as $j)
                <tr>
                    <td class="py-2 pr-3 font-mono text-xs text-gray-900 max-w-[18rem] truncate" title="{{ $j['from'] }}">{{ $j['from'] }}</td>
                    <td class="py-2 pr-3 text-gray-400" aria-hidden="true">&rarr;</td>
                    <td class="py-2 pr-3 font-mono text-xs text-gray-900 max-w-[18rem] truncate" title="{{ $j['to'] }}">{{ $j['to'] }}</td>
                    <td class="py-2 pl-2 text-right tabular-nums">{{ number_format($j['moves']) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
