{{-- Countries: $rows from Report::countries(); $compact hides the extra columns. Each name filters the dashboard to that country. --}}
@if($rows->isEmpty())
    <p class="text-sm text-gray-500 py-6 text-center">No visits in this period.</p>
@else
<div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead>
            <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                <th class="py-2 pr-3 font-medium">Country</th>
                <th class="py-2 px-2 font-medium text-right">Visitors</th>
                <th class="py-2 px-2 font-medium text-right">Visits</th>
                <th class="py-2 px-2 font-medium text-right">Share of visits</th>
                @empty($compact)
                <th class="py-2 px-2 font-medium text-right">Bounce rate</th>
                <th class="py-2 pl-2 font-medium text-right">Average visit</th>
                @endempty
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
            @foreach($rows as $r)
            <tr>
                <td class="py-2 pr-3">
                    <a href="{{ $link('countries', ['country' => $r['key'] ?? 'unknown']) }}" class="inline-flex items-center gap-2 text-gray-900 hover:text-forest-700 hover:underline"
                       title="Show only visits from {{ $r['label'] }}">
                        @if($r['flag'])
                            <img src="{{ $r['flag'] }}" alt="" width="20" height="15" loading="lazy" class="w-5 h-[15px] rounded-[2px] ring-1 ring-black/10 object-cover">
                        @else
                            <span class="w-5 h-[15px] rounded-[2px] bg-gray-100 ring-1 ring-black/10" aria-hidden="true"></span>
                        @endif
                        {{ $r['label'] }}
                    </a>
                </td>
                <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['visitors']) }}</td>
                <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['visits']) }}</td>
                <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['share'], 1) }}%</td>
                @empty($compact)
                <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['bounce_rate'], 0) }}%</td>
                <td class="py-2 pl-2 text-right tabular-nums">{{ $dur($r['duration']) }}</td>
                @endempty
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
