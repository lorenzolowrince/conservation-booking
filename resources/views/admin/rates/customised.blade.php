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
                    <th scope="col" class="{{ $th }} text-left pl-4 sticky left-0 z-10 bg-gray-50 shadow-[1px_0_0_#e5e7eb]">Item</th>
                    <th scope="col" class="{{ $th }} text-left">Unit</th>
                    @foreach($categories as $cat)
                    <th scope="col" class="{{ $th }} text-right" title="{{ $cat->name }}">{{ str_replace('_', ' ', $cat->code) }}
                        <span class="block font-normal normal-case tracking-normal text-[11px] text-gray-500">{{ $cat->market === 'INTL' ? 'Foreign' : 'Local' }}</span></th>
                    @endforeach
                    <th scope="col" class="{{ $th }} text-center">Active</th>
                </tr>
            </thead>
            @forelse($sections as $section => $sectionItems)
            <tbody class="divide-y divide-gray-100 border-t border-gray-200">
                <tr class="bg-forest-50/50"><th colspan="{{ 3 + $categories->count() }}" scope="colgroup" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-forest-800">{{ $section }}</th></tr>
                @foreach($sectionItems as $item)
                <tr class="{{ $item->is_active ? '' : 'bg-gray-50' }}">
                    <td class="px-2 py-1.5 pl-4 sticky left-0 z-10 shadow-[1px_0_0_#e5e7eb] {{ $item->is_active ? 'bg-white' : 'bg-gray-50' }}"><input name="items[{{ $item->id }}][name]" required maxlength="120" @disabled(!$editable)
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

