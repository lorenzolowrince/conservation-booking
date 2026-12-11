@extends('layouts.admin')

@section('title', 'Package Prices')
@section('page_title', 'Visitor Rates · Package Prices')

@section('content')
@php
    $th = 'px-2.5 py-2.5 font-semibold text-gray-600 text-xs uppercase tracking-wide';
    $query = array_filter(['card' => $card->id, 'area' => $area?->id] + $filters);
@endphp
@include('admin.rates.partials.toolbar', ['keep' => ['area' => $area?->id] + $filters])
@include('admin.rates.partials.errors')

<div class="flex flex-wrap items-end gap-3 mb-4">
    <form method="GET" class="flex flex-wrap items-end gap-3">
        <input type="hidden" name="card" value="{{ $card->id }}">
        <div><label class="block text-xs font-medium text-gray-600 mb-1" for="f-area">Area</label>
            <select id="f-area" name="area" class="rate-select">@foreach($areas as $a)<option value="{{ $a->id }}" @selected($a->id === $area?->id)>{{ $a->short_name }}</option>@endforeach</select></div>
        <div><label class="block text-xs font-medium text-gray-600 mb-1" for="f-market">Market</label>
            <select id="f-market" name="market" class="rate-select"><option value="">All</option>
                <option value="LOCAL" @selected(($filters['market'] ?? '') === 'LOCAL')>Malaysian</option>
                <option value="INTL" @selected(($filters['market'] ?? '') === 'INTL')>International</option></select></div>
        <div><label class="block text-xs font-medium text-gray-600 mb-1" for="f-room">Room type</label>
            <select id="f-room" name="room" class="rate-select"><option value="">All</option>
                @foreach($rooms as $r)<option value="{{ $r->id }}" @selected(($filters['room'] ?? '') == $r->id)>{{ $r->name }}</option>@endforeach</select></div>
        <div><label class="block text-xs font-medium text-gray-600 mb-1" for="f-stay">Stay</label>
            <select id="f-stay" name="stay" class="rate-select"><option value="">All</option>
                @foreach($durations as $d)<option value="{{ $d->id }}" @selected(($filters['stay'] ?? '') == $d->id)>{{ $d->code }}</option>@endforeach</select></div>
        <button class="btn-ghost text-sm py-1.5 px-3 ring-1 ring-gray-300">Filter</button>
    </form>
    <div class="flex flex-wrap items-center gap-2 sm:ml-auto">
        <a href="{{ route('admin.rates.package-prices.export', $query) }}" class="btn-secondary text-sm py-2 px-4">Export Excel</a>
        <a href="{{ route('admin.rates.package-prices.index', $query + ['print' => 1]) }}" target="_blank" class="btn-secondary text-sm py-2 px-4">Print / PDF</a>
        @if($editable && $area)
        <form method="POST" action="{{ route('admin.rates.package-prices.regenerate') }}" class="flex items-center gap-2">
            @csrf
            <input type="hidden" name="area" value="{{ $area->id }}">
            @include('admin.rates.partials.confirm-active')
            <button class="btn-primary text-sm py-2 px-4">Regenerate</button>
        </form>
        @endif
    </div>
</div>

@if(session()->has('regenerated'))
<div class="bg-white rounded-xl border border-amber-200 mb-5 overflow-hidden">
    <div class="px-4 py-3 bg-amber-50 border-b border-amber-200">
        <h2 class="font-semibold text-amber-900">{{ $changes->count() }} final total(s) changed by the last regeneration</h2>
        @if($changes->where('has_override', true)->isNotEmpty())<p class="text-xs text-amber-800">Rows marked “override” still charge their manual amount. Review them.</p>@endif
    </div>
    @if($changes->isNotEmpty())
    <div class="relative overflow-x-auto max-h-80">
        <table class="w-full text-sm">
            <thead class="bg-gray-50"><tr>
                <th class="{{ $th }} text-left">Market</th><th class="{{ $th }} text-left">Room</th><th class="{{ $th }} text-left">Stay</th>
                <th class="{{ $th }} text-left">Occupancy</th><th class="{{ $th }} text-right">Old</th><th class="{{ $th }} text-right">New</th><th class="{{ $th }} text-right">Change</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($changes as $c)
                <tr>
                    <td class="px-3 py-1.5">{{ $c['market'] === 'LOCAL' ? 'Malaysian' : 'International' }}</td>
                    <td class="px-3 py-1.5">{{ $c['room'] }}</td>
                    <td class="px-3 py-1.5">{{ $c['stay'] }}</td>
                    <td class="px-3 py-1.5">{{ $occupancy[$c['occupancy']] }} @if($c['has_override'])<span class="badge bg-purple-100 text-purple-800">override</span>@endif</td>
                    <td class="px-3 py-1.5 text-right tabular-nums text-gray-500">{{ $c['old_total'] !== null ? number_format($c['old_total'], 2) : 'new' }}</td>
                    <td class="px-3 py-1.5 text-right tabular-nums font-medium">{{ number_format($c['new_total'], 2) }}</td>
                    <td class="px-3 py-1.5 text-right tabular-nums {{ ($c['old_total'] ?? 0) <= $c['new_total'] ? 'text-red-700' : 'text-green-700' }}">
                        @if($c['old_total'] !== null){{ sprintf('%+.2f', $c['new_total'] - $c['old_total']) }}@endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endif

