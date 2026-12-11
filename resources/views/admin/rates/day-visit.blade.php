@extends('layouts.admin')

@section('title', 'Day Visit Rates')
@section('page_title', 'Visitor Rates · Day Visit Rates')

@section('content')
@include('admin.rates.partials.toolbar', ['keep' => ['area' => $area?->id]])
@include('admin.rates.partials.errors')

<div class="flex flex-wrap items-center gap-4 mb-4">
    @include('admin.rates.partials.area-picker')
    @if($editable && $copyFrom->isNotEmpty())
    <form method="POST" action="{{ route('admin.rates.day-visit.copy') }}" class="flex flex-wrap items-center gap-2 sm:ml-auto"
          onsubmit="return confirm('Replace all day-visit rates of {{ $area?->short_name }} with a copy?')">
        @csrf
        <input type="hidden" name="area" value="{{ $area?->id }}">
        <label for="from_area" class="text-sm text-gray-700">Copy rates from</label>
        <select id="from_area" name="from_area" class="rate-select">
            @foreach($copyFrom as $a)<option value="{{ $a->id }}">{{ $a->short_name }}</option>@endforeach
        </select>
        @include('admin.rates.partials.confirm-active')
        <button class="btn-secondary text-sm py-1.5 px-3">Copy</button>
    </form>
    @endif
</div>

<form method="POST" action="{{ route('admin.rates.day-visit.update') }}" data-track-changes class="bg-white rounded-xl border border-gray-200 overflow-hidden max-w-3xl mb-6">
    @csrf @method('PUT')
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th scope="col" class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Age group / item</th>
                    <th scope="col" class="text-right px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Malaysian RM</th>
                    <th scope="col" class="text-right px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Non-Malaysian RM</th>
                    <th class="px-4 py-3"><span class="sr-only">Remove</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($rates as $rate)
                @php $label = $rate->item_name === 'Day Visit Entry' ? ($rate->visitorCategory?->name ?? 'Everyone') : $rate->item_name.($rate->visitorCategory ? ' · '.$rate->visitorCategory->name : ''); @endphp
                <tr>
                    <th scope="row" class="text-left px-4 py-2 font-medium text-gray-900">
                        {{ $label }}
                        @if($rate->isFree())<span class="badge bg-green-100 text-green-800 ml-1">FOC</span>@endif
                        @if($rate->visitorCategory?->age_min !== null)<span class="block text-xs font-normal text-gray-500">Age {{ $rate->visitorCategory->age_min }}{{ $rate->visitorCategory->age_max !== null ? '–'.$rate->visitorCategory->age_max : '+' }}</span>@endif
                    </th>
                    <td class="px-4 py-2 text-right">
                        <input name="rates[{{ $rate->id }}][malaysian_rate]" type="number" step="0.01" min="0" required @disabled(!$editable)
                               value="{{ old("rates.{$rate->id}.malaysian_rate", $rate->malaysian_rate) }}" class="rate-input" aria-label="{{ $label }} Malaysian rate"
                               @error("rates.{$rate->id}.malaysian_rate") aria-invalid="true" @enderror>
                    </td>
                    <td class="px-4 py-2 text-right">
                        <input name="rates[{{ $rate->id }}][non_malaysian_rate]" type="number" step="0.01" min="0" required @disabled(!$editable)
                               value="{{ old("rates.{$rate->id}.non_malaysian_rate", $rate->non_malaysian_rate) }}" class="rate-input" aria-label="{{ $label }} non-Malaysian rate"
                               @error("rates.{$rate->id}.non_malaysian_rate") aria-invalid="true" @enderror>
                    </td>
                    <td class="px-4 py-2 text-right">
                        @if($editable)
                        <button type="submit" form="delete-dv-{{ $rate->id }}" class="text-red-600 text-xs hover:underline">Remove</button>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="px-4 py-8 text-center text-gray-400">No day-visit rates for {{ $area?->name }} on this card.@if($editable) Copy them from another area or add them below.@endif</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($rates->isNotEmpty())
    @include('admin.rates.partials.save-bar')
    @else
    <input type="hidden" name="card" value="{{ $card->id }}">
    @endif
</form>

@if($editable)
@foreach($rates as $rate)
<form id="delete-dv-{{ $rate->id }}" method="POST" action="{{ route('admin.rates.day-visit.destroy', $rate) }}" class="hidden"
      onsubmit="return confirm('Remove this rate?')">
    @csrf @method('DELETE')
    <input type="hidden" name="card" value="{{ $card->id }}">
    @if($card->status === 'ACTIVE')<input type="hidden" name="confirm_active" value="1">@endif
</form>
@endforeach

<form method="POST" action="{{ route('admin.rates.day-visit.store') }}" class="bg-white rounded-xl border border-gray-200 p-5 max-w-3xl">
    @csrf
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <h2 class="font-semibold text-gray-900 mb-1">Add a rate for {{ $area?->short_name }}</h2>
    <p class="text-xs text-gray-500 mb-4">An age group's entry fee, or an extra item such as “Visit Nursery”. Leave the age group empty for an item that costs the same for everyone. 0.00 = free of charge.</p>
    <div class="grid sm:grid-cols-4 gap-3 items-end">
        <div class="sm:col-span-2"><label class="form-label" for="dv-item">Item</label>
            <input id="dv-item" name="item_name" required maxlength="120" class="form-input" value="{{ old('item_name', 'Day Visit Entry') }}"></div>
        <div class="sm:col-span-2"><label class="form-label" for="dv-cat">Age group</label>
            <select id="dv-cat" name="visitor_category_id" class="form-input">
                <option value="">Everyone</option>
                @foreach($categories as $cat)<option value="{{ $cat->id }}" @selected(old('visitor_category_id', $missing->first()?->id) == $cat->id)>{{ $cat->name }}</option>@endforeach
            </select></div>
        <div><label class="form-label" for="dv-my">Malaysian RM</label>
            <input id="dv-my" name="malaysian_rate" type="number" step="0.01" min="0" required class="form-input" value="{{ old('malaysian_rate') }}"></div>
        <div><label class="form-label" for="dv-intl">Non-Malaysian RM</label>
            <input id="dv-intl" name="non_malaysian_rate" type="number" step="0.01" min="0" required class="form-input" value="{{ old('non_malaysian_rate') }}"></div>
        <div class="sm:col-span-2 flex items-center justify-end gap-3">
            @include('admin.rates.partials.confirm-active')
            <button class="btn-secondary text-sm py-2.5 px-4">Add</button>
        </div>
    </div>
</form>
@endif
@include('admin.rates.partials.track-changes')
@endsection