@if($items->isEmpty() && $editable && $copyFrom->isNotEmpty())
<form method="POST" action="{{ route('admin.rates.customised.copy') }}" class="bg-white rounded-xl border border-gray-200 p-5 mb-6">
    @csrf
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <h2 class="font-semibold text-gray-900">Set up {{ $area?->short_name }} from another area</h2>
    <p class="text-sm text-gray-500 mb-4">Copies every item with its rates and settings. Guests can book a customised tour here, with an estimate, once the area has items. Check the copied rates first.</p>
    <div class="flex flex-wrap items-end gap-3">
        <div><label class="form-label" for="copy-from">Copy from</label>
            <select id="copy-from" name="from_area" class="form-input">@foreach($copyFrom as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
        @include('admin.rates.partials.confirm-active')
        <button class="btn-secondary text-sm py-2 px-4">Copy items</button>
    </div>
</form>
@endif

@if($items->isNotEmpty())
<form method="POST" action="{{ route('admin.rates.customised.settings') }}" data-track-changes class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6">
    @csrf @method('PUT')
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <div class="px-4 py-3 border-b border-gray-100">
        <h2 class="font-semibold text-gray-900">Item settings: how each item is offered on the booking form</h2>
        <p class="text-xs text-gray-500">Category decides where it appears. "Charged" decides the quantity: e.g. per guest per night uses the group size and nights. Compulsory fees and direct costs are never discounted. "Hostel / camp" items allow own food and use their own user charge.</p>
    </div>
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th scope="col" class="{{ $th }} text-left pl-4 sticky left-0 z-10 bg-gray-50 shadow-[1px_0_0_#e5e7eb]">Item</th>
                    <th scope="col" class="{{ $th }} text-left">Category</th>
                    <th scope="col" class="{{ $th }} text-left">Charged</th>
                    <th scope="col" class="{{ $th }} text-left">Cost type</th>
                    <th scope="col" class="{{ $th }} text-left">Meal</th>
                    <th scope="col" class="{{ $th }} text-center">Hostel / camp</th>
                    <th scope="col" class="{{ $th }} text-left">Only for</th>
                    <th scope="col" class="{{ $th }} text-center">On booking form</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($items as $item)
                @php $old = fn ($f, $v) => old("settings.{$item->id}.{$f}", $v); @endphp
                <tr class="{{ $item->is_active ? '' : 'bg-gray-50 text-gray-500' }}">
                    <td class="px-2 py-1.5 pl-4 whitespace-nowrap sticky left-0 z-10 shadow-[1px_0_0_#e5e7eb] {{ $item->is_active ? 'bg-white' : 'bg-gray-50' }}">{{ $item->name }} <span class="text-xs text-gray-400">{{ $item->unit }}</span></td>
                    <td class="px-2 py-1.5"><select name="settings[{{ $item->id }}][category]" class="rate-select" @disabled(!$editable) aria-label="{{ $item->name }} category">
                        @foreach(\App\Support\CustomisedTour::CATEGORIES as $k => $label)<option value="{{ $k }}" @selected($old('category', $item->category) === $k)>{{ $label }}</option>@endforeach</select></td>
                    <td class="px-2 py-1.5"><select name="settings[{{ $item->id }}][charge_basis]" class="rate-select" @disabled(!$editable) aria-label="{{ $item->name }} charged">
                        @foreach(\App\Support\CustomisedTour::BASES as $k => $label)<option value="{{ $k }}" @selected($old('charge_basis', $item->charge_basis) === $k)>{{ $label }}</option>@endforeach</select></td>
                    <td class="px-2 py-1.5"><select name="settings[{{ $item->id }}][cost_type]" class="rate-select" @disabled(!$editable) aria-label="{{ $item->name }} cost type">
                        @foreach(['STANDARD' => 'Standard', 'COMPULSORY' => 'Compulsory', 'DIRECT_COST' => 'Direct cost'] as $k => $label)<option value="{{ $k }}" @selected($old('cost_type', $item->cost_type) === $k)>{{ $label }}</option>@endforeach</select></td>
                    <td class="px-2 py-1.5"><select name="settings[{{ $item->id }}][meal_code]" class="rate-select" @disabled(!$editable) aria-label="{{ $item->name }} meal">
                        <option value="">—</option>@foreach(\App\Support\CustomisedTour::MEALS as $k => $label)<option value="{{ $k }}" @selected($old('meal_code', $item->meal_code) === $k)>{{ $label }}</option>@endforeach</select></td>
                    <td class="px-2 py-1.5 text-center"><input type="checkbox" name="settings[{{ $item->id }}][basic_lodging]" value="1" @checked($old('basic_lodging', $item->basic_lodging)) @disabled(!$editable) class="w-4 h-4 rounded text-forest-600" aria-label="{{ $item->name }} hostel or tented camp"></td>
                    <td class="px-2 py-1.5"><select name="settings[{{ $item->id }}][customised_visitor_type_id]" class="rate-select" @disabled(!$editable) aria-label="{{ $item->name }} only for visitor type">
                        <option value="">Everyone</option>@foreach($visitorTypes as $vt)<option value="{{ $vt->id }}" @selected((string) $old('customised_visitor_type_id', $item->customised_visitor_type_id) === (string) $vt->id)>{{ Str::limit($vt->name, 28) }}</option>@endforeach</select></td>
                    <td class="px-2 py-1.5 text-center"><input type="checkbox" name="settings[{{ $item->id }}][is_public]" value="1" @checked($old('is_public', $item->is_public)) @disabled(!$editable) class="w-4 h-4 rounded text-forest-600" aria-label="{{ $item->name }} shown on the booking form"></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @include('admin.rates.partials.save-bar')
</form>
@endif

<form method="POST" action="{{ route('admin.rates.customised.visitor-types.update') }}" class="bg-white rounded-xl border border-gray-200 p-5 mb-6 text-sm">
    @csrf @method('PUT')
    <h2 class="font-semibold text-gray-900">Visitor types</h2>
    <p class="text-xs text-gray-500 mb-3">Shared by every area and rate card. Guests choose one when they build a customised tour; an item can be limited to one visitor type.</p>
    <ul class="space-y-2">
        @foreach($visitorTypes as $vt)
        <li class="flex items-center gap-3">
            <input name="types[{{ $vt->id }}][name]" value="{{ old("types.{$vt->id}.name", $vt->name) }}" required maxlength="120" class="form-input py-2 text-sm flex-1" aria-label="Visitor type name">
            <label class="flex items-center gap-1.5 text-xs text-gray-600 shrink-0"><input type="checkbox" name="types[{{ $vt->id }}][is_active]" value="1" @checked($vt->is_active) class="w-4 h-4 rounded text-forest-600"> Active</label>
        </li>
        @endforeach
    </ul>
    <div class="flex justify-end mt-3"><button class="btn-secondary text-sm py-2 px-4">Save visitor types</button></div>
</form>
<form method="POST" action="{{ route('admin.rates.customised.visitor-types.store') }}" class="bg-white rounded-xl border border-gray-200 p-5 mb-6 text-sm flex flex-wrap items-end gap-3">
    @csrf
    <div class="flex-1 min-w-60"><label class="form-label" for="vt-name">Add a visitor type</label><input id="vt-name" name="name" required maxlength="120" class="form-input" placeholder="e.g. Media / Filming crew"></div>
    <button class="btn-secondary text-sm py-2 px-4">Add</button>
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
