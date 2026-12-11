@extends('layouts.admin')

@section('title', 'Add-ons')
@section('page_title', 'Visitor Rates · Add-ons')

@section('content')
@php $th = 'px-3 py-2.5 font-semibold text-gray-600 text-xs uppercase tracking-wide'; @endphp
@include('admin.rates.partials.toolbar', ['keep' => ['area' => $area?->id]])
@include('admin.rates.partials.errors')

<div class="mb-4">@include('admin.rates.partials.area-picker')</div>

<form method="POST" action="{{ route('admin.rates.add-ons.update') }}" data-track-changes class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6">
    @csrf @method('PUT')
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <div class="px-4 py-3 border-b border-gray-100">
        <h2 class="font-semibold text-gray-900">Add-ons sold with packages</h2>
        <p class="text-xs text-gray-500">Untick “Active” to stop selling an add-on. Min/max pax and min days are enforced on bookings; leave blank for no limit.</p>
    </div>
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th scope="col" class="{{ $th }} text-left">Name</th>
                    <th scope="col" class="{{ $th }} text-left">Unit</th>
                    <th scope="col" class="{{ $th }} text-right">Malaysian RM</th>
                    <th scope="col" class="{{ $th }} text-right">International RM</th>
                    <th scope="col" class="{{ $th }} text-right">Min pax</th>
                    <th scope="col" class="{{ $th }} text-right">Max pax</th>
                    <th scope="col" class="{{ $th }} text-right">Min days</th>
                    <th scope="col" class="{{ $th }} text-center">Active</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($addOns as $a)
                @php $f = fn ($col) => old("addons.{$a->id}.{$col}", $a->{$col}); @endphp
                <tr class="{{ $a->is_active ? '' : 'bg-gray-50 text-gray-500' }}">
                    <td class="px-3 py-1.5"><input name="addons[{{ $a->id }}][name]" required maxlength="120" @disabled(!$editable) value="{{ $f('name') }}" class="rate-select w-56" aria-label="Add-on name"></td>
                    <td class="px-3 py-1.5">
                        <select name="addons[{{ $a->id }}][unit]" class="rate-select" @disabled(!$editable) aria-label="{{ $a->name }} unit">
                            @foreach($units as $value => $label)<option value="{{ $value }}" @selected($f('unit') === $value)>{{ $label }}</option>@endforeach
                        </select>
                    </td>
                    @foreach(['malaysian_rate' => 'Malaysian rate', 'non_malaysian_rate' => 'International rate'] as $col => $label)
                    <td class="px-2 py-1.5 text-right"><input name="addons[{{ $a->id }}][{{ $col }}]" type="number" step="0.01" min="0" required @disabled(!$editable)
                        value="{{ $f($col) }}" class="rate-input" aria-label="{{ $a->name }} {{ $label }}" @error("addons.{$a->id}.{$col}") aria-invalid="true" @enderror></td>
                    @endforeach
                    @foreach(['min_pax' => 'min pax', 'max_pax' => 'max pax', 'min_days' => 'min days'] as $col => $label)
                    <td class="px-2 py-1.5 text-right"><input name="addons[{{ $a->id }}][{{ $col }}]" type="number" min="1" max="255" @disabled(!$editable)
                        value="{{ $f($col) }}" class="rate-input w-16" aria-label="{{ $a->name }} {{ $label }}" placeholder="—"></td>
                    @endforeach
                    <td class="px-3 py-1.5 text-center">
                        <input type="checkbox" name="addons[{{ $a->id }}][is_active]" value="1" @checked($f('is_active')) @disabled(!$editable) class="w-4 h-4 rounded text-forest-600" aria-label="{{ $a->name }} active">
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">No add-ons for {{ $area?->name }} on this card.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-4 py-4 border-t border-gray-100">
        <label class="form-label" for="transfer_schedule_note">Transfer schedule note (shown to guests)</label>
        <textarea id="transfer_schedule_note" name="transfer_schedule_note" rows="3" maxlength="2000" @disabled(!$editable) class="form-input max-w-2xl">{{ old('transfer_schedule_note', $card->transfer_schedule_note) }}</textarea>
        <p class="form-hint">One note for the whole rate card.</p>
    </div>
    @include('admin.rates.partials.save-bar')
</form>

@if($editable)
<form method="POST" action="{{ route('admin.rates.add-ons.store') }}" class="bg-white rounded-xl border border-gray-200 p-5">
    @csrf
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <h2 class="font-semibold text-gray-900 mb-4">Add an add-on for {{ $area?->short_name }}</h2>
    <div class="grid sm:grid-cols-4 lg:grid-cols-8 gap-3 items-end">
        <div class="sm:col-span-2"><label class="form-label" for="ao-name">Name</label><input id="ao-name" name="name" required maxlength="120" class="form-input" value="{{ old('name') }}"></div>
        <div><label class="form-label" for="ao-unit">Unit</label>
            <select id="ao-unit" name="unit" class="form-input">@foreach($units as $value => $label)<option value="{{ $value }}" @selected(old('unit') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div><label class="form-label" for="ao-my">Malaysian RM</label><input id="ao-my" name="malaysian_rate" type="number" step="0.01" min="0" required class="form-input" value="{{ old('malaysian_rate') }}"></div>
        <div><label class="form-label" for="ao-intl">International RM</label><input id="ao-intl" name="non_malaysian_rate" type="number" step="0.01" min="0" required class="form-input" value="{{ old('non_malaysian_rate') }}"></div>
        <div><label class="form-label" for="ao-min">Min pax</label><input id="ao-min" name="min_pax" type="number" min="1" max="255" class="form-input" value="{{ old('min_pax') }}"></div>
        <div><label class="form-label" for="ao-max">Max pax</label><input id="ao-max" name="max_pax" type="number" min="1" max="255" class="form-input" value="{{ old('max_pax') }}"></div>
        <div><label class="form-label" for="ao-days">Min days</label><input id="ao-days" name="min_days" type="number" min="1" max="255" class="form-input" value="{{ old('min_days') }}"></div>
    </div>
    <div class="flex items-center justify-end gap-3 mt-4">
        @include('admin.rates.partials.confirm-active')
        <button class="btn-secondary text-sm py-2 px-4">Add</button>
    </div>
</form>
@endif
@include('admin.rates.partials.track-changes')
@endsection
