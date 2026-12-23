{{-- Payments and refunds. Expects $booking, $payments, $paymentSummary. --}}
@can('payments.view', $booking)
<div class="bg-white rounded-xl border border-gray-200 p-6" id="payments" x-data="{ adding: {{ $errors->hasAny(['amount', 'method', 'paid_on', 'type']) ? 'true' : 'false' }} }">
    <div class="flex items-start justify-between gap-3 mb-3">
        <div>
            <h2 class="font-display font-bold text-gray-900">Payments</h2>
            <p class="text-xs text-gray-500 mt-0.5">
                Total RM {{ number_format($paymentSummary['total'], 2) }} ·
                received RM {{ number_format($paymentSummary['paid'], 2) }}
                @if($paymentSummary['refunded'] > 0) · refunded RM {{ number_format($paymentSummary['refunded'], 2) }} @endif
                · <strong class="{{ $paymentSummary['balance'] > 0 ? 'text-red-700' : 'text-forest-700' }}">balance RM {{ number_format($paymentSummary['balance'], 2) }}</strong>
            </p>
        </div>
        @can('payments.edit', $booking)
        <button type="button" class="btn-secondary text-xs py-1.5 px-3 shrink-0" @click="adding = ! adding" :aria-expanded="adding.toString()">Record payment or refund</button>
        @endcan
    </div>

    @error('void')<p class="text-sm text-red-700 mb-2">{{ $message }}</p>@enderror

    @can('payments.edit', $booking)
    <form action="{{ route('admin.bookings.payments.store', $booking) }}" method="POST" x-show="adding" x-cloak
          class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4 p-4 rounded-lg bg-gray-50 border border-gray-200">
        @csrf
        <div>
            <label class="form-label text-xs" for="pay-type">Type</label>
            <select id="pay-type" name="type" class="form-input text-sm">
                <option value="payment" @selected(old('type', 'payment') === 'payment')>Payment received</option>
                <option value="refund" @selected(old('type') === 'refund')>Refund given</option>
            </select>
        </div>
        <div>
            <label class="form-label text-xs" for="pay-amount">Amount (RM)</label>
            <input id="pay-amount" type="number" name="amount" step="0.01" min="0.01" class="form-input text-sm" required
                   value="{{ old('amount', $paymentSummary['balance'] > 0 ? number_format($paymentSummary['balance'], 2, '.', '') : '') }}">
            @error('amount')<p class="text-xs text-red-700 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="form-label text-xs" for="pay-method">Method</label>
            <select id="pay-method" name="method" class="form-input text-sm" required>
                @foreach(\App\Models\Payment::METHODS as $key => $label)
                <option value="{{ $key }}" @selected(old('method', $booking->payment_method) === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label text-xs" for="pay-date">Date</label>
            <input id="pay-date" type="date" name="paid_on" class="form-input text-sm" required max="{{ today()->toDateString() }}" value="{{ old('paid_on', today()->toDateString()) }}">
            @error('paid_on')<p class="text-xs text-red-700 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="form-label text-xs" for="pay-ref">Reference (optional)</label>
            <input id="pay-ref" type="text" name="reference" maxlength="100" class="form-input text-sm" value="{{ old('reference') }}" placeholder="Receipt or transfer no.">
        </div>
        <div>
            <label class="form-label text-xs" for="pay-notes">Notes (optional)</label>
            <input id="pay-notes" type="text" name="notes" maxlength="500" class="form-input text-sm" value="{{ old('notes') }}">
        </div>
        <div class="sm:col-span-2"><button type="submit" class="btn-primary text-sm py-2 px-4">Save</button></div>
    </form>
    @endcan

    @if($payments->isEmpty())
    <p class="text-sm text-gray-500">No payments recorded.</p>
    @else
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-xs text-gray-500">
                    <th class="py-2 pr-3 font-semibold">Date</th>
                    <th class="py-2 pr-3 font-semibold">Type</th>
                    <th class="py-2 pr-3 font-semibold text-right">Amount</th>
                    <th class="py-2 pr-3 font-semibold">Method / reference</th>
                    <th class="py-2 pr-3 font-semibold">Recorded by</th>
                    <th class="py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @foreach($payments as $p)
                <tr class="{{ $p->isVoided() ? 'text-gray-400' : 'text-gray-800' }}">
                    <td class="py-2 pr-3 whitespace-nowrap">{{ $p->paid_on->format('d M Y') }}</td>
                    <td class="py-2 pr-3">{{ $p->type === 'refund' ? 'Refund' : 'Payment' }}@if($p->isVoided()) <span class="text-xs">(voided)</span>@endif</td>
                    <td class="py-2 pr-3 text-right whitespace-nowrap {{ $p->isVoided() ? 'line-through' : '' }}">{{ $p->type === 'refund' ? '−' : '' }}RM {{ number_format((float) $p->amount, 2) }}</td>
                    <td class="py-2 pr-3">{{ $p->methodLabel() ?? '—' }}@if($p->reference) · {{ $p->reference }}@endif
                        @if($p->notes)<div class="text-xs text-gray-500">{{ $p->notes }}</div>@endif
                        @if($p->isVoided())<div class="text-xs">Voided {{ $p->voided_at->toMalaysia()->format('d M Y') }} by {{ $p->voidedBy?->name ?? 'unknown' }}: {{ $p->void_reason }}</div>@endif
                    </td>
                    <td class="py-2 pr-3 text-xs">{{ $p->recordedBy?->name ?? 'System' }}</td>
                    <td class="py-2 text-right">
                        @if(! $p->isVoided())
                        @can('payments.edit', $booking)
                        <form action="{{ route('admin.bookings.payments.void', [$booking, $p]) }}" method="POST"
                              x-data @submit="const r = prompt('Why is this record being voided?'); if (! r) { $event.preventDefault(); return; } $el.querySelector('[name=void_reason]').value = r;">
                            @csrf @method('PATCH')
                            <input type="hidden" name="void_reason">
                            <button type="submit" class="text-xs text-red-600 hover:underline">Void</button>
                        </form>
                        @endcan
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endcan
