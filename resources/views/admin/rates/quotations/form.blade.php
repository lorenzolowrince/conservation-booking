@extends('layouts.admin')

@php $editing = $quotation->exists; @endphp
@section('title', $editing ? 'Edit '.$quotation->quotation_no : 'New Quotation')
@section('page_title', $editing ? 'Edit Quotation '.$quotation->quotation_no : 'New Customised Tour Quotation')

@section('content')
@php
    $lines = old('lines', $editing
        ? $quotation->lines->map(fn ($l) => ['customised_item_id' => $l->customised_item_id, 'visitor_category_id' => $l->visitor_category_id === $quotation->visitor_category_id ? null : $l->visitor_category_id, 'qty' => rtrim(rtrim($l->qty, '0'), '.')])->all()
        : []);
    $lines = array_map(fn ($l) => ['customised_item_id' => isset($l['customised_item_id']) ? (int) $l['customised_item_id'] : null,
        'visitor_category_id' => empty($l['visitor_category_id']) ? null : (int) $l['visitor_category_id'], 'qty' => $l['qty'] ?? 1], $lines);
    $state = [
        'items' => $items,
        'categories' => $categories->map->only('id', 'code', 'name', 'market'),
        'category' => (int) old('visitor_category_id', $quotation->visitor_category_id ?? $categories->first()?->id),
        'arrival' => old('arrival_date', $quotation->arrival_date?->toDateString()),
        'departure' => old('departure_date', $quotation->departure_date?->toDateString()),
        'adults' => (int) old('adults', $quotation->adults),
        'children' => (int) old('children', $quotation->children),
        'intlPax' => old('intl_pax', $quotation->intl_pax ?? ''),
        'rooms' => old('ttx_rooms', $quotation->ttx_rooms ?? ''),
        'guides' => old('guides', $editing ? $quotation->guides : ''),
        'discount' => old('discount_amount', $editing ? (float) $quotation->discount_amount : ''),
        'deposit' => old('deposit', $editing ? (float) $quotation->deposit : ''),
        'lines' => array_values($lines),
        'adminPct' => (float) $card->admin_charge_pct,
        'sstPct' => (float) $card->sst_pct,
        'ttx' => (float) $card->ttx_per_night_intl,
    ];
@endphp
@include('admin.rates.partials.toolbar', ['keep' => ['area' => $area?->id], 'quoting' => true])
@include('admin.rates.partials.errors')

