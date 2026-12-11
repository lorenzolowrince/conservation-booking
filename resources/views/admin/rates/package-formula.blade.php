@extends('layouts.admin')

@section('title', 'Package Formula')
@section('page_title', 'Visitor Rates · Package Formula')

@section('content')
@php $th = 'px-3 py-2.5 font-semibold text-gray-600 text-xs uppercase tracking-wide'; @endphp
@include('admin.rates.partials.toolbar', ['keep' => ['area' => $area?->id]])
@include('admin.rates.partials.errors')

<div class="mb-4">@include('admin.rates.partials.area-picker')</div>

<form method="POST" action="{{ route('admin.rates.package-formula.update') }}" data-track-changes class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6"
      x-data="{ basis: {{ Js::from($components->mapWithKeys(fn ($c) => [$c->id => old("components.{$c->id}.qty_basis", $c->qty_basis)])) }} }">
    @csrf @method('PUT')
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <div class="px-4 py-3 border-b border-gray-100">
        <h2 class="font-semibold text-gray-900">What a package includes, per person</h2>
        <p class="text-xs text-gray-500">The room is added separately by occupancy (see Package Item Rates). Preview columns show the quantity for each stay length.</p>
    </div>
    <div class="relative overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th scope="col" class="{{ $th }} text-left">Order</th>
                    <th scope="col" class="{{ $th }} text-left">Item</th>
                    <th scope="col" class="{{ $th }} text-left">Bucket</th>
                    <th scope="col" class="{{ $th }} text-left">Quantity rule</th>
                    @foreach($durations as $d)<th scope="col" class="{{ $th }} text-right">{{ $d->code }}</th>@endforeach
                    <th class="{{ $th }}"><span class="sr-only">Remove</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($components as $c)
                <tr>
                    <td class="px-3 py-2">
                        <input name="components[{{ $c->id }}][sort_order]" type="number" min="0" max="999" required @disabled(!$editable)
                               value="{{ old("components.{$c->id}.sort_order", $c->sort_order) }}" class="rate-input w-16" aria-label="{{ $c->rateItem->name }} order">
                    </td>
                    <th scope="row" class="px-3 py-2 text-left font-medium text-gray-900">{{ $c->rateItem->name }}</th>
                    <td class="px-3 py-2">
                        <span class="badge {{ $c->rateItem->price_bucket === 'COMPULSORY' ? 'bg-sky-100 text-sky-800' : 'bg-forest-100 text-forest-800' }}">{{ ucfirst(strtolower($c->rateItem->price_bucket)) }}</span>
                    </td>
                    <td class="px-3 py-2">
                        <div class="flex items-center gap-2">
                            <select name="components[{{ $c->id }}][qty_basis]" class="rate-select" x-model="basis[{{ $c->id }}]" @disabled(!$editable) aria-label="{{ $c->rateItem->name }} quantity rule">
                                @foreach($bases as $value => $label)<option value="{{ $value }}" @selected($c->qty_basis === $value)>{{ $label }}</option>@endforeach
                            </select>
                            <input name="components[{{ $c->id }}][qty_fixed]" type="number" step="0.01" min="0" max="999" @disabled(!$editable)
                                   x-show="basis[{{ $c->id }}] === 'FIXED'" :disabled="{{ $editable ? 'false' : 'true' }} || basis[{{ $c->id }}] !== 'FIXED'"
                                   value="{{ old("components.{$c->id}.qty_fixed", $c->qty_fixed === null ? null : rtrim(rtrim($c->qty_fixed, '0'), '.')) }}"
                                   class="rate-input w-16" aria-label="{{ $c->rateItem->name }} fixed quantity">
                        </div>
                    </td>
                    @foreach($durations as $d)
                    <td class="px-3 py-2 text-right tabular-nums text-gray-700">{{ rtrim(rtrim(number_format($c->quantityFor($d->nights, $d->days), 2, '.', ''), '0'), '.') }}</td>
                    @endforeach
                    <td class="px-3 py-2 text-right">
                        @if($editable)<button type="submit" form="delete-pc-{{ $c->id }}" class="text-red-600 text-xs hover:underline">Remove</button>@endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="{{ 5 + $durations->count() }}" class="px-4 py-8 text-center text-gray-400">No components for {{ $area?->name }} on this card.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($components->isNotEmpty())@include('admin.rates.partials.save-bar')@endif
