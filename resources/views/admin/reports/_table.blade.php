{{-- A plain report table. $head, $rows, optional $numeric (column indexes from which values are numbers). --}}
@php $numeric = $numeric ?? 1; @endphp
@if(empty($rows))
<p class="text-sm text-gray-500 py-3">Nothing for this selection.</p>
@else
<div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-xs text-gray-600">
            <tr>@foreach($head as $i => $h)<th class="px-3 py-2 font-semibold {{ $i >= $numeric ? 'text-right' : 'text-left' }}">{{ $h }}</th>@endforeach</tr>
        </thead>
        <tbody class="divide-y divide-gray-50" style="font-variant-numeric: tabular-nums">
            @foreach($rows as $row)
            <tr>@foreach($row as $i => $v)<td class="px-3 py-1.5 {{ $i >= $numeric ? 'text-right' : 'text-left' }} text-gray-800">{{ is_float($v) ? number_format($v, 2) : (is_int($v) ? number_format($v) : $v) }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