<form method="POST" action="{{ $editing ? route('admin.rates.quotations.update', $quotation) : route('admin.rates.quotations.store') }}"
      x-data="quotationForm({{ Js::from($state) }})" class="space-y-6">
    @csrf
    @if($editing) @method('PUT') @endif
    <input type="hidden" name="card" value="{{ $card->id }}">

    <div class="bg-white rounded-xl border border-gray-200 p-6">
        <h2 class="font-semibold text-gray-900 mb-4">Client and visit</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="sm:col-span-2"><label class="form-label" for="client_name">Client / group <span class="text-red-500">*</span></label>
                <input id="client_name" name="client_name" required maxlength="255" class="form-input" value="{{ old('client_name', $quotation->client_name) }}"></div>
            <div><label class="form-label" for="contact_name">Contact person</label>
                <input id="contact_name" name="contact_name" maxlength="255" class="form-input" value="{{ old('contact_name', $quotation->contact_name) }}"></div>
            <div><label class="form-label" for="contact_phone">Phone</label>
                <input id="contact_phone" name="contact_phone" maxlength="30" class="form-input" value="{{ old('contact_phone', $quotation->contact_phone) }}"></div>
            <div class="sm:col-span-2"><label class="form-label" for="contact_email">Email</label>
                <input id="contact_email" name="contact_email" type="email" maxlength="255" class="form-input" value="{{ old('contact_email', $quotation->contact_email) }}"></div>
            <div><label class="form-label" for="area">Area</label>
                <select id="area" name="area" class="form-input" onchange="if (confirm('Change area? The form reloads and item lines are cleared.')) location.href = '{{ route($editing ? 'admin.rates.quotations.edit' : 'admin.rates.quotations.create', $editing ? [$quotation, 'card' => $card->id] : ['card' => $card->id]) }}&area=' + this.value; else this.value = '{{ $area?->id }}'">
                    @foreach($areas as $a)<option value="{{ $a->id }}" @selected($a->id === $area?->id)>{{ $a->short_name }}</option>@endforeach
                </select></div>
            <div><label class="form-label" for="booking_ref">Linked booking ref</label>
                <input id="booking_ref" name="booking_ref" maxlength="40" class="form-input" placeholder="Optional" value="{{ old('booking_ref', $quotation->booking?->booking_ref) }}"></div>
            <div><label class="form-label" for="arrival_date">Arrival <span class="text-red-500">*</span></label>
                <input id="arrival_date" name="arrival_date" type="date" required class="form-input" x-model="arrival"></div>
            <div><label class="form-label" for="departure_date">Departure <span class="text-red-500">*</span></label>
                <input id="departure_date" name="departure_date" type="date" required class="form-input" x-model="departure" :min="arrival"></div>
            <div><span class="form-label">Nights</span><p class="min-h-12 flex items-center text-lg font-semibold tabular-nums" x-text="nights()"></p></div>
            <div><label class="form-label" for="visitor_type">Visitor type</label>
                <input id="visitor_type" name="visitor_type" maxlength="120" class="form-input" list="visitor-types" placeholder="Choose or type" value="{{ old('visitor_type', $quotation->visitor_type) }}">
                <datalist id="visitor-types">@foreach(\App\Models\CustomisedVisitorType::active()->get() as $vt)<option value="{{ $vt->name }}">@endforeach</datalist></div>
            <div class="sm:col-span-2"><label class="form-label" for="visitor_category_id">Visitor category <span class="text-red-500">*</span></label>
                <select id="visitor_category_id" name="visitor_category_id" class="form-input" x-model.number="category">
                    @foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach
                </select>
                <p class="form-hint">Lines use this category unless a line has its own (mixed groups).</p></div>
            <div><label class="form-label" for="adults">Adults</label>
                <input id="adults" name="adults" type="number" min="0" max="999" required class="form-input" x-model.number="adults"></div>
            <div><label class="form-label" for="children">Children</label>
                <input id="children" name="children" type="number" min="0" max="999" required class="form-input" x-model.number="children"></div>
            <div><label class="form-label" for="intl_pax">International guests</label>
                <input id="intl_pax" name="intl_pax" type="number" min="0" max="999" class="form-input" x-model="intlPax" :placeholder="isForeign() ? pax() : 0">
                <p class="form-hint">Blank = <span x-text="isForeign() ? 'everyone (foreign category)' : 'none'"></span>.</p></div>
            <div><label class="form-label" for="ttx_rooms">Rooms for international guests</label>
                <input id="ttx_rooms" name="ttx_rooms" type="number" min="0" max="999" class="form-input" x-model="rooms" :placeholder="autoRooms()" :disabled="!intl()">
                <p class="form-hint">Tourism tax: RM<span x-text="ttx"></span> × nights × rooms. Blank = two to a room (<span x-text="autoRooms()"></span>).</p></div>
            <div><label class="form-label" for="guides">Guides</label>
                <input id="guides" name="guides" type="number" min="0" max="999" class="form-input" x-model="guides" :placeholder="autoGuides()">
                <p class="form-hint">Blank = 1 per 6 visitors (<span x-text="autoGuides()"></span>).</p></div>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="font-semibold text-gray-900">Items</h2>
            <span class="text-xs text-gray-500">Rates come from “{{ $card->name }}” for the chosen category.</span>
        </div>
        <div class="relative overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">Item</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-600">Category</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-600">Qty</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-600">Rate RM</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-600">Amount RM</th>
                        <th class="px-4 py-2.5"><span class="sr-only">Remove</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template x-for="(line, i) in lines" :key="i">
                        <tr>
                            <td class="px-4 py-2">
                                <select :name="`lines[${i}][customised_item_id]`" x-model.number="line.customised_item_id" class="rate-select w-full max-w-md" :aria-label="`Line ${i + 1} item`" required>
                                    <template x-for="section in sections()" :key="section">
                                        <optgroup :label="section">
                                            <template x-for="item in items.filter(it => it.section === section)" :key="item.id">
                                                <option :value="item.id" :selected="item.id === line.customised_item_id" :disabled="rateOf(item) === null"
                                                        x-text="`${item.name} (${item.unit})` + (rateOf(item) === null ? ' · not offered' : '')"></option>
                                            </template>
                                        </optgroup>
                                    </template>
                                </select>
                                <p class="text-xs text-red-700 mt-1" x-show="line.customised_item_id && lineRate(line) === null">Not offered to this category.</p>
                            </td>
                            <td class="px-4 py-2">
                                <select :name="`lines[${i}][visitor_category_id]`" x-model.number="line.visitor_category_id" class="rate-select" :aria-label="`Line ${i + 1} category`">
                                    <option :value="''" :selected="!line.visitor_category_id">Quotation's</option>
                                    <template x-for="c in categories" :key="c.id"><option :value="c.id" :selected="c.id === line.visitor_category_id" x-text="c.code.replace('_', ' ')"></option></template>
                                </select>
                            </td>
                            <td class="px-4 py-2 text-right">
                                <input :name="`lines[${i}][qty]`" type="number" step="0.01" min="0.01" required x-model="line.qty" class="rate-input w-20" :aria-label="`Line ${i + 1} quantity`">
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums text-gray-700" x-text="lineRate(line) === null ? '—' : money(lineRate(line))"></td>
                            <td class="px-4 py-2 text-right tabular-nums font-medium" x-text="money(lineAmount(line) / 100)"></td>
                            <td class="px-4 py-2 text-right"><button type="button" @click="lines.splice(i, 1)" class="text-red-600 text-xs hover:underline">Remove</button></td>
                        </tr>
                    </template>
                    <tr x-show="!lines.length"><td colspan="6" class="px-4 py-6 text-center text-gray-400">No items yet.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="px-6 py-3 border-t border-gray-100">
            <button type="button" @click="addLine()" class="btn-secondary text-sm py-2 px-4">+ Add item</button>
        </div>
    </div>

    <div class="grid lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <div class="grid grid-cols-2 gap-4">
                <div><label class="form-label" for="discount_amount">Discount RM</label>
                    <input id="discount_amount" name="discount_amount" type="number" step="0.01" min="0" class="form-input" x-model="discount" aria-describedby="discount-hint">
                    <p id="discount-hint" class="form-hint">Only on items that can be discounted: not compulsory fees or direct costs.</p></div>
                <div><label class="form-label" for="deposit">Deposit received RM</label>
                    <input id="deposit" name="deposit" type="number" step="0.01" min="0" class="form-input" x-model="deposit"></div>
            </div>
            <div x-show="cents(discount) > 0"><label class="form-label" for="discount_reference">Official letter reference <span class="text-red-500">*</span></label>
                <input id="discount_reference" name="discount_reference" maxlength="255" class="form-input" value="{{ old('discount_reference', $quotation->discount_reference) }}" :required="cents(discount) > 0"></div>
            <div><label class="form-label" for="notes">Notes</label>
                <textarea id="notes" name="notes" rows="3" maxlength="2000" class="form-input">{{ old('notes', $quotation->notes) }}</textarea></div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h2 class="font-semibold text-gray-900 mb-3">Summary <span class="text-xs font-normal text-gray-500">(preview; saved totals are calculated by the server)</span></h2>
            <dl class="text-sm divide-y divide-gray-100">
                <div class="flex justify-between py-1.5"><dt>Subtotal</dt><dd class="tabular-nums" x-text="money(t().subtotal / 100)"></dd></div>
                <div class="flex justify-between py-1.5"><dt>Less discount</dt><dd class="tabular-nums" x-text="'− ' + money(cents(discount) / 100)"></dd></div>
                <div class="flex justify-between py-1.5"><dt>Admin charge (<span x-text="adminPct"></span>%)</dt><dd class="tabular-nums" x-text="money(t().admin / 100)"></dd></div>
                <div class="flex justify-between py-1.5 font-medium"><dt>Total before SST</dt><dd class="tabular-nums" x-text="money(t().beforeSst / 100)"></dd></div>
                <div class="flex justify-between py-1.5"><dt>SST (<span x-text="sstPct"></span>%)</dt><dd class="tabular-nums" x-text="money(t().sst / 100)"></dd></div>
                <div class="flex justify-between py-1.5"><dt>Tourism tax</dt><dd class="tabular-nums" x-text="money(t().ttx / 100)"></dd></div>
                <div class="flex justify-between py-2 text-base font-semibold"><dt>Total</dt><dd class="tabular-nums" x-text="'RM ' + money(t().total / 100)"></dd></div>
                <div class="flex justify-between py-1.5"><dt>Less deposit</dt><dd class="tabular-nums" x-text="'− ' + money(cents(deposit) / 100)"></dd></div>
                <div class="flex justify-between py-2 font-semibold text-forest-800"><dt>Balance payable</dt><dd class="tabular-nums" x-text="'RM ' + money((t().total - cents(deposit)) / 100)"></dd></div>
            </dl>
        </div>
    </div>

    <div class="flex justify-end gap-3">
        <a href="{{ $editing ? route('admin.rates.quotations.show', $quotation) : route('admin.rates.quotations.index') }}" class="btn-ghost text-sm">Cancel</a>
        <button type="submit" class="btn-primary text-sm py-2.5 px-6">{{ $editing ? 'Save changes' : 'Save quotation' }}</button>
    </div>
