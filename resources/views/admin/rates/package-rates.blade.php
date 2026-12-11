@extends('layouts.admin')

@section('title', 'Package Item Rates')
@section('page_title', 'Visitor Rates · Package Item Rates')

@section('content')
@php
    $th = 'px-3 py-2.5 font-semibold text-gray-600 text-xs uppercase tracking-wide';
    $ruleLabels = ['MATTRESS' => 'Extra mattress', 'KID_SHARED' => 'Child rate ÷ 2', 'KID_OWN' => 'Child rate, own bed'];
    $marketLabel = $markets[$market];
@endphp
@include('admin.rates.partials.toolbar', ['keep' => ['area' => $area?->id, 'market' => $market]])
@include('admin.rates.partials.errors')

<div class="flex flex-wrap items-center gap-4 mb-4">
    @include('admin.rates.partials.area-picker', ['keep' => ['market' => $market]])
    <nav class="flex gap-1 p-1 bg-gray-100 rounded-xl" aria-label="Market">
        @foreach($markets as $code => $label)
        <a href="{{ route('admin.rates.package-rates.index', ['card' => $card->id, 'area' => $area?->id, 'market' => $code]) }}"
           @if($code === $market) aria-current="page" @endif
           class="px-4 py-1.5 rounded-lg text-sm font-medium {{ $code === $market ? 'bg-white shadow-sm text-gray-900' : 'text-gray-600 hover:text-gray-900' }}">{{ $label }}</a>
        @endforeach
    </nav>
    @if($editable)
    <form method="POST" action="{{ route('admin.rates.package-rates.increase') }}" class="flex flex-wrap items-center gap-2 sm:ml-auto"
          onsubmit="return confirm('Change every {{ $marketLabel }} rate of {{ $area?->short_name }} by ' + this.increase_pct.value + '%?')">
        @csrf
        <input type="hidden" name="area" value="{{ $area?->id }}">
        <input type="hidden" name="market" value="{{ $market }}">
        <label for="increase_pct" class="text-sm text-gray-700">Increase all {{ $marketLabel }} rates by</label>
        <input id="increase_pct" name="increase_pct" type="number" step="0.01" min="-50" max="100" required class="rate-input w-20" placeholder="%">
        <span class="text-sm text-gray-500">%</span>
        @include('admin.rates.partials.confirm-active')
        <button class="btn-secondary text-sm py-1.5 px-3">Apply</button>
    </form>
    @endif
</div>

@if($rooms->isEmpty())
<div class="bg-white rounded-xl border border-gray-200 p-8 text-center text-gray-500">{{ $area?->name }} has no package room types.</div>
@else
{{-- Accommodation grid --}}
<form method="POST" action="{{ route('admin.rates.package-rates.update') }}" data-track-changes class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6">
    @csrf @method('PUT')
    <input type="hidden" name="area" value="{{ $area->id }}">
    <input type="hidden" name="market" value="{{ $market }}">
    <div class="px-4 py-3 border-b border-gray-100">
        <h2 class="font-semibold text-gray-900">Accommodation: room rate per night ({{ $marketLabel }})</h2>
        <p class="text-xs text-gray-500">Single = rate × nights; twin-sharing = rate × nights ÷ 2. Clear both cells to stop selling a room for that stay. The child room charge decides how a child (7–12) pays for the room.</p>
    </div>
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th scope="col" rowspan="2" class="{{ $th }} text-left">Room type</th>
                    @foreach($durations as $d)
                    <th scope="colgroup" colspan="2" class="{{ $th }} text-center border-l border-gray-200">{{ $d->code }}</th>
                    @endforeach
                    <th scope="col" rowspan="2" class="{{ $th }} text-left border-l border-gray-200">Child room charge</th>
                </tr>
                <tr>
                    @foreach($durations as $d)
                    <th scope="col" class="{{ $th }} text-right border-l border-gray-200">Adult</th>
                    <th scope="col" class="{{ $th }} text-right">Child</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($rooms as $room)
                <tr>
                    <th scope="row" class="px-3 py-2 text-left font-medium text-gray-900 whitespace-nowrap">
                        {{ $room->name }}
                        @unless($room->allow_twin)<span class="block text-xs font-normal text-gray-500">No twin-sharing</span>@endunless
                        @unless($room->is_active)<span class="badge bg-gray-100 text-gray-500">Inactive</span>@endunless
                    </th>
                    @foreach($durations as $d)
                    @php $r = $roomRates[$room->id][$d->id] ?? null; @endphp
                    @foreach(['adult' => 'adult_rate', 'child' => 'child_rate'] as $field => $col)
                    <td class="px-2 py-2 text-right {{ $field === 'adult' ? 'border-l border-gray-100' : '' }}">
                        <input name="room[{{ $room->id }}][{{ $d->id }}][{{ $field }}]" type="number" step="0.01" min="0" @disabled(!$editable)
                               value="{{ old("room.{$room->id}.{$d->id}.{$field}", $r?->{$col}) }}" class="rate-input w-20"
                               aria-label="{{ $room->name }} {{ $d->code }} {{ $field }} per night" @if(!$r) placeholder="—" @endif>
                    </td>
                    @endforeach
                    @endforeach
                    <td class="px-3 py-2 border-l border-gray-100">
                        <select name="child_rule[{{ $room->id }}]" class="rate-select" @disabled(!$editable) aria-label="{{ $room->name }} child room charge">
                            @foreach($ruleLabels as $basis => $label)
                            <option value="{{ $basis }}" @selected(($childRules[$room->id] ?? 'MATTRESS') === $basis)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="px-4 pt-3 text-xs text-gray-500">The Additional Mattress rate is under Accommodation in the items table below.</p>
    @include('admin.rates.partials.save-bar')
