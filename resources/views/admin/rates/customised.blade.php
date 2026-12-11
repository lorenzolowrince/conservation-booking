@extends('layouts.admin')

@section('title', 'Customised Tour Rates')
@section('page_title', 'Visitor Rates · Customised Tour Rates')

@section('content')
@php $th = 'px-2 py-2.5 font-semibold text-gray-600 text-xs uppercase tracking-wide'; @endphp
@include('admin.rates.partials.toolbar', ['keep' => ['area' => $area?->id]])
@include('admin.rates.partials.errors')

<div class="flex flex-wrap items-center gap-4 mb-4">
    @include('admin.rates.partials.area-picker')
    <a href="{{ route('admin.rates.quotations.create', ['card' => $card->id, 'area' => $area?->id]) }}" class="btn-secondary text-sm py-2 px-4 sm:ml-auto">New quotation</a>
</div>

<form method="POST" action="{{ route('admin.rates.customised.update') }}" data-track-changes class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6">
    @csrf @method('PUT')
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <div class="px-4 py-3 border-b border-gray-100">
        <h2 class="font-semibold text-gray-900">Rates per visitor category (RM)</h2>
        <p class="text-xs text-gray-500">Leave a cell blank if the item is not offered to that category. Untick “Active” to hide an item from new quotations.</p>
    </div>
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th scope="col" class="{{ $th }} text-left pl-4">Item</th>
                    <th scope="col" class="{{ $th }} text-left">Unit</th>
                    @foreach($categories as $cat)
                    <th scope="col" class="{{ $th }} text-right" title="{{ $cat->name }}">{{ str_replace('_', ' ', $cat->code) }}
                        <span class="block font-normal normal-case tracking-normal text-[11px] text-gray-500">{{ $cat->market === 'INTL' ? 'Foreign' : 'Local' }}</span></th>
                    @endforeach
                    <th scope="col" class="{{ $th }} text-center">Active</th>
                </tr>
            </thead>
            @forelse($sections as $section => $items)
            <tbody class="divide-y divide-gray-100 border-t border-gray-200">
                <tr class="bg-forest-50/50"><th colspan="{{ 3 + $categories->count() }}" scope="colgroup" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-forest-800">{{ $section }}</th></tr>
                @foreach($items as $item)
                <tr class="{{ $item->is_active ? '' : 'bg-gray-50' }}">
                    <td class="px-2 py-1.5 pl-4"><input name="items[{{ $item->id }}][name]" required maxlength="120" @disabled(!$editable)
                        value="{{ old("items.{$item->id}.name", $item->name) }}" class="rate-select w-64" aria-label="Item name"></td>
                    <td class="px-2 py-1.5"><input name="items[{{ $item->id }}][unit]" required maxlength="30" @disabled(!$editable)
                        value="{{ old("items.{$item->id}.unit", $item->unit) }}" class="rate-select w-32" aria-label="{{ $item->name }} unit"></td>
                    @foreach($categories as $cat)
                    @php $rate = $item->rates->firstWhere('visitor_category_id', $cat->id)?->rate; @endphp
                    <td class="px-1.5 py-1.5 text-right">
                        <input name="rates[{{ $item->id }}][{{ $cat->id }}]" type="number" step="0.01" min="0" @disabled(!$editable)
                               value="{{ old("rates.{$item->id}.{$cat->id}", $rate) }}" placeholder="—" class="rate-input w-20"
                               aria-label="{{ $item->name }} {{ $cat->name }}" @error("rates.{$item->id}.{$cat->id}") aria-invalid="true" @enderror>
                    </td>
                    @endforeach
                    <td class="px-2 py-1.5 text-center"><input type="checkbox" name="items[{{ $item->id }}][is_active]" value="1" @checked(old("items.{$item->id}.is_active", $item->is_active))
                        @disabled(!$editable) class="w-4 h-4 rounded text-forest-600" aria-label="{{ $item->name }} active"></td>
                </tr>
                @endforeach
            </tbody>
            @empty
            <tbody><tr><td colspan="{{ 3 + $categories->count() }}" class="px-4 py-8 text-center text-gray-400">No customised-tour items for {{ $area?->name }} on this card.</td></tr></tbody>
            @endforelse
        </table>
    </div>
    @if($sections->isNotEmpty())@include('admin.rates.partials.save-bar')@endif
</form>

<details class="bg-white rounded-xl border border-gray-200 p-5 mb-6 text-sm">
    <summary class="font-semibold text-gray-900 cursor-pointer">Visitor categories</summary>
    <ul class="mt-3 grid sm:grid-cols-2 gap-1 text-gray-700">
        @foreach($categories as $cat)<li><strong>{{ str_replace('_', ' ', $cat->code) }}</strong>: {{ $cat->name }}</li>@endforeach
    </ul>
</details>

@if($editable)
<form method="POST" action="{{ route('admin.rates.customised.store') }}" class="bg-white rounded-xl border border-gray-200 p-5">
    @csrf
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <h2 class="font-semibold text-gray-900 mb-4">Add an item for {{ $area?->short_name }}</h2>
    <div class="grid sm:grid-cols-4 gap-3 items-end">
        <div><label class="form-label" for="ci-section">Section</label>
            <input id="ci-section" name="section" list="ci-sections" required maxlength="60" class="form-input" value="{{ old('section') }}">
            <datalist id="ci-sections">@foreach($sectionNames as $s)<option value="{{ $s }}">@endforeach</datalist></div>
        <div class="sm:col-span-2"><label class="form-label" for="ci-name">Name</label><input id="ci-name" name="name" required maxlength="120" class="form-input" value="{{ old('name') }}"></div>
        <div><label class="form-label" for="ci-unit">Unit</label><input id="ci-unit" name="unit" required maxlength="30" class="form-input" placeholder="person-day" value="{{ old('unit') }}"></div>
    </div>
    <div class="flex items-center justify-end gap-3 mt-4">
        @include('admin.rates.partials.confirm-active')
        <button class="btn-secondary text-sm py-2 px-4">Add item</button>
    </div>
</form>
@endif
@include('admin.rates.partials.track-changes')
@endsection
