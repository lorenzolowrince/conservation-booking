@extends('layouts.app')

@section('title', 'Booking Received — ' . $booking->booking_ref)

@php
    $status = $booking->status;
    $paid = $booking->payment_status === 'paid';
    $toPay = $booking->awaitingPayment();
    $receiptIn = $booking->hasReceipt();
    // Progress: submitted → paid (receipt uploaded) → payment checked and confirmed → visit.
    $timeline = [
        ['label' => 'Request submitted', 'desc' => $booking->created_at->toMalaysia()->format('d M Y, H:i') . ' (Malaysia time)', 'done' => true],
        ['label' => 'Pay and upload your receipt', 'desc' => $booking->payableAmount() > 0 ? 'Bank transfer or DuitNow QR, then upload proof of payment' : 'Our team confirms the price and sends you the amount to pay', 'done' => $paid || $receiptIn],
        ['label' => 'Payment checked, booking confirmed', 'desc' => 'Usually within 1–2 business days of your upload', 'done' => in_array($status, ['confirmed', 'checked_in', 'completed']) && ($paid || $booking->payableAmount() == 0)],
        ['label' => 'Your visit', 'desc' => $booking->check_in_date->format('d M Y'), 'done' => in_array($status, ['checked_in', 'completed'])],
    ];
    $current = collect($timeline)->search(fn($s) => ! $s['done']);
@endphp

@section('content')

<x-page-header :overlap="true" title="{{ $status === 'cancelled' ? 'Booking cancelled' : 'Booking request received' }}"
               lead="Thank you, {{ Str::before($booking->contact_name, ' ') }}. Keep your reference handy — you'll need it to track or ask about this booking.">
    <div class="w-16 h-16 bg-white/10 ring-1 ring-white/20 rounded-full flex items-center justify-center mx-auto mb-5 animate-fade-up">
        <x-icon name="check" class="w-8 h-8 text-earth-300" />
    </div>
</x-page-header>