</form>

@push('scripts')
<script>
    // Live preview only. Integer cents and half-up rounding, as the server does.
    function quotationForm(s) {
        return {
            ...s,
            cents(v) { const n = parseFloat(v); return isNaN(n) ? 0 : Math.round(n * 100); },
            pct(c, p) { const v = c * Math.round(p * 100); return Math.sign(v) * Math.floor((Math.abs(v) * 2 + 10000) / 20000); },
            money(v) { return Number(v).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            nights() {
                if (!this.arrival || !this.departure) return 0;
                return Math.max(0, Math.round((new Date(this.departure) - new Date(this.arrival)) / 86400000));
            },
            pax() { return (this.adults || 0) + (this.children || 0); },
            autoGuides() { return Math.ceil(this.pax() / 6); },
            intl() { return this.intlPax === '' || this.intlPax === null ? (this.isForeign() ? this.pax() : 0) : Math.min(parseInt(this.intlPax) || 0, this.pax()); },
            autoRooms() { return Math.ceil(this.intl() / 2); },
            ttxRooms() {
                const intl = this.intl(); if (!intl) return 0;
                return Math.min(this.rooms === '' || this.rooms === null ? this.autoRooms() : (parseInt(this.rooms) || 0), intl);
            },
            isForeign() { return this.categories.find(c => c.id === this.category)?.market === 'INTL'; },
            sections() { return [...new Set(this.items.map(i => i.section))]; },
            rateOf(item, category = null) { const r = item.rates[category || this.category]; return r === undefined ? null : parseFloat(r); },
            lineRate(line) { const item = this.items.find(i => i.id === line.customised_item_id); return item ? this.rateOf(item, line.visitor_category_id) : null; },
            lineAmount(line) {
                const r = this.lineRate(line); if (r === null) return 0;
                return Math.floor((this.cents(r) * this.cents(line.qty) * 2 + 100) / 200);
            },
            addLine() {
                const first = this.items.find(i => this.rateOf(i) !== null);
                this.lines.push({ customised_item_id: first ? first.id : null, visitor_category_id: null, qty: 1 });
            },
            t() {
                const subtotal = this.lines.reduce((sum, l) => sum + this.lineAmount(l), 0);
                const net = subtotal - this.cents(this.discount);
                const admin = this.pct(net, this.adminPct);
                const beforeSst = net + admin;
                const sst = this.pct(beforeSst, this.sstPct);
                const ttx = this.cents(this.ttx) * this.nights() * this.ttxRooms();
                return { subtotal, admin, beforeSst, sst, ttx, total: beforeSst + sst + ttx };
            },
        };
    }
</script>
@endpush
@endsection
