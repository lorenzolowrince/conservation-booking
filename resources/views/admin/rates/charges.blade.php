@extends('layouts.admin')

@section('title', 'Charges & Tax')
@section('page_title', 'Visitor Rates · Charges & Tax')

@section('content')
@include('admin.rates.partials.toolbar')
@include('admin.rates.partials.errors')

<form method="POST" action="{{ route('admin.rates.charges.update') }}" data-track-changes class="bg-white rounded-xl border border-gray-200 max-w-3xl">
    @csrf @method('PUT')
    <fieldset @disabled(!$editable) class="p-6 space-y-6">
        <div>
            <h2 class="font-semibold text-gray-900 mb-3">Card</h2>
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2"><label class="form-label" for="name">Name</label>
                    <input id="name" name="name" class="form-input" maxlength="120" required value="{{ old('name', $card->name) }}"></div>
                <div><label class="form-label" for="year">Year</label>
                    <input id="year" name="year" type="number" min="2000" max="2100" class="form-input" required value="{{ old('year', $card->year) }}"></div>
                <div></div>
                <div><label class="form-label" for="valid_from">Valid from (visit date)</label>
                    <input id="valid_from" name="valid_from" type="date" class="form-input" required value="{{ old('valid_from', $card->valid_from->toDateString()) }}"></div>
                <div><label class="form-label" for="valid_to">Valid to (visit date)</label>
                    <input id="valid_to" name="valid_to" type="date" class="form-input" required value="{{ old('valid_to', $card->valid_to->toDateString()) }}"></div>
                <div class="sm:col-span-2"><label class="form-label" for="notes">Notes</label>
                    <input id="notes" name="notes" class="form-input" maxlength="255" value="{{ old('notes', $card->notes) }}"></div>
            </div>
        </div>

        <div>
            <h2 class="font-semibold text-gray-900 mb-1">Package charges</h2>
            <p class="text-xs text-gray-500 mb-3">Used by the package price generator and customised-tour quotations.</p>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="form-label" for="admin_charge_pct">Admin charge %</label>
                    <input id="admin_charge_pct" name="admin_charge_pct" type="number" step="0.01" min="0" max="100" class="form-input" required value="{{ old('admin_charge_pct', $card->admin_charge_pct) }}">
                    <p class="form-hint">Added to experience and room amounts. Compulsory fees get none.</p></div>
                <div><label class="form-label" for="sst_pct">SST %</label>
                    <input id="sst_pct" name="sst_pct" type="number" step="0.01" min="0" max="100" class="form-input" required value="{{ old('sst_pct', $card->sst_pct) }}">
                    <p class="form-hint">On the rounded pre-tax subtotal.</p></div>
                <div><label class="form-label" for="round_up_to">Round pre-tax subtotal up to nearest RM</label>
                    <input id="round_up_to" name="round_up_to" type="number" step="0.01" min="0" class="form-input" required value="{{ old('round_up_to', $card->round_up_to) }}">
                    <p class="form-hint">0 = no rounding.</p></div>
                <div><label class="form-label" for="ttx_per_night_intl">Tourism tax per night, international (RM)</label>
                    <input id="ttx_per_night_intl" name="ttx_per_night_intl" type="number" step="0.01" min="0" class="form-input" required value="{{ old('ttx_per_night_intl', $card->ttx_per_night_intl) }}">
                    <p class="form-hint">Charged per person per night to non-Malaysians.</p></div>
            </div>
        </div>

        @if($editable)
        <label class="flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="regenerate" value="1" class="w-4 h-4 mt-0.5 rounded text-forest-600" @checked(old('regenerate', true))>
            <span>Regenerate package prices now<span class="block text-xs text-gray-500">Recommended: prices only change when they are regenerated. You'll see which totals changed.</span></span>
        </label>
        @endif
    </fieldset>
    @include('admin.rates.partials.save-bar', ['class' => 'px-6 py-4 border-t border-gray-100 bg-gray-50/60 rounded-b-xl'])
</form>
@include('admin.rates.partials.track-changes')
@endsection
