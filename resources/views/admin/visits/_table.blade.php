{{--
    A breakdown table on Admin › Website Visits. Expects $title, $help, $rows
    (each with key, visits, visitors), $filter (a Report filter key, or null
    when rows cannot filter), $label (fn row => text) and $extra
    ([heading, fn row => text] or null). Uses $report and $n from the page.
--}}
@php $headingId = 'vt-' . \Illuminate\Support\Str::slug($title); @endphp
<section class="bg-white rounded-xl border border-gray-200 overflow-hidden" aria-labelledby="{{ $headingId }}">
    <h2 id="{{ $headingId }}" class="font-semibold text-gray-900 text-sm px-5 pt-5 @if(! $help) pb-3 @endif">{{ $title }}</h2>
    @if($help)<p class="text-xs text-gray-500 px-5 pb-3">{{ $help }}</p>@endif
    @if($rows->isEmpty())
    <p class="px-5 pb-5 text-sm text-gray-500">Nothing in this period.</p>
    @else
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-y border-gray-200"><tr>
                <th scope="col" class="text-left px-5 py-2 font-semibold text-gray-600 text-xs uppercase">{{ \Illuminate\Support\Str::singular($title) }}</th>
                <th scope="col" class="text-right px-5 py-2 font-semibold text-gray-600 text-xs uppercase">Visits</th>
                <th scope="col" class="text-right px-5 py-2 font-semibold text-gray-600 text-xs uppercase">Visitors</th>
                @if($extra)<th scope="col" class="text-right px-5 py-2 font-semibold text-gray-600 text-xs uppercase">{{ $extra[0] }}</th>@endif
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($rows as $r)
                <tr>
                    <td class="px-5 py-2 max-w-xs truncate">
                        @php $filterValue = isset($filterKey) ? $r[$filterKey] : $r['key']; @endphp
                        @if($filter && $filterValue !== null)
                        <a href="{{ route('admin.visits.index', $report->query([$filter => $filterValue])) }}" class="text-forest-800 hover:underline" title="Show only these visits">{{ $label($r) ?? '—' }}</a>
                        @else
                        {{ $label($r) ?? '—' }}
                        @endif
                    </td>
                    <td class="px-5 py-2 text-right tabular-nums">{{ $n($r['visits']) }}</td>
                    <td class="px-5 py-2 text-right tabular-nums">{{ $n($r['visitors']) }}</td>
                    @if($extra)<td class="px-5 py-2 text-right tabular-nums">{{ $extra[1]($r) }}</td>@endif
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
