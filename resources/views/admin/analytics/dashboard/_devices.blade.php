@php $devLabels = \App\Analytics\Reports\Report::DEVICES; @endphp

<section class="bg-white rounded-xl border border-gray-200 p-5 mb-6 min-w-0" aria-labelledby="d-dev-h">
    <h3 id="d-dev-h" class="font-semibold text-gray-900 text-sm mb-3">Desktop, mobile and tablet</h3>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-chart.bars format="pct" title="Share of visits by device" empty="No visits in this period."
            :rows="$devices->map(fn ($r) => ['label' => $devLabels[$r['key']] ?? $r['key'], 'value' => $r['share'], 'tip' => number_format($r['visits']).' visits'])" />
        @include('admin.analytics.dashboard._breakdown-table', ['rows' => $devices, 'heading' => 'Device', 'filter' => 'device', 'labels' => $devLabels])
    </div>
</section>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="d-br-h">
        <h3 id="d-br-h" class="font-semibold text-gray-900 text-sm mb-3">Browsers</h3>
        @include('admin.analytics.dashboard._breakdown-table', ['rows' => $browsers, 'heading' => 'Browser', 'filter' => 'browser'])
    </section>
    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="d-os-h">
        <h3 id="d-os-h" class="font-semibold text-gray-900 text-sm mb-3">Operating systems</h3>
        @include('admin.analytics.dashboard._breakdown-table', ['rows' => $oses, 'heading' => 'Operating system', 'filter' => 'os'])
    </section>
</div>
<p class="mt-4 text-xs text-gray-500">Read from the name each browser sends with its requests. Nothing else about the device is collected.</p>