<div class="max-w-3xl mx-auto px-5 sm:px-6 lg:px-8 -mt-28 sm:-mt-32 pb-20 relative space-y-6">

    {{-- Reference --}}
    <div class="panel p-6 sm:p-7"
         x-data="{ copied: false, copy() { navigator.clipboard?.writeText(@js($booking->booking_ref)).then(() => { this.copied = true; setTimeout(() => this.copied = false, 2000) }) } }">
        <div class="flex flex-col sm:flex-row sm:items-center gap-5 justify-between">
            <div class="min-w-0">
                <div class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Booking reference</div>
                <div class="text-3xl sm:text-4xl font-bold font-mono text-gray-900 mt-1 tracking-tight break-all">{{ $booking->booking_ref }}</div>
            </div>
            <div class="flex items-center gap-3 shrink-0">
                <span class="status-{{ $status }} text-sm px-3 py-1">{{ ucfirst($status) }}</span>
                <button type="button" @click="copy()" x-cloak class="btn-secondary py-2 px-4 text-sm">
                    <x-icon name="copy" class="w-4 h-4" x-show="!copied" />
                    <x-icon name="check" class="w-4 h-4" x-show="copied" />
                    <span x-text="copied ? 'Copied' : 'Copy'"></span>
                </button>
            </div>
        </div>
        @if($toPay)
        <p class="mt-4 text-sm text-forest-900 bg-forest-50 ring-1 ring-forest-200 rounded-lg px-4 py-3 flex gap-2">
            <x-icon name="information" class="w-5 h-5 text-forest-700" />
            <span>Use this reference as the <strong>transfer description</strong> when you pay, so we can match your payment to your booking.</span>
        </p>
        @endif
    </div>

    {{-- Payment --}}
    @if($toPay)
        @if($receiptIn && ! $booking->receipt_checked_at)
        <div class="panel p-6 sm:p-7 flex gap-3">
            <x-icon name="check-circle" class="w-6 h-6 text-forest-700" />
            <div>
                <h2 class="font-sans font-semibold text-gray-900">We have your payment receipt</h2>
                <p class="text-sm text-gray-600 mt-1">Received {{ $booking->receipt_uploaded_at?->toMalaysia()->format('d M Y, H:i') }} (Malaysia time). We will check it and confirm shortly.
                    <a href="{{ route('booking.payment', ['ref' => $booking->booking_ref]) }}" class="text-forest-700 underline">Upload a different file</a></p>
            </div>
        </div>
        @else
        @include('partials.payment.how-to-pay')
        @endif
    @endif

    {{-- Progress --}}
    @if($status !== 'cancelled')
    <div class="panel p-6 sm:p-7">
        <h2 class="font-sans font-semibold text-gray-900 mb-5">What happens next</h2>
        <ol class="relative">
            @foreach($timeline as $i => $s)
            <li class="flex gap-4 {{ $loop->last ? '' : 'pb-6' }} relative">
                @unless($loop->last)
                <span class="absolute left-[15px] top-8 bottom-0 w-px {{ $s['done'] ? 'bg-forest-300' : 'bg-gray-200' }}" aria-hidden="true"></span>
                @endunless
                <span class="w-8 h-8 rounded-full flex items-center justify-center shrink-0 text-sm font-semibold
                    {{ $s['done'] ? 'bg-forest-600 text-white' : ($i === $current ? 'bg-white text-forest-700 ring-2 ring-forest-600' : 'bg-gray-100 text-gray-500') }}">
                    @if($s['done']) <x-icon name="check" class="w-4 h-4" /> @else {{ $i + 1 }} @endif
                </span>
                <div class="pt-1">
                    <div class="font-medium {{ $s['done'] || $i === $current ? 'text-gray-900' : 'text-gray-500' }}">
                        {{ $s['label'] }}
                        @if($i === $current)<span class="badge bg-forest-50 text-forest-700 ml-1.5">Current</span>@endif
                    </div>
                    <div class="text-sm text-gray-500 mt-0.5">{{ $s['desc'] }}</div>
                </div>
            </li>
            @endforeach
        </ol>
        <p class="text-sm text-gray-600 mt-6 pt-5 border-t border-gray-100 flex gap-2">
            <x-icon name="mail" class="w-5 h-5 text-forest-600" />
            <span>{{ $toPay ? 'We have emailed these payment details to' : 'We\'ll email updates about this booking to' }} <strong class="font-semibold text-gray-900">{{ $booking->contact_email }}</strong>{{ $toPay ? ', and we\'ll email you again once your payment is confirmed' : '' }}.</span>
        </p>
    </div>
    @endif

    {{-- Details --}}
    <div class="panel overflow-hidden">
        <div class="px-6 sm:px-7 py-4 border-b border-gray-100">
            <h2 class="font-sans font-semibold text-gray-900">Booking details</h2>
        </div>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-5 p-6 sm:p-7">
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Conservation area</dt>
                <dd class="font-semibold text-gray-900 mt-1">{{ $booking->conservationArea->short_name }}</dd>
            </div>
            @if($booking->package)
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Package</dt>
                <dd class="font-semibold text-gray-900 mt-1">{{ $booking->package->name }}</dd>
            </div>
            @endif
            @if($booking->accommodationType)
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Accommodation</dt>
                <dd class="font-semibold text-gray-900 mt-1">{{ $booking->accommodationType->name }}</dd>
            </div>
            @endif
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Check-in</dt>
                <dd class="font-semibold text-gray-900 mt-1">{{ $booking->check_in_date->format('D, d M Y') }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Check-out</dt>
                <dd class="font-semibold text-gray-900 mt-1">{{ $booking->check_out_date->format('D, d M Y') }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Guests</dt>
                <dd class="font-semibold text-gray-900 mt-1">{{ $booking->num_adults }} adult(s){{ $booking->num_children > 0 ? ', ' . $booking->num_children . ' child(ren)' : '' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-gray-500 uppercase tracking-wide">Lead booker</dt>
                <dd class="font-semibold text-gray-900 mt-1">{{ $booking->contact_name }}</dd>
                <dd class="text-gray-500 text-sm">{{ $booking->contact_email }}</dd>
            </div>
        </dl>

        @if($booking->special_requests)
        <div class="mx-6 sm:mx-7 mb-6 bg-gray-50 rounded-xl p-4">
            <div class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">Special requests</div>
            <div class="text-gray-700 text-sm">{{ $booking->special_requests }}</div>
        </div>
        @endif

        <div class="bg-gray-50 px-6 sm:px-7 py-5 space-y-2 border-t border-gray-100">
            @include('bookings.price-summary', ['totalLabel' => $toPay ? 'Amount to pay' : 'Total amount', 'totalClass' => 'flex justify-between font-bold text-lg text-gray-900 pt-2 border-t border-gray-200'])
        </div>
    </div>

    <div class="flex flex-col sm:flex-row gap-3">
        <a href="{{ route('booking.track', ['ref' => $booking->booking_ref]) }}" class="btn-primary flex-1 justify-center">
            <x-icon name="search" class="w-4 h-4" /> Track this booking
        </a>
        <a href="{{ route('home') }}" class="btn-secondary flex-1 justify-center">Back to home</a>
    </div>
</div>

@endsection
