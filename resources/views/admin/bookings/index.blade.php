@extends('layouts.admin')

@section('title', 'Bookings')
@section('page_title', 'Manage Bookings')

@section('content')

{{-- Payment details missing: guests would see no bank details --}}
@if(! \App\Support\PaymentDetails::configured() && auth()->user()->can('settings.view'))
<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
    <strong>Payment details are not set.</strong> Guests are told the team will email them how to pay. Set the bank account and DuitNow QR in the server settings (see docs/rooms-and-payments.md).
</div>
@endif

{{-- To-do: receipts waiting to be checked --}}
@if($stats['to_check'] > 0)
<div class="mb-5 rounded-xl border-2 border-earth-300 bg-earth-50 px-5 py-4 flex flex-col sm:flex-row sm:items-center gap-3 justify-between" role="status">
    <div class="flex items-start gap-3">
        <x-icon name="receipt" class="w-6 h-6 text-earth-700 mt-0.5" />
        <div>
            <div class="font-semibold text-earth-900">{{ $stats['to_check'] }} pending with receipt uploaded</div>
            <div class="text-sm text-earth-800">Proof of payment received, waiting for confirmation.</div>
        </div>
    </div>
    @if(request('status') !== \App\Http\Controllers\Admin\BookingController::FILTER_TO_CHECK)
    <a href="{{ request()->fullUrlWithQuery(['status' => \App\Http\Controllers\Admin\BookingController::FILTER_TO_CHECK, 'page' => null]) }}" class="btn-earth py-2 px-4 text-sm justify-center shrink-0">Show them</a>
    @endif
</div>
@endif

{{-- Summary (same filters, all statuses): count and amount --}}
@php
    $statCards = [
        ['label' => 'All bookings', 'value' => $stats['total'], 'amount' => $stats['total_amount'], 'status' => null, 'tone' => 'text-gray-900'],
        ['label' => 'Pending', 'value' => $stats['pending'], 'amount' => $stats['pending_amount'], 'status' => 'pending', 'tone' => 'text-amber-600'],
        ['label' => 'Confirmed', 'value' => $stats['confirmed'], 'amount' => $stats['confirmed_amount'], 'status' => 'confirmed', 'tone' => 'text-green-700'],
        ['label' => 'Cancelled', 'value' => $stats['cancelled'], 'amount' => $stats['cancelled_amount'], 'status' => 'cancelled', 'tone' => 'text-red-600'],
    ];
@endphp
<div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-6">
    @foreach($statCards as $card)
    <div class="relative bg-white rounded-xl border p-4 hover:border-forest-300 transition-colors {{ request('status') === $card['status'] || (!request('status') && !$card['status']) ? 'border-forest-400' : 'border-gray-200' }}">
        <a href="{{ request()->fullUrlWithQuery(['status' => $card['status'], 'page' => null]) }}" class="after:absolute after:inset-0">
            <div class="text-xs text-gray-500 uppercase tracking-wide">{{ $card['label'] }}</div>
        </a>
        <div class="text-2xl font-bold mt-1 {{ $card['tone'] }}">{{ number_format($card['value']) }}</div>
        <div class="text-xs text-gray-500 tabular-nums">{{ \App\Support\Money::rm($card['amount']) }}</div>
        @if($card['status'] === 'pending' && $stats['to_check'] > 0)
        <a href="{{ request()->fullUrlWithQuery(['status' => \App\Http\Controllers\Admin\BookingController::FILTER_TO_CHECK, 'page' => null]) }}"
           class="relative z-10 mt-1.5 inline-flex items-center gap-1 text-xs font-semibold text-earth-800 hover:underline">
            <x-icon name="receipt" class="w-3.5 h-3.5" /> {{ $stats['to_check'] }} with receipt — to confirm
        </a>
        @endif
    </div>
    @endforeach
    <div class="bg-white rounded-xl border border-gray-200 p-4 col-span-2 lg:col-span-1">
        <div class="text-xs text-gray-500 uppercase tracking-wide">Free capacity, night of {{ $capacityDate->format('d M') }}</div>
        <div class="text-sm mt-1.5 space-y-0.5">
            <div><span class="font-bold text-forest-700">{{ $capacity['units']['free'] }}</span> <span class="text-gray-500">of {{ $capacity['units']['total'] }} rooms/units</span></div>
            @if($capacity['places']['total'])
            <div><span class="font-bold text-forest-700">{{ $capacity['places']['free'] }}</span> <span class="text-gray-500">of {{ $capacity['places']['total'] }} package places</span></div>
            @endif
        </div>
    </div>
</div>

