@extends('layouts.admin')

@section('title', 'Payments')
@section('page_title', 'Payment Management')

@section('content')

<form method="GET" class="flex flex-wrap items-end gap-3 mb-6">
    @if($areas->count() > 1)
    <div>
        <label class="form-label text-xs" for="p-area">Conservation area</label>
        <select id="p-area" name="area" class="form-input py-2 text-sm">
            <option value="">All my areas</option>
            @foreach($areas as $a)<option value="{{ $a->id }}" @selected((string) request('area') === (string) $a->id)>{{ $a->short_name }}</option>@endforeach
        </select>
    </div>
    @endif
    <div><label class="form-label text-xs" for="p-from">Paid from</label><input id="p-from" type="date" name="from" value="{{ request('from') }}" class="form-input py-2 text-sm"></div>
    <div><label class="form-label text-xs" for="p-to">To</label><input id="p-to" type="date" name="to" value="{{ request('to') }}" class="form-input py-2 text-sm"></div>
    <div>
        <label class="form-label text-xs" for="p-type">Type</label>
        <select id="p-type" name="type" class="form-input py-2 text-sm">
            <option value="">Payments and refunds</option>
            <option value="payment" @selected(request('type') === 'payment')>Payments</option>
            <option value="refund" @selected(request('type') === 'refund')>Refunds</option>
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="p-method">Method</label>
        <select id="p-method" name="method" class="form-input py-2 text-sm">
            <option value="">Any method</option>
            @foreach(\App\Models\Payment::METHODS as $k => $l)<option value="{{ $k }}" @selected(request('method') === $k)>{{ $l }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="p-status">Records</label>
        <select id="p-status" name="status" class="form-input py-2 text-sm">
            <option value="">Valid</option>
            <option value="voided" @selected(request('status') === 'voided')>Voided</option>
        </select>
    </div>
    <button type="submit" class="btn-primary py-2 px-4 text-sm">Apply</button>
    @if(request()->query())<a href="{{ route('admin.payments.index') }}" class="btn-secondary py-2 px-4 text-sm">Clear</a>@endif
</form>

<div class="grid grid-cols-2 lg:grid-cols-3 gap-3 mb-6">
    @include('admin.dashboard._tile', ['label' => 'Received', 'value' => 'RM ' . number_format((float) ($totals['payment'] ?? 0), 2)])
    @include('admin.dashboard._tile', ['label' => 'Refunded', 'value' => 'RM ' . number_format((float) ($totals['refund'] ?? 0), 2)])
    @include('admin.dashboard._tile', ['label' => 'Net', 'value' => 'RM ' . number_format((float) ($totals['payment'] ?? 0) - (float) ($totals['refund'] ?? 0), 2)])
</div>

<section class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-8">
    <div class="p-5 border-b border-gray-100"><h2 class="font-display font-bold text-gray-900">Payment records</h2></div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-600">
                <tr>
                    <th class="text-left px-4 py-2 font-semibold">Date</th>
                    <th class="text-left px-4 py-2 font-semibold">Booking</th>
                    <th class="text-left px-4 py-2 font-semibold">Type</th>
                    <th class="text-right px-4 py-2 font-semibold">Amount</th>
                    <th class="text-left px-4 py-2 font-semibold">Method / reference</th>
                    <th class="text-left px-4 py-2 font-semibold">Recorded by</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50" style="font-variant-numeric: tabular-nums">
                @forelse($records as $p)
                <tr class="{{ $p->isVoided() ? 'text-gray-400' : 'text-gray-800' }}">
                    <td class="px-4 py-2 whitespace-nowrap">{{ $p->paid_on->format('d M Y') }}</td>
                    <td class="px-4 py-2"><a href="{{ route('admin.bookings.show', $p->booking_id) }}#payments" class="text-forest-700 hover:underline">{{ $p->booking?->booking_ref }}</a>
                        <span class="block text-xs text-gray-500">{{ $p->booking?->contact_name }}</span></td>
                    <td class="px-4 py-2">{{ $p->type === 'refund' ? 'Refund' : 'Payment' }}@if($p->isVoided()) <span class="text-xs">(voided)</span>@endif</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ $p->type === 'refund' ? '−' : '' }}RM {{ number_format((float) $p->amount, 2) }}</td>
                    <td class="px-4 py-2">{{ $p->methodLabel() ?? '—' }}@if($p->reference) · {{ $p->reference }}@endif</td>
                    <td class="px-4 py-2 text-xs">{{ $p->recordedBy?->name ?? 'System' }}</td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No payment records for this selection.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($records->hasPages())<div class="p-4 border-t border-gray-100">{{ $records->links() }}</div>@endif
</section>

<section class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="p-5 border-b border-gray-100">
        <h2 class="font-display font-bold text-gray-900">Balances due</h2>
        <p class="text-xs text-gray-500 mt-0.5">Bookings not cancelled that are not fully paid, by arrival date.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-600">
                <tr>
                    <th class="text-left px-4 py-2 font-semibold">Arrival</th>
                    <th class="text-left px-4 py-2 font-semibold">Booking</th>
                    <th class="text-left px-4 py-2 font-semibold">Area</th>
                    <th class="text-right px-4 py-2 font-semibold">Total</th>
                    <th class="text-right px-4 py-2 font-semibold">Received</th>
                    <th class="text-right px-4 py-2 font-semibold">Balance due</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50" style="font-variant-numeric: tabular-nums">
                @forelse($due as $r)
                <tr>
                    <td class="px-4 py-2 whitespace-nowrap">{{ $r['booking']->check_in_date->format('d M Y') }}</td>
                    <td class="px-4 py-2"><a href="{{ route('admin.bookings.show', $r['booking']) }}#payments" class="text-forest-700 hover:underline">{{ $r['booking']->booking_ref }}</a>
                        <span class="block text-xs text-gray-500">{{ $r['booking']->contact_name }}</span></td>
                    <td class="px-4 py-2">{{ $r['booking']->conservationArea?->short_name }}</td>
                    <td class="px-4 py-2 text-right">RM {{ number_format($r['total'], 2) }}</td>
                    <td class="px-4 py-2 text-right">RM {{ number_format($r['net'], 2) }}</td>
                    <td class="px-4 py-2 text-right font-semibold">RM {{ number_format($r['balance'], 2) }}</td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Nothing outstanding.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
