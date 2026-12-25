@extends('layouts.app')

@section('title', 'Upload Payment Receipt — Borneo Refugia Adventure')
@section('meta_description', 'Paid for your booking by bank transfer or DuitNow QR? Upload your proof of payment here so our team can confirm your booking.')

@php
    $confirmed = $booking && \App\Http\Controllers\PaymentReceiptController::alreadyConfirmed($booking);
    $cancelled = $booking && $booking->status === 'cancelled';
    $canUpload = $booking && ! $confirmed && ! $cancelled;
    $maxMb = (int) round(config('payment.receipt_max_kb', 5120) / 1024);
@endphp

@section('content')

<x-page-header photo eyebrow="Payment" title="Upload payment receipt" :overlap="true"
               lead="Paid by bank transfer or DuitNow QR? Upload your proof of payment and we will confirm your booking." />

<div class="bg-canvas pb-20 min-h-[40vh]">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 -mt-16 relative space-y-6">

        {{-- Find the booking --}}
        @unless($canUpload)
        <div class="panel shadow-lift p-5 sm:p-6">
            <form method="GET" action="{{ route('booking.payment') }}">
                <label for="pay-ref" class="form-label">Booking reference</label>
                <div class="flex flex-col sm:flex-row gap-3">
                    <input id="pay-ref" type="text" name="ref" value="{{ old('ref', $ref) }}" required maxlength="40"
                           class="form-input py-3 font-mono uppercase tracking-wide flex-1" placeholder="e.g. DVCA20261214A1B2C3"
                           autocomplete="off" autocapitalize="characters" spellcheck="false"
                           @error('ref') aria-invalid="true" aria-describedby="pay-ref-error" @enderror>
                    <button type="submit" class="btn-primary justify-center py-3 px-6"><x-icon name="search" class="w-5 h-5" /> Find booking</button>
                </div>
                <p class="form-hint">Your reference is on your booking confirmation page and in our email.</p>
                @error('ref')<p id="pay-ref-error" class="form-error" role="alert">{{ $message }}</p>@enderror
                @if($notFound && ! $errors->has('ref'))
                <p class="form-error" role="alert">We could not find a booking with this reference. Please check it against your confirmation email.</p>
                @endif
                @if($cancelled)
                <p class="form-error" role="alert">This booking has been cancelled, so no payment can be made for it. Please contact us if you think this is a mistake.</p>
                @endif
            </form>
        </div>
        @endunless

        @if($booking && ! $cancelled && in_array('payment', config('area_terms.policies.' . $booking->conservationArea?->code, []), true))
        <div class="panel p-6">
            @include('partials.terms.policy-list', ['key' => 'payment'])
        </div>
        @endif

        @if($booking && ! $cancelled)
        {{-- What the guest is paying for (no contact details) --}}
        <div class="panel overflow-hidden">
            <div class="px-6 py-4 bg-forest-900 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="text-forest-300 text-xs uppercase tracking-wider">Booking reference</div>
                    <div class="text-white text-xl font-bold font-mono tracking-wide">{{ $booking->booking_ref }}</div>
                </div>
                <span class="status-{{ $booking->status }} text-sm px-3 py-1">{{ $booking->statusLabel() }}</span>
            </div>
            <dl class="grid grid-cols-2 gap-x-6 gap-y-4 p-6 text-sm">
                <div><dt class="text-xs text-gray-500 uppercase tracking-wide">Name</dt><dd class="font-semibold text-gray-900 mt-0.5">{{ $booking->maskedName() }}</dd></div>
                <div><dt class="text-xs text-gray-500 uppercase tracking-wide">Conservation area</dt><dd class="font-semibold text-gray-900 mt-0.5">{{ $booking->conservationArea?->short_name ?? $booking->conservationArea?->name }}</dd></div>
                <div><dt class="text-xs text-gray-500 uppercase tracking-wide">Booked</dt><dd class="font-semibold text-gray-900 mt-0.5">{{ $booking->itemLabel() }}</dd></div>
                <div><dt class="text-xs text-gray-500 uppercase tracking-wide">Dates</dt><dd class="font-semibold text-gray-900 mt-0.5">{{ $booking->check_in_date->format('d M Y') }}@unless($booking->check_in_date->isSameDay($booking->check_out_date)) – {{ $booking->check_out_date->format('d M Y') }}@endunless</dd></div>
                <div><dt class="text-xs text-gray-500 uppercase tracking-wide">Guests</dt><dd class="font-semibold text-gray-900 mt-0.5">{{ $booking->num_adults }} {{ Str::plural('adult', $booking->num_adults) }}@if($booking->num_children), {{ $booking->num_children }} {{ Str::plural('child', $booking->num_children) }}@endif</dd></div>
                <div><dt class="text-xs text-gray-500 uppercase tracking-wide">Amount</dt><dd class="font-bold text-forest-800 text-base mt-0.5">{{ $booking->payableAmount() > 0 ? \App\Support\Money::rm($booking->payableAmount()) : 'To be confirmed' }}</dd></div>
            </dl>
        </div>
        @endif

        @if($confirmed)
        <div class="panel p-6 sm:p-7 flex gap-3" role="status">
            <x-icon name="check-circle" class="w-7 h-7 text-forest-700" />
            <div>
                <h2 class="font-sans font-semibold text-gray-900 text-lg">Your payment is already confirmed</h2>
                <p class="text-sm text-gray-600 mt-1">There is nothing more to upload for this booking. We look forward to welcoming you.</p>
            </div>
        </div>
        @endif

        @if($canUpload)
        @php($payFirst = $booking->awaitingPayment() && ! $booking->hasReceipt())
        {{-- Step 1: how to pay, shown first so the guest can pay straight away --}}
        @if($payFirst)
        <div>
            <h2 class="font-sans font-semibold text-gray-900 mb-3 px-1"><span class="text-earth-700">Step 1 ·</span> Make your payment</h2>
            @include('partials.payment.how-to-pay', ['showUpload' => false])
        </div>
        @endif

        {{-- Step 2: upload --}}
        <div class="panel shadow-lift p-5 sm:p-6">
            <h2 class="font-sans font-semibold text-gray-900 mb-4">@if($payFirst)<span class="text-earth-700">Step 2 ·</span> Upload your receipt @else Your receipt @endif</h2>

            @if($booking->hasReceipt())
            <p class="mb-4 text-sm text-amber-900 bg-amber-50 ring-1 ring-amber-200 rounded-lg p-3 flex gap-2" role="note">
                <x-icon name="exclamation" class="w-5 h-5 text-amber-600" />
                <span>We already have a receipt for this booking (uploaded {{ $booking->receipt_uploaded_at?->toMalaysia()->format('d M Y, H:i') }}, Malaysia time). Uploading a new file will <strong>replace</strong> it.</span>
            </p>
            @endif
            @if($booking->payableAmount() <= 0)
            <p class="mb-4 text-sm text-gray-700 bg-sand-50 ring-1 ring-sand-200 rounded-lg p-3">Our team has not set the amount for this booking yet. We will email you the amount to pay; upload your receipt once you have paid.</p>
            @endif

            @include('partials.payment.upload-form')
        </div>

        @endif

        @unless($booking)
        <p class="text-sm text-gray-600 px-1">Don't have a reference yet? <a href="{{ route('booking.create') }}" class="text-forest-700 underline">Make a booking</a> first. Lost your reference? <a href="{{ route('booking.track') }}" class="text-forest-700 underline">Track your booking</a> with your email address, or <a href="{{ route('contact') }}" class="text-forest-700 underline">contact us</a>.</p>
        @endunless
    </div>
</div>

@endsection
