<section class="bg-white rounded-xl border border-gray-200 p-5 mb-6 min-w-0" aria-labelledby="p-top-h">
    <h3 id="p-top-h" class="font-semibold text-gray-900 text-sm">Most viewed pages</h3>
    <p class="text-xs text-gray-500 mb-3">
        Up to 50 pages. Addresses are shown without anything after "?", which can hold personal details.
        Time on page counts only while the page was on screen, and only for views where it could be measured.
    </p>
    @include('admin.analytics.dashboard._pages-table', ['rows' => $pages])
</section>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="p-land-h">
        <h3 id="p-land-h" class="font-semibold text-gray-900 text-sm">Landing pages</h3>
        <p class="text-xs text-gray-500 mb-3">The first page of each visit. Bounce rate: visits that left from this page without doing anything else.</p>
        @if($landing->isEmpty())
            <p class="text-sm text-gray-500 py-6 text-center">No visits in this period.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                        <th class="py-2 pr-3 font-medium">Page</th>
                        <th class="py-2 px-2 font-medium text-right">Visits</th>
                        <th class="py-2 px-2 font-medium text-right">Bounce rate</th>
                        <th class="py-2 pl-2 font-medium text-right">Average visit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($landing as $r)
                    <tr>
                        <td class="py-2 pr-3 font-mono text-xs text-gray-900 max-w-[16rem] truncate" title="{{ $r['path'] }}">{{ $r['path'] ?? '—' }}</td>
                        <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['visits']) }}</td>
                        <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['bounce_rate'], 0) }}%</td>
                        <td class="py-2 pl-2 text-right tabular-nums">{{ $dur($r['duration']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>

    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="p-exit-h">
        <h3 id="p-exit-h" class="font-semibold text-gray-900 text-sm">Exit pages</h3>
        <p class="text-xs text-gray-500 mb-3">The last page of each visit. Exit rate: how many of the page's views were the last of a visit.</p>
        @if($exits->isEmpty())
            <p class="text-sm text-gray-500 py-6 text-center">No visits in this period.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                        <th class="py-2 pr-3 font-medium">Page</th>
                        <th class="py-2 px-2 font-medium text-right">Exits</th>
                        <th class="py-2 px-2 font-medium text-right">Page views</th>
                        <th class="py-2 pl-2 font-medium text-right">Exit rate</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($exits as $r)
                    <tr>
                        <td class="py-2 pr-3 font-mono text-xs text-gray-900 max-w-[16rem] truncate" title="{{ $r['path'] }}">{{ $r['path'] ?? '—' }}</td>
                        <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['visits']) }}</td>
                        <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['views']) }}</td>
                        <td class="py-2 pl-2 text-right tabular-nums">{{ $pct($r['exit_rate'], 0) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>
</div>
