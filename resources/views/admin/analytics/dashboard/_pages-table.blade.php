{{-- Most viewed pages: $rows from Report::pages(); $compact hides the extra columns. --}}
@if($rows->isEmpty())
    <p class="text-sm text-gray-500 py-6 text-center">No page views in this period.</p>
@else
<div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead>
            <tr class="text-left text-xs text-gray-500 border-b border-gray-100">
                <th class="py-2 pr-3 font-medium">Page</th>
                <th class="py-2 px-2 font-medium text-right">Views</th>
                <th class="py-2 px-2 font-medium text-right">Visitors</th>
                @empty($compact)
                <th class="py-2 pl-2 font-medium text-right">Average time on page</th>
                @endempty
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
            @foreach($rows as $r)
            <tr>
                <td class="py-2 pr-3 max-w-[22rem]">
                    <a href="{{ rtrim($website->url, '/').$r['path'] }}" target="_blank" rel="noopener noreferrer" class="block truncate font-mono text-xs text-gray-900 hover:text-forest-700 hover:underline" title="{{ $r['path'] }}">{{ $r['path'] }}</a>
                    @if($r['title'])<span class="block truncate text-xs text-gray-500" title="{{ $r['title'] }}">{{ $r['title'] }}</span>@endif
                </td>
                <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['views']) }}</td>
                <td class="py-2 px-2 text-right tabular-nums">{{ number_format($r['visitors']) }}</td>
                @empty($compact)
                <td class="py-2 pl-2 text-right tabular-nums">{{ $dur($r['engaged']) }}</td>
                @endempty
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
