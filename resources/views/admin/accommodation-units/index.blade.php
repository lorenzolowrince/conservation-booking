@extends('layouts.admin')

@section('title', 'Rooms: ' . $type->name)
@section('page_title', 'Rooms')

@section('content')

<div class="mb-5">
    <a href="{{ route('admin.accommodation-types.index') }}" class="text-sm text-forest-700 hover:underline">&larr; Accommodations</a>
    <h2 class="font-display text-xl font-bold text-gray-900 mt-2">{{ $type->name }}</h2>
    <p class="text-sm text-gray-500">{{ $type->conservationArea->short_name }} · up to {{ $type->capacity }} guests per room</p>
</div>

<div class="bg-white rounded-xl border border-gray-200 p-5 mb-5 text-sm text-gray-700 space-y-2">
    <p>
        Bookings are accepted for <strong>{{ $type->total_units }} {{ \Illuminate\Support\Str::plural('unit', $type->total_units) }}</strong> at a time
        (the unit count on the accommodation). Named rooms say which guest sleeps where; a room cannot be given to two bookings on the same night.
    </p>
    @if($units->isNotEmpty() && $activeCount !== (int) $type->total_units)
    <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-900 p-3 flex flex-col sm:flex-row sm:items-center gap-3 justify-between">
        <span>
            {{ $activeCount }} {{ \Illuminate\Support\Str::plural('room', $activeCount) }} in use, but bookings are accepted for {{ $type->total_units }}.
            @if($activeCount < $type->total_units) Some guests may end up with no room to give. @endif
        </span>
        @can('accommodation.edit', $type)
        <form action="{{ route('admin.rooms.match-count', $type) }}" method="POST"
              onsubmit="return confirm('Accept bookings for {{ $activeCount }} unit(s) at a time from now on?')">
            @csrf @method('PATCH')
            <button type="submit" class="btn-secondary text-xs py-1.5 px-3 whitespace-nowrap">Accept {{ $activeCount }} at a time</button>
        </form>
        @endcan
    </div>
    @endif
</div>

@can('units.create', $type)
<div class="bg-white rounded-xl border border-gray-200 p-5 mb-5" x-data="{ mode: @js(old('mode', $units->isEmpty() ? 'series' : 'single')) }">
    <h3 class="font-display font-bold text-gray-900 mb-3">Add rooms</h3>
    <form action="{{ route('admin.rooms.store', $type) }}" method="POST" class="flex flex-wrap items-end gap-3">
        @csrf
        <div>
            <label class="form-label text-xs" for="mode">Add</label>
            <select id="mode" name="mode" class="form-input text-sm py-2" x-model="mode">
                <option value="single">One room</option>
                <option value="series">A numbered series</option>
            </select>
        </div>
        <div x-show="mode === 'single'">
            <label class="form-label text-xs" for="room-name">Name</label>
            <input id="room-name" type="text" name="name" maxlength="100" class="form-input text-sm py-2" value="{{ old('name') }}" placeholder="e.g. Chalet 3" :required="mode === 'single'">
        </div>
        <div x-show="mode === 'series'" x-cloak class="flex items-end gap-2">
            <div>
                <label class="form-label text-xs" for="prefix">Name</label>
                <input id="prefix" type="text" name="prefix" maxlength="80" class="form-input text-sm py-2 w-36" value="{{ old('prefix', $type->name) }}" :required="mode === 'series'">
            </div>
            <div>
                <label class="form-label text-xs" for="from">From</label>
                <input id="from" type="number" name="from" min="0" max="9999" class="form-input text-sm py-2 w-20" value="{{ old('from', 1) }}">
            </div>
            <div>
                <label class="form-label text-xs" for="to">To</label>
                <input id="to" type="number" name="to" min="0" max="9999" class="form-input text-sm py-2 w-20" value="{{ old('to', max(1, (int) $type->total_units)) }}">
            </div>
        </div>
        <div>
            <label class="form-label text-xs" for="notes">Notes (optional)</label>
            <input id="notes" type="text" name="notes" maxlength="255" class="form-input text-sm py-2" value="{{ old('notes') }}" placeholder="e.g. river view">
        </div>
        <button type="submit" class="btn-primary text-sm py-2 px-4">Add</button>
    </form>
    @if($errors->any())
    <div class="text-sm text-red-700 mt-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