{{-- Filters --}}
<div class="bg-white rounded-xl border border-gray-200 p-4 mb-6">
    <form method="GET" class="flex flex-wrap gap-3 items-end">
        <div>
            <label class="form-label text-xs" for="f-search">Search</label>
            <input id="f-search" type="text" name="search" value="{{ request('search') }}"
                   class="form-input py-2 text-sm" placeholder="Ref, name, email, phone">
        </div>
        <div>
            <label class="form-label text-xs" for="f-status">Status</label>
            <select id="f-status" name="status" class="form-input py-2 text-sm">
                <option value="">All statuses</option>
                <option value="{{ \App\Http\Controllers\Admin\BookingController::FILTER_TO_CHECK }}" @selected(request('status') === \App\Http\Controllers\Admin\BookingController::FILTER_TO_CHECK)>Pending + receipt uploaded</option>
                @foreach(['pending', 'confirmed', 'cancelled', 'completed'] as $s)
                <option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label text-xs" for="f-source">Source</label>
            <select id="f-source" name="source" class="form-input py-2 text-sm">
                <option value="">All sources</option>
                @foreach(\App\Models\Booking::SOURCES as $value => $label)
                <option value="{{ $value }}" @selected(request('source') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label text-xs" for="f-area">Area</label>
            <select id="f-area" name="area" class="form-input py-2 text-sm">
                <option value="">All areas</option>
                @foreach($areas as $a)
                <option value="{{ $a->id }}" @selected(request('area') == $a->id)>{{ $a->short_name ?? $a->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label text-xs" for="f-resource">Accommodation / package</label>
            <select id="f-resource" name="resource" class="form-input py-2 text-sm max-w-[16rem]">
                <option value="">All</option>
                @foreach($areas as $a)
                    @if($a->accommodationTypes->isNotEmpty() || $a->packages->isNotEmpty())
                    <optgroup label="{{ $a->short_name ?? $a->name }}">
                        @foreach($a->accommodationTypes as $acc)
                        <option value="accommodation:{{ $acc->id }}" @selected(request('resource') === "accommodation:{$acc->id}")>{{ $acc->name }}</option>
                        @endforeach
                        @foreach($a->packages as $pkg)
                        <option value="package:{{ $pkg->id }}" @selected(request('resource') === "package:{$pkg->id}")>Package: {{ $pkg->name }}</option>
                        @endforeach
                    </optgroup>
                    @endif
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label text-xs" for="f-type">Type</label>
            <select id="f-type" name="type" class="form-input py-2 text-sm">
                <option value="">All types</option>
                @foreach(['package' => 'Package', 'accommodation_only' => 'Accommodation only', 'day_trip' => 'Day visit', 'customised' => 'Customised'] as $value => $label)
                <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label text-xs" for="f-from">Staying from</label>
            <input id="f-from" type="date" name="from" value="{{ request('from') }}" class="form-input py-2 text-sm">
        </div>
        <div>
            <label class="form-label text-xs" for="f-to">to</label>
            <input id="f-to" type="date" name="to" value="{{ request('to') }}" class="form-input py-2 text-sm">
        </div>
        <button type="submit" class="btn-primary py-2 px-4 text-sm">Filter</button>
        <a href="{{ route('admin.bookings.index') }}" class="btn-secondary py-2 px-4 text-sm">Clear</a>
        <div class="ml-auto flex gap-2">
            @can('bookings.export')
            <a href="{{ route('admin.bookings.export', request()->except('page')) }}" class="btn-secondary py-2 px-4 text-sm">Export CSV</a>
            @endcan
            <a href="{{ route('admin.bookings.import.form') }}" class="btn-secondary py-2 px-4 text-sm">
                Import from Excel
            </a>
            <a href="{{ route('admin.bookings.create') }}" class="btn-primary py-2 px-4 text-sm">
                + New Booking
            </a>
        </div>
    </form>
</div>

{{-- Table (with bulk confirm) --}}
<div class="bg-white rounded-xl border border-gray-200 overflow-hidden" x-data="{ picked: [] }">
    @if($canConfirm)
    <form id="bulk-form" method="POST" action="{{ route('admin.bookings.bulk-confirm') }}"
          class="flex flex-wrap items-center gap-3 px-4 py-3 border-b border-gray-100 bg-gray-50/70"
          @submit="if (!confirm('Confirm the payment of ' + picked.length + ' booking(s)? Only bookings that are still pending are changed. The amount due is recorded as received and each guest is emailed.')) $event.preventDefault()">
        @csrf
        <span class="text-sm text-gray-600"><span x-text="picked.length">0</span> selected</span>
        <button type="submit" class="btn-primary py-1.5 px-3 text-sm" :disabled="picked.length === 0" :class="picked.length === 0 && 'opacity-50 cursor-not-allowed'">
            <x-icon name="check" class="w-4 h-4" /> Confirm
        </button>
        <span class="text-xs text-gray-500">Confirms payment for selected bookings that are still pending; others are skipped.</span>
    </form>
    @endif
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    @if($canConfirm)
                    <th class="pl-4 py-3 w-8">
                        <input type="checkbox" aria-label="Select all on this page" class="rounded border-gray-300 text-forest-700"
                               @change="picked = $event.target.checked ? [...document.querySelectorAll('input[data-bulk]')].map(i => { i.checked = true; return i.value }) : ([...document.querySelectorAll('input[data-bulk]')].forEach(i => i.checked = false), [])">
                    </th>
                    @endif
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Ref</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Contact</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Area / type</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Source</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Dates</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Amount</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Status</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Payment</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Assigned</th>
                    <th class="text-left px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($bookings as $booking)
                <tr class="hover:bg-gray-50 transition-colors {{ $booking->receiptToCheck() ? 'bg-earth-50/40' : '' }}">
                    @if($canConfirm)
                    <td class="pl-4 py-3">
                        <input type="checkbox" name="ids[]" value="{{ $booking->id }}" form="bulk-form" data-bulk aria-label="Select {{ $booking->booking_ref }}"
                               class="rounded border-gray-300 text-forest-700"
                               @change="$event.target.checked ? picked.push('{{ $booking->id }}') : picked = picked.filter(i => i !== '{{ $booking->id }}')">
                    </td>
                    @endif
                    <td class="px-4 py-3 font-semibold text-gray-900 whitespace-nowrap font-mono text-xs">
                        {{ $booking->booking_ref }}
                        @if($booking->hasReceipt())
                        <span class="inline-flex align-middle ml-1 {{ $booking->receiptToCheck() ? 'text-earth-700' : 'text-gray-400' }}" title="{{ $booking->receiptToCheck() ? 'Receipt uploaded, to check' : 'Receipt checked' }}">
                            <x-icon name="receipt" class="w-4 h-4" :label="$booking->receiptToCheck() ? 'Receipt uploaded, to check' : 'Receipt checked'" />
                        </span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-900">{{ $booking->contact_name }}</div>
                        <div class="text-gray-400 text-xs">{{ $booking->contact_email }}</div>
                    </td>
                    <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                        {{ $booking->conservationArea->short_name }}
                        <div class="text-xs text-gray-400">{{ $booking->accommodationType?->name ?? $booking->package?->name ?? ucfirst(str_replace('_', ' ', $booking->booking_type)) }}</div>
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        <span class="badge {{ match($booking->source) { 'admin' => 'bg-blue-100 text-blue-700', 'import' => 'bg-purple-100 text-purple-700', default => 'bg-forest-50 text-forest-700' } }}">{{ $booking->source === 'public' ? 'Public' : ($booking->source === 'import' ? 'Import' : 'Admin') }}</span>
                        @if($booking->channel)<div class="text-xs text-gray-400 mt-0.5">{{ $booking->channelLabel() }}</div>@endif
                        @if($booking->createdBy)<div class="text-xs text-gray-400">by {{ $booking->createdBy->name }}</div>@endif
                    </td>
                    <td class="px-4 py-3 text-gray-500 whitespace-nowrap text-xs">
                        {{ $booking->check_in_date->format('d M Y') }}<br>
                        to {{ $booking->check_out_date->format('d M Y') }}
                    </td>
                    <td class="px-4 py-3 font-semibold text-gray-900 whitespace-nowrap tabular-nums">{{ \App\Support\Money::rm($booking->payableAmount()) }}</td>
                    <td class="px-4 py-3"><span class="status-{{ $booking->status }}">{{ ucfirst($booking->status) }}</span></td>
                    <td class="px-4 py-3">
                        <span class="badge {{ $booking->payment_status === 'paid' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                            {{ ucfirst($booking->payment_status) }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-gray-500 text-xs whitespace-nowrap">{{ $booking->assignedTo?->name ?? '—' }}</td>
                    <td class="px-4 py-3">
                        <a href="{{ route('admin.bookings.show', $booking) }}" class="text-forest-600 hover:text-forest-800 font-medium text-xs">View</a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="{{ $canConfirm ? 11 : 10 }}" class="px-4 py-12 text-center text-gray-400">No bookings found.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($bookings->hasPages())
    <div class="p-4 border-t border-gray-100">
        {{ $bookings->links() }}
    </div>
    @endif
</div>

@endsection