</form>
@endif

{{-- Items --}}
<form method="POST" action="{{ route('admin.rates.package-rates.update') }}" data-track-changes class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6">
    @csrf @method('PUT')
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <input type="hidden" name="market" value="{{ $market }}">
    <div class="px-4 py-3 border-b border-gray-100">
        <h2 class="font-semibold text-gray-900">Items ({{ $marketLabel }})</h2>
        <p class="text-xs text-gray-500">Indented rows override the general rate for one room type and/or stay length. The most specific matching row is used.</p>
    </div>
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th scope="col" class="{{ $th }} text-left">Item</th>
                    <th scope="col" class="{{ $th }} text-left">Unit</th>
                    <th scope="col" class="{{ $th }} text-right">Adult RM</th>
                    <th scope="col" class="{{ $th }} text-right">Child RM</th>
                    <th class="{{ $th }}"><span class="sr-only">Remove</span></th>
                </tr>
            </thead>
            @foreach($groups as $groupName => $entries)
            <tbody class="divide-y divide-gray-100 border-t border-gray-200">
                <tr class="bg-forest-50/50"><th colspan="5" scope="colgroup" class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-forest-800">{{ $groupName }}</th></tr>
                @foreach($entries as $entry)
                    @forelse($entry['rows'] as $row)
                    @php
                        $override = $row->rate_room_type_id || $row->stay_duration_id;
                        $label = $override
                            ? collect([$row->roomType?->name, $row->stayDuration?->code])->filter()->implode(' · ')
                            : $entry['item']->name;
                    @endphp
                    @if($loop->first && $override)
                    <tr>
                        <th scope="row" class="px-3 py-1.5 text-left font-medium text-gray-900">{{ $entry['item']->name }}</th>
                        <td class="px-3 py-1.5 text-gray-500 text-xs">{{ $entry['item']->unit }}</td>
                        <td colspan="3" class="px-3 py-1.5 text-xs text-gray-500">No general rate: set per room type / stay below</td>
                    </tr>
                    @endif
                    <tr>
                        <th scope="row" class="px-3 py-1.5 text-left font-normal {{ $override ? 'pl-10 text-gray-600' : 'font-medium text-gray-900' }}">
                            @if($override)<span aria-hidden="true" class="text-gray-300">↳</span> <span class="sr-only">{{ $entry['item']->name }} override:</span>@endif{{ $label }}
                        </th>
                        <td class="px-3 py-1.5 text-gray-500 text-xs">{{ $override ? '' : $entry['item']->unit }}</td>
                        @foreach(['adult_rate' => 'adult', 'child_rate' => 'child'] as $col => $who)
                        <td class="px-2 py-1.5 text-right">
                            <input name="rates[{{ $row->id }}][{{ $col }}]" type="number" step="0.01" min="0" required @disabled(!$editable)
                                   value="{{ old("rates.{$row->id}.{$col}", $row->{$col}) }}" class="rate-input"
                                   aria-label="{{ $entry['item']->name }} {{ $override ? $label : '' }} {{ $who }} rate"
                                   @error("rates.{$row->id}.{$col}") aria-invalid="true" @enderror>
                        </td>
                        @endforeach
                        <td class="px-3 py-1.5 text-right">
                            @if($editable)<button type="submit" form="delete-pir-{{ $row->id }}" class="text-red-600 text-xs hover:underline">Remove</button>@endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <th scope="row" class="px-3 py-1.5 text-left font-medium text-gray-400">{{ $entry['item']->name }}</th>
                        <td class="px-3 py-1.5 text-gray-400 text-xs">{{ $entry['item']->unit }}</td>
                        <td colspan="3" class="px-3 py-1.5 text-xs text-gray-400">No {{ $marketLabel }} rate (counts as 0)</td>
                    </tr>
                    @endforelse
                @endforeach
            </tbody>
            @endforeach
        </table>
    </div>
    @include('admin.rates.partials.save-bar')