</form>

@if($editable)
@foreach($components as $c)
<form id="delete-pc-{{ $c->id }}" method="POST" action="{{ route('admin.rates.package-formula.destroy', $c) }}" class="hidden" onsubmit="return confirm('Remove {{ $c->rateItem->name }} from the package?')">
    @csrf @method('DELETE')
    <input type="hidden" name="card" value="{{ $card->id }}">
    @if($card->status === 'ACTIVE')<input type="hidden" name="confirm_active" value="1">@endif
</form>
@endforeach

<form method="POST" action="{{ route('admin.rates.package-formula.store') }}" class="bg-white rounded-xl border border-gray-200 p-5 mb-6" x-data="{ basis: '{{ old('qty_basis', 'FIXED') }}' }">
    @csrf
    <input type="hidden" name="area" value="{{ $area?->id }}">
    <h2 class="font-semibold text-gray-900 mb-4">Add component</h2>
    <div class="grid sm:grid-cols-4 gap-3 items-end">
        <div class="sm:col-span-2"><label class="form-label" for="pc-item">Item</label>
            <select id="pc-item" name="rate_item_id" class="form-input" required>
                @foreach($items->whereNotIn('id', $components->pluck('rate_item_id')) as $item)
                <option value="{{ $item->id }}">{{ $item->item_group }} · {{ $item->name }}</option>
                @endforeach
            </select></div>
        <div><label class="form-label" for="pc-basis">Quantity rule</label>
            <select id="pc-basis" name="qty_basis" class="form-input" x-model="basis">
                @foreach($bases as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select></div>
        <div x-show="basis === 'FIXED'"><label class="form-label" for="pc-qty">Fixed quantity</label>
            <input id="pc-qty" name="qty_fixed" type="number" step="0.01" min="0" max="999" class="form-input" value="{{ old('qty_fixed', 1) }}" :disabled="basis !== 'FIXED'"></div>
    </div>
    <div class="flex items-center justify-end gap-3 mt-4">
        @include('admin.rates.partials.confirm-active')
        <button class="btn-secondary text-sm py-2 px-4">Add</button>
    </div>
</form>
@endif

<div class="bg-white rounded-xl border border-gray-200 p-5 text-sm text-gray-700 max-w-3xl">
    <h2 class="font-semibold text-gray-900 mb-2">How a package price is worked out (per person)</h2>
    <ol class="list-decimal pl-5 space-y-1">
        <li><strong>Compulsory</strong> = compulsory items × quantity. No admin charge.</li>
        <li><strong>Experience</strong> = experience items × quantity, plus the {{ rtrim(rtrim($card->admin_charge_pct, '0'), '.') }}% admin charge.</li>
        <li><strong>Room</strong> = single: rate × nights; twin-sharing: rate × nights ÷ 2; child: by the child room charge. Plus the admin charge.</li>
        <li><strong>Subtotal</strong> = compulsory + experience + room, rounded <em>up</em> to the nearest RM{{ rtrim(rtrim($card->round_up_to, '0'), '.') }}.</li>
        <li><strong>SST</strong> = rounded subtotal × {{ rtrim(rtrim($card->sst_pct, '0'), '.') }}%.</li>
        <li><strong>Tourism tax</strong> = international guests only: RM{{ rtrim(rtrim($card->ttx_per_night_intl, '0'), '.') }} × nights.</li>
        <li><strong>Final</strong> = rounded subtotal + SST + tourism tax.</li>
    </ol>
    <p class="text-xs text-gray-500 mt-3">Each step rounds half-up to 2 decimals, as the Excel workbook does. Item rates use the most specific row: room type + stay, then room type, then stay, then the general rate.</p>
</div>
@include('admin.rates.partials.track-changes')
@endsection