<div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th scope="col" class="{{ $th }} text-left">Market</th>
                    <th scope="col" class="{{ $th }} text-left">Room</th>
                    <th scope="col" class="{{ $th }} text-left">Stay</th>
                    <th scope="col" class="{{ $th }} text-left">Occupancy</th>
                    <th scope="col" class="{{ $th }} text-right">Compulsory</th>
                    <th scope="col" class="{{ $th }} text-right">Experience</th>
                    <th scope="col" class="{{ $th }} text-right">Room only</th>
                    <th scope="col" class="{{ $th }} text-right">Pre-tax rounded</th>
                    <th scope="col" class="{{ $th }} text-right">SST</th>
                    <th scope="col" class="{{ $th }} text-right">TTX</th>
                    <th scope="col" class="{{ $th }} text-right">Final total</th>
                    <th scope="col" class="{{ $th }} text-left">Override</th>
                </tr>
            </thead>
            @forelse($prices as $p)
            <tbody class="border-b border-gray-100" x-data="{ open: {{ $errors->any() && old('price_id') == $p->id ? 'true' : 'false' }} }">
                <tr class="hover:bg-gray-50">
                    <td class="px-2.5 py-2"><abbr title="{{ $p->market === 'LOCAL' ? 'Malaysian' : 'International' }}" class="no-underline">{{ $p->market === 'LOCAL' ? 'MY' : 'Intl' }}</abbr></td>
                    <td class="px-2.5 py-2 min-w-28">{{ $p->roomType->name }}</td>
                    <td class="px-2.5 py-2">{{ $p->stayDuration->code }}</td>
                    <td class="px-2.5 py-2 min-w-24">{{ $occupancy[$p->occupancy] }}</td>
                    @foreach(['compulsory_fee', 'experience_amount', 'room_amount', 'subtotal_rounded', 'sst_amount', 'ttx_amount'] as $col)
                    <td class="px-2.5 py-2 text-right tabular-nums text-gray-700">{{ number_format($p->{$col}, 2) }}</td>
                    @endforeach
                    <td class="px-2.5 py-2 text-right tabular-nums font-semibold {{ $p->manual_override_total !== null ? 'text-gray-400 line-through' : 'text-gray-900' }}">{{ number_format($p->final_total, 2) }}</td>
                    <td class="px-2.5 py-2 whitespace-nowrap">
                        @if($p->manual_override_total !== null)
                            <span class="badge bg-purple-100 text-purple-800" title="{{ $p->override_reason }}">RM {{ number_format($p->manual_override_total, 2) }}</span>
                        @endif
                        @if($editable)
                        <button type="button" @click="open = !open" :aria-expanded="open.toString()" class="text-forest-700 text-xs font-medium hover:underline">{{ $p->manual_override_total !== null ? 'Change' : 'Override' }}</button>
                        @endif
                    </td>
                </tr>
                @if($p->manual_override_total !== null)
                <tr><td colspan="12" class="px-2.5 pb-2 -mt-1 text-xs text-gray-500 text-right">Override reason: {{ $p->override_reason }}</td></tr>
                @endif
                @if($editable)
                <tr x-show="open" x-cloak class="bg-purple-50/40">
                    <td colspan="12" class="px-2.5 py-3">
                        <div class="flex flex-wrap items-center justify-end gap-3">
                            <form method="POST" action="{{ route('admin.rates.package-prices.override', $p) }}" class="flex flex-wrap items-center gap-2">
                                @csrf @method('PUT')
                                <input type="hidden" name="price_id" value="{{ $p->id }}">
                                <span class="text-xs font-medium text-gray-700">Price per person for {{ $p->roomType->name }} {{ $p->stayDuration->code }}, {{ $occupancy[$p->occupancy] }}:</span>
                                <input name="manual_override_total" type="number" step="0.01" min="0" required class="rate-input w-28" placeholder="Amount RM"
                                       value="{{ old('price_id') == $p->id ? old('manual_override_total') : $p->manual_override_total }}" aria-label="Override amount">
                                <input name="override_reason" required maxlength="255" class="rate-select w-72" placeholder="Reason (required)"
                                       value="{{ old('price_id') == $p->id ? old('override_reason') : $p->override_reason }}" aria-label="Override reason">
                                @include('admin.rates.partials.confirm-active')
                                <button class="btn-primary text-xs py-1.5 px-3">Save override</button>
                            </form>
                            @if($p->manual_override_total !== null)
                            <form method="POST" action="{{ route('admin.rates.package-prices.override.clear', $p) }}" class="flex items-center gap-2">
                                @csrf @method('DELETE')
                                @include('admin.rates.partials.confirm-active')
                                <button class="text-red-600 text-xs hover:underline">Remove override</button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endif
            </tbody>
            @empty
            <tbody><tr><td colspan="12" class="px-4 py-10 text-center text-gray-400">No package prices.@if($editable) Press Regenerate to build them from the rates.@endif</td></tr></tbody>
            @endforelse
        </table>
    </div>
</div>
<p class="text-xs text-gray-500 mt-3">Per person. Guests pay the override where one is set, otherwise the final total.</p>
@endsection
