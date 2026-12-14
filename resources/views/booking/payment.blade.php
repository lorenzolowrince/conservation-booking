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

<x-page-header eyebrow="Payment" title="Upload payment receipt" :overlap="true"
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

        @if($booking && ! $cancelled)
        {{-- What the guest is paying for (no contact details) --}}
        <div class="panel overflow-hidden">
            <div class="px-6 py-4 bg-forest-900 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="text-forest-300 text-xs uppercase tracking-wider">Booking reference</div>
                    <div class="text-white text-xl font-bold font-mono tracking-wide">{{ $booking->booking_ref }}</div>
                </div>
                <span class="status-{{ $booking->status }} text-sm px-3 py-1">{{ ucfirst($booking->status) }}</span>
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
        {{-- Upload --}}
        <div class="panel shadow-lift p-5 sm:p-6">
            <h2 class="font-sans font-semibold text-gray-900 mb-4">Your receipt</h2>

            @if($booking->hasReceipt())
            <p class="mb-4 text-sm text-amber-900 bg-amber-50 ring-1 ring-amber-200 rounded-lg p-3 flex gap-2" role="note">
                <x-icon name="exclamation" class="w-5 h-5 text-amber-600" />
                <span>We already have a receipt for this booking (uploaded {{ $booking->receipt_uploaded_at?->format('d M Y, H:i') }}). Uploading a new file will <strong>replace</strong> it.</span>
            </p>
            @endif
            @if($booking->payableAmount() <= 0)
            <p class="mb-4 text-sm text-gray-700 bg-sand-50 ring-1 ring-sand-200 rounded-lg p-3">Our team has not set the amount for this booking yet. We will email you the amount to pay; upload your receipt once you have paid.</p>
            @endif

            <form method="POST" action="{{ route('booking.payment.upload') }}" enctype="multipart/form-data"
                  x-data="{ name: '', tooBig: false, sending: false, max: {{ (int) config('payment.receipt_max_kb', 5120) * 1024 }},
                            pick(e) { const f = e.target.files[0]; this.name = f ? f.name : ''; this.tooBig = !!f && f.size > this.max } }"
                  @submit="if (tooBig) { $event.preventDefault() } else { sending = true }">
                @csrf
                <div class="mb-4">
                    <label for="up-ref" class="form-label">Booking reference</label>
                    <div class="flex items-center gap-3">
                        <input id="up-ref" type="text" name="ref" value="{{ $booking->booking_ref }}" readonly
                               class="form-input py-3 font-mono uppercase tracking-wide bg-gray-50 flex-1">
                        <a href="{{ route('booking.payment') }}" class="text-sm text-forest-700 underline shrink-0">Not this booking?</a>
                    </div>
                    @error('ref')<p class="form-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <label for="up-file" class="form-label">Proof of payment</label>
                <label for="up-file" class="flex flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed px-4 py-8 text-center cursor-pointer transition-colors
                              {{ $errors->has('receipt') ? 'border-red-300 bg-red-50/40' : 'border-gray-300 hover:border-forest-400 hover:bg-forest-50/40' }}">
                    <x-icon name="upload" class="w-8 h-8 text-forest-700" />
                    <span class="font-medium text-gray-900" x-text="name || 'Choose a file'">Choose a file</span>
                    <span class="text-xs text-gray-500">JPG, PNG or PDF, up to {{ $maxMb }} MB. A screenshot of your banking app is fine.</span>
                </label>
                <input id="up-file" type="file" name="receipt" required class="sr-only" @change="pick($event)"
                       accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                       @error('receipt') aria-invalid="true" aria-describedby="up-file-error" @enderror>
                <p x-show="tooBig" x-cloak class="form-error" role="alert">This file is larger than {{ $maxMb }} MB. Please choose a smaller file.</p>
                @error('receipt')<p id="up-file-error" class="form-error" role="alert">{{ $message }}</p>@enderror

                <button type="submit" class="btn-earth w-full justify-center py-3.5 mt-5 text-base" :disabled="sending" :class="sending && 'opacity-70'">
                    <x-icon name="upload" class="w-5 h-5" /> <span x-text="sending ? 'Uploading…' : 'Upload receipt'">Upload receipt</span>
                </button>
            </form>
        </div>

        @if($booking->awaitingPayment())
        <div>
            <h2 class="font-sans font-semibold text-gray-900 mb-3 px-1">Not paid yet?</h2>
            @include('partials.payment.how-to-pay', ['showUpload' => false])
        </div>
        @endif
        @endif

        @unless($booking)
        <p class="text-sm text-gray-600 px-1">Don't have a reference yet? <a href="{{ route('booking.create') }}" class="text-forest-700 underline">Make a booking</a> first. Lost your reference? <a href="{{ route('booking.track') }}" class="text-forest-700 underline">Track your booking</a> with your email address, or <a href="{{ route('contact') }}" class="text-forest-700 underline">contact us</a>.</p>
        @endunless
    </div>
</div>

@endsection
