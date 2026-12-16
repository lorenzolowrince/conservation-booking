@extends('layouts.admin')

@section('title', 'Rooms and units')
@section('page_title', 'Room / Unit Management')

@section('content')
@include('admin.partials.area-filter')
<p class="text-sm text-gray-600 mb-5 max-w-3xl">
    Each accommodation takes bookings for its number of units. Named rooms say which guest sleeps where. Choose an accommodation to add or change its rooms.
</p>
<div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200 text-xs text-gray-600">
                <tr>
                    <th class="text-left px-4 py-3 font-semibold uppercase tracking-wide">Accommodation</th>
                    <th class="text-left px-4 py-3 font-semibold uppercase tracking-wide">Area</th>
                    <th class="text-right px-4 py-3 font-semibold uppercase tracking-wide">Units (bookable)</th>
                    <th class="text-right px-4 py-3 font-semibold uppercase tracking-wide">Named rooms in use</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50" style="font-variant-numeric: tabular-nums">
                @forelse($types as $t)
                <tr class="{{ $t->is_active ? '' : 'text-gray-400' }}">
                    <td class="px-4 py-3 font-medium {{ $t->is_active ? 'text-gray-900' : '' }}">{{ $t->name }}@unless($t->is_active) <span class="text-xs">(not in use)</span>@endunless</td>
                    <td class="px-4 py-3 text-gray-600">{{ $t->conservationArea?->short_name }}</td>
                    <td class="px-4 py-3 text-right">{{ $t->total_units }}</td>
                    <td class="px-4 py-3 text-right">
                        {{ $t->active_units_count }}
                        @if($t->units_count && $t->active_units_count !== (int) $t->total_units)<span class="block text-[11px] text-amber-700">Differs from units</span>@endif
                        @if(! $t->units_count)<span class="block text-[11px] text-gray-500">None named yet</span>@endif
                    </td>
                    <td class="px-4 py-3 text-right"><a href="{{ route('admin.rooms.index', $t) }}" class="text-forest-700 text-xs font-medium hover:underline">Rooms</a></td>
                </tr>
                @empty
                <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">No accommodation in your areas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
