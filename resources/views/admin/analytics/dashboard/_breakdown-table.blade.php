{{--
    A breakdown of visits (Report::breakdown) as a table. $rows, $heading (first column),
    $filter (query key the names filter by), $labels (key => display name, optional).
--}}
@if($rows->isEmpty())
    <p class="text-sm text-gray-500 py-6 text-center">No visits in this period.</p>
@else
<div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead>
            <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                <th class="py-2 pr-3 font-medium">{{ $heading }}</th>
                <th class="py-2 px-2 font-medium text-right">Visitors</th>
                <th class="py-2 px-2 font-medium text-right">Visits</th>
                <th class="py-2 px-2 font-medium text-right">Share</th>
                <th class="py-2 pl-2 font-medium text-right">Bounce rate</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
            @foreach($rows as $r)
            @php $name = ($labels ?? [])[$r['key']] ?? $r['key']; @endphp
            <tr>
                <td class="py-2 pr-3">
                    @if($r['key'] !== null && ! isset($report->filters[$filter]))
                        <a href="{{ $link(null, [$filter => $r['key']]) }}" class="text-gray-900 hover:text-forest-700 hover:underline" title="Show only these visits">{{ $name }}</a>
                    @else
                        {{ $name ?? 'Unknown' }}
                    @endif
                </td>
                <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['visitors']) }}</td>
                <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['visits']) }}</td>
                <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['share'], 1) }}%</td>
                <td class="py-2 pl-2 text-right tabular-nums">{{ number_format($r['bounce_rate'], 0) }}%</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
