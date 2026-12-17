@php $srcLabels = \App\Analytics\Models\Session::SOURCES; @endphp

<section class="bg-white rounded-xl border border-gray-200 p-5 mb-6 min-w-0" aria-labelledby="s-type-h">
    <h3 id="s-type-h" class="font-semibold text-gray-900 text-sm">Where visits came from</h3>
    <p class="text-xs text-gray-500 mb-3">
        Direct: typed or bookmarked, or the link's origin was not passed on. Organic search: search engine results.
        Paid search: search adverts. Social media, Referral (links on other websites) and Email: links from those.
    </p>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-chart.bars format="pct" title="Share of visits by traffic source" empty="No visits in this period."
            :rows="$sources->map(fn ($r) => ['label' => $srcLabels[$r['key']] ?? $r['key'], 'value' => $r['share'], 'tip' => number_format($r['visits']).' visits'])" />
        @include('admin.analytics.dashboard._breakdown-table', ['rows' => $sources, 'heading' => 'Source', 'filter' => 'source', 'labels' => $srcLabels])
    </div>
</section>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="s-ref-h">
        <h3 id="s-ref-h" class="font-semibold text-gray-900 text-sm">Referring websites</h3>
        <p class="text-xs text-gray-500 mb-3">Other websites, search engines and social networks that sent visits.</p>
        @if($referrers->isEmpty())
            <p class="text-sm text-gray-500 py-6 text-center">No visits came from another website in this period.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                        <th class="py-2 pr-3 font-medium">Website</th>
                        <th class="py-2 px-2 font-medium">Type</th>
                        <th class="py-2 px-2 font-medium text-right">Visits</th>
                        <th class="py-2 pl-2 font-medium text-right">Bounce rate</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($referrers as $r)
                    <tr>
                        <td class="py-2 pr-3 text-gray-900 max-w-[14rem] truncate" title="{{ $r['key'] }}">{{ $r['key'] }}</td>
                        <td class="py-2 px-2 text-gray-600 whitespace-nowrap">{{ $srcLabels[$r['type']] ?? $r['type'] }}</td>
                        <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['visits']) }}</td>
                        <td class="py-2 pl-2 text-right tabular-nums">{{ number_format($r['bounce_rate'], 0) }}%</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>

    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="s-utm-h">
        <h3 id="s-utm-h" class="font-semibold text-gray-900 text-sm">Campaigns (UTM tags)</h3>
        <p class="text-xs text-gray-500 mb-3">
            Visits from links tagged with <code class="text-[11px] bg-gray-100 rounded px-1">utm_source</code>, <code class="text-[11px] bg-gray-100 rounded px-1">utm_medium</code> or <code class="text-[11px] bg-gray-100 rounded px-1">utm_campaign</code>,
            for example in newsletters, adverts and social posts.
        </p>
        @if($campaigns->isEmpty())
            <p class="text-sm text-gray-500 py-6 text-center">No visits from tagged links in this period.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                        <th class="py-2 pr-3 font-medium">Campaign</th>
                        <th class="py-2 px-2 font-medium">Source / medium</th>
                        <th class="py-2 px-2 font-medium text-right">Visits</th>
                        <th class="py-2 pl-2 font-medium text-right">Bounce rate</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($campaigns as $r)
                    <tr>
                        <td class="py-2 pr-3 text-gray-900 max-w-[12rem] truncate" title="{{ $r['campaign'] }}">{{ $r['campaign'] ?? '(no campaign name)' }}</td>
                        <td class="py-2 px-2 text-gray-600 max-w-[12rem] truncate">{{ $r['source'] ?? '—' }} / {{ $r['medium'] ?? '—' }}</td>
                        <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['visits']) }}</td>
                        <td class="py-2 pl-2 text-right tabular-nums">{{ number_format($r['bounce_rate'], 0) }}%</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>
</div>