</form>

@if($editable)
@foreach(collect($groups)->flatten(1)->pluck('rows')->flatten() as $row)
<form id="delete-pir-{{ $row->id }}" method="POST" action="{{ route('admin.rates.package-rates.destroy', $row) }}" class="hidden" onsubmit="return confirm('Remove this rate?')">
    @csrf @method('DELETE')
    <input type="hidden" name="card" value="{{ $card->id }}">
    @if($card->status === 'ACTIVE')<input type="hidden" name="confirm_active" value="1">@endif
</form>
@endforeach

<form method="POST" action="{{ route('admin.rates.package-rates.store') }}" class="bg-white rounded-xl border border-gray-200 p-5">
    @csrf
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <input type="hidden" name="market" value="{{ $market }}">
    <h2 class="font-semibold text-gray-900 mb-1">Add override ({{ $marketLabel }})</h2>
    <p class="text-xs text-gray-500 mb-4">Choose a room type, a stay length, or both. Leave both as “All” to add a general rate for an item that has none.</p>
    <div class="grid sm:grid-cols-6 gap-3 items-end">
        <div class="sm:col-span-2"><label class="form-label" for="ov-item">Item</label>
            <select id="ov-item" name="rate_item_id" class="form-input" required>
                @foreach($items as $item)<option value="{{ $item->id }}" @selected(old('rate_item_id') == $item->id)>{{ $item->item_group }} · {{ $item->name }}</option>@endforeach
            </select></div>
        <div><label class="form-label" for="ov-room">Room type</label>
            <select id="ov-room" name="rate_room_type_id" class="form-input">
                <option value="">All</option>
                @foreach($rooms as $room)<option value="{{ $room->id }}" @selected(old('rate_room_type_id') == $room->id)>{{ $room->name }}</option>@endforeach
            </select></div>
        <div><label class="form-label" for="ov-stay">Stay</label>
            <select id="ov-stay" name="stay_duration_id" class="form-input">
                <option value="">All</option>
                @foreach($durations as $d)<option value="{{ $d->id }}" @selected(old('stay_duration_id') == $d->id)>{{ $d->code }}</option>@endforeach
            </select></div>
        <div><label class="form-label" for="ov-adult">Adult RM</label>
            <input id="ov-adult" name="adult_rate" type="number" step="0.01" min="0" required class="form-input" value="{{ old('adult_rate') }}"></div>
        <div><label class="form-label" for="ov-child">Child RM</label>
            <input id="ov-child" name="child_rate" type="number" step="0.01" min="0" required class="form-input" value="{{ old('child_rate') }}"></div>
    </div>
    <div class="flex items-center justify-end gap-3 mt-4">
        @include('admin.rates.partials.confirm-active')
        <button class="btn-secondary text-sm py-2 px-4">Add override</button>
    </div>
</form>
@endif
@include('admin.rates.partials.track-changes')
@endsection