</div>
@endcan

<div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Room</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Now and next</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">In use</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($units as $unit)
                @php $canEdit = auth()->user()->can('units.edit', $unit); @endphp
                <tr class="{{ $unit->is_active ? '' : 'bg-gray-50 text-gray-500' }}" x-data="{ editing: false }">
                    <td class="px-4 py-3 align-top">
                        <div x-show="! editing">
                            <div class="font-medium text-gray-900">{{ $unit->name }}</div>
                            @if($unit->notes)<div class="text-xs text-gray-500">{{ $unit->notes }}</div>@endif
                        </div>
                        @if($canEdit)
                        <form x-show="editing" x-cloak action="{{ route('admin.rooms.update', $unit) }}" method="POST" class="space-y-2">
                            @csrf @method('PATCH')
                            <input type="text" name="name" value="{{ $unit->name }}" maxlength="100" class="form-input text-sm py-1.5" required aria-label="Room name">
                            <input type="text" name="notes" value="{{ $unit->notes }}" maxlength="255" class="form-input text-sm py-1.5" placeholder="Notes" aria-label="Notes">
                            <div class="flex items-center gap-3">
                                <label class="text-xs text-gray-600">Order <input type="number" name="sort_order" value="{{ $unit->sort_order }}" min="0" class="form-input text-xs py-1 w-20 inline-block"></label>
                                <label class="text-xs text-gray-600 flex items-center gap-1">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" name="is_active" value="1" @checked($unit->is_active) class="w-4 h-4 text-forest-600 rounded"> In use
                                </label>
                            </div>
                            <div class="flex gap-2">
                                <button type="submit" class="btn-primary text-xs py-1.5 px-3">Save</button>
                                <button type="button" class="btn-secondary text-xs py-1.5 px-3" @click="editing = false">Cancel</button>
                            </div>
                        </form>
                        @endif
                    </td>
                    <td class="px-4 py-3 align-top text-xs">
                        @forelse(($stays[$unit->id] ?? collect())->take(2) as $stay)
                        <div>
                            <a href="{{ route('admin.bookings.show', $stay->id) }}" class="text-forest-700 hover:underline">{{ $stay->booking_ref }}</a>
                            {{ $stay->contact_name }} ·
                            {{ \Illuminate\Support\Carbon::parse($stay->check_in_date)->format('d M') }} – {{ \Illuminate\Support\Carbon::parse($stay->check_out_date)->format('d M') }}
                            @if(substr($stay->check_in_date, 0, 10) <= $today)<span class="badge bg-forest-100 text-forest-700 ml-1">In now</span>@endif
                        </div>
                        @empty
                        <span class="text-gray-400">Nothing booked</span>
                        @endforelse
                    </td>
                    <td class="px-4 py-3 align-top">
                        @if($unit->is_active)
                        <span class="badge bg-green-100 text-green-700">In use</span>
                        @else
                        <span class="badge bg-gray-100 text-gray-500">Out of use</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 align-top text-right whitespace-nowrap">
                        @if($canEdit)
                        <button type="button" class="text-forest-600 text-xs hover:underline font-medium" x-show="! editing" @click="editing = true">Edit</button>
                        @endif
                        @can('units.delete', $unit)
                        @if($unit->bookings_count === 0)
                        <form action="{{ route('admin.rooms.destroy', $unit) }}" method="POST" class="inline"
                              onsubmit="return confirm('Delete {{ addslashes($unit->name) }}?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-red-500 text-xs hover:underline font-medium ml-2">Delete</button>
                        </form>
                        @endif
                        @endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="px-4 py-10 text-center text-gray-400">No rooms yet. Add them above to start giving rooms to guests.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
