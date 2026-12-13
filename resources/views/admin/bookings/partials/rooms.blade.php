{{-- Named rooms given to this booking. Expects $booking, $roomOptions, $suggestedRooms. --}}
@if($booking->accommodation_type_id)
@php
    $needed = $booking->roomsRequired();
    $assignedIds = $booking->rooms->pluck('id')->all();
    $preselect = $assignedIds ?: $suggestedRooms;
    $active = in_array($booking->status, \App\Models\Booking::ACTIVE_STATUSES, true);
    $canEdit = auth()->user()->can('bookings.edit', $booking);
@endphp
<div class="bg-white rounded-xl border border-gray-200 p-6" id="rooms">
    <div class="flex items-start justify-between gap-3 mb-3">
        <div>
            <h2 class="font-display font-bold text-gray-900">Rooms</h2>
            <p class="text-xs text-gray-500 mt-0.5">
                {{ $booking->accommodationType->name }}: this party needs {{ $needed }} {{ \Illuminate\Support\Str::plural('room', $needed) }}.
            </p>
        </div>
        @can('units.view', $booking)
        <a href="{{ route('admin.rooms.index', $booking->accommodation_type_id) }}" class="text-xs text-forest-700 hover:underline shrink-0">All rooms</a>
        @endcan
    </div>

    @if($booking->rooms->isNotEmpty())
    <p class="text-sm text-gray-900 mb-3">
        Given: <strong>{{ $booking->rooms->pluck('name')->join(', ') }}</strong>
        @if($booking->rooms->count() < $needed)
        <span class="text-amber-700">({{ $needed - $booking->rooms->count() }} more needed)</span>
        @endif
    </p>
    @elseif($active)
    <p class="text-sm text-amber-700 mb-3">No room given yet.</p>
    @endif

    @if($roomOptions->isEmpty())
    <p class="text-sm text-gray-500">
        No named rooms yet for {{ $booking->accommodationType->name }}.
        @can('units.create', $booking) <a href="{{ route('admin.rooms.index', $booking->accommodation_type_id) }}" class="text-forest-700 hover:underline">Add rooms</a>. @endcan
    </p>
    @elseif($canEdit && $active)
    <form action="{{ route('admin.bookings.rooms', $booking) }}" method="POST" x-data="{ chosen: @js(array_map('intval', $preselect)), max: {{ $needed }} }">
        @csrf @method('PUT')
        @if(! $assignedIds && $suggestedRooms)
        <p class="text-xs text-gray-500 mb-2">Suggested: the first free {{ \Illuminate\Support\Str::plural('room', count($suggestedRooms)) }}. Check and save.</p>
        @endif
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
            @foreach($roomOptions as $o)
            @php $u = $o['unit']; $usable = ($o['free'] && $u->is_active) || $o['assigned']; @endphp
            <label class="flex items-start gap-2 rounded-lg border px-3 py-2 text-sm {{ $usable ? 'border-gray-200 cursor-pointer hover:bg-gray-50' : 'border-gray-100 bg-gray-50 text-gray-400' }}">
                <input type="checkbox" name="rooms[]" value="{{ $u->id }}" class="mt-0.5 w-4 h-4 text-forest-600 rounded"
                       x-model.number="chosen"
                       @if($usable) :disabled="! chosen.includes({{ $u->id }}) && chosen.length >= max" @else disabled @endif>
                <span>
                    <span class="font-medium {{ $usable ? 'text-gray-900' : '' }}">{{ $u->name }}</span>
                    <span class="block text-xs">
                        @if(! $o['free'])
                            Taken: {{ $o['held_by']->booking_ref }}
                        @elseif(! $u->is_active)
                            Out of use
                        @else
                            Free
                        @endif
                    </span>
                </span>
            </label>
            @endforeach
        </div>
        <div class="flex items-center gap-3 mt-3">
            <button type="submit" class="btn-primary text-sm py-2 px-4">Save rooms</button>
            <span class="text-xs text-gray-500"><span x-text="chosen.length"></span> of {{ $needed }} chosen</span>
        </div>
        @error('rooms')<p class="text-sm text-red-700 mt-2">{{ $message }}</p>@enderror
    </form>
    @elseif(! $active)
    <p class="text-sm text-gray-500">Rooms are only given to pending or confirmed bookings.</p>
    @endif
</div>
@endif
