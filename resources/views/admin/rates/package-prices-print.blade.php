@extends('admin.rates.print-layout')

@section('title', 'Package prices')
@section('orientation', 'landscape')

@section('heading')
    <div class="text-lg font-semibold">Package prices</div>
    <div class="text-xs text-gray-600">{{ $area?->name }}</div>
    <div class="text-xs text-gray-600">{{ $card->name }} ({{ $card->status }}) · valid {{ $card->valid_from->format('d M Y') }} – {{ $card->valid_to->format('d M Y') }}</div>
@endsection

@section('content')
@php $th = 'px-2 py-1.5 font-semibold text-[11px] uppercase tracking-wide border-b border-gray-300'; @endphp
<table class="w-full text-xs">
    <thead><tr>
        <th class="{{ $th }} text-left">Market</th><th class="{{ $th }} text-left">Room</th><th class="{{ $th }} text-left">Stay</th>
        <th class="{{ $th }} text-left">Occupancy</th><th class="{{ $th }} text-right">Compulsory</th><th class="{{ $th }} text-right">Experience</th>
        <th class="{{ $th }} text-right">Room</th><th class="{{ $th }} text-right">Pre-tax</th><th class="{{ $th }} text-right">SST</th>
        <th class="{{ $th }} text-right">TTX</th><th class="{{ $th }} text-right">Price per person (RM)</th>
    </tr></thead>
    <tbody>
        @foreach($prices as $p)
        <tr class="border-b border-gray-100 break-inside-avoid">
            <td class="px-2 py-1">{{ $p->market === 'LOCAL' ? 'Malaysian' : 'International' }}</td>
            <td class="px-2 py-1">{{ $p->roomType->name }}</td>
            <td class="px-2 py-1">{{ $p->stayDuration->code }}</td>
            <td class="px-2 py-1">{{ $occupancy[$p->occupancy] }}</td>
            @foreach(['compulsory_fee', 'experience_amount', 'room_amount', 'subtotal_rounded', 'sst_amount', 'ttx_amount'] as $col)
            <td class="px-2 py-1 text-right tabular-nums">{{ number_format($p->{$col}, 2) }}</td>
            @endforeach
            <td class="px-2 py-1 text-right tabular-nums font-semibold">
                {{ number_format($p->payable(), 2) }}@if($p->manual_override_total !== null)<sup>*</sup>@endif
            </td>
        </tr>
        @endforeach
    </tbody>
</table>
@if($prices->whereNotNull('manual_override_total')->isNotEmpty())
<p class="text-[11px] text-gray-600 mt-3">* Manually set price.</p>
@endif
@endsection
