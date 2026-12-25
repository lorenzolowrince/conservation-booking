@extends('layouts.app')

@section('title', 'Track Booking — Yayasan Sabah')

@section('content')

<x-page-header photo eyebrow="Your booking" title="Track your booking" lead="Enter your booking reference and the email address you booked with." :overlap="true" />

<div class="bg-canvas pb-16 min-h-[40vh]">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 -mt-16 relative">

        <div class="panel shadow-lift p-5 sm:p-6 mb-8">
            <form method="GET" action="{{ route('booking.track') }}">
                @if(session('info'))<p class="mb-4 text-sm text-forest-800 bg-forest-50 ring-1 ring-forest-200 rounded-lg p-3" role="status">{{ session('info') }}</p>@endif
                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label for="track-ref-input" class="form-label">Booking reference</label>
                        <input id="track-ref-input" type="text" name="ref" value="{{ request('ref') }}"
                               class="form-input py-3" placeholder="e.g. DVCA20261214A1B2C3"
                               autocomplete="off" autocapitalize="characters" spellcheck="false" required>
                    </div>
                    <div>
                        <label for="track-email-input" class="form-label">Email address</label>
                        <input id="track-email-input" type="email" name="email" value="{{ request('email') }}"
                               class="form-input py-3" autocomplete="email" required>
                    </div>
                </div>
                <button type="submit" class="btn-primary justify-center py-3 mt-3 w-full sm:w-auto">
                    <x-icon name="search" class="w-5 h-5" /> Track
                </button>
                <p class="form-hint">The reference is on your confirmation page and in your confirmation email, e.g. DVCA20261214A1B2C3. Use the email address you gave when booking.</p>
            </form>
        </div>

        @if(($searched ?? false) && !$booking)
        <div class="bg-red-50 border border-red-200 rounded-xl p-5 text-center text-red-700">
            <svg class="w-8 h-8 mx-auto mb-2 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <div class="font-semibold">Booking not found</div>
            <div class="text-sm text-red-600 mt-1">No booking matches that reference and email address. Please check both and try again.</div>
        </div>
        @endif

        @if($booking)
        <div class="bg-white rounded-2xl shadow-md border border-gray-200 overflow-hidden">
            <div class="bg-forest-800 px-6 py-4">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-forest-300 text-xs uppercase tracking-wider">Booking Reference</div>
                        <div class="text-white text-xl font-bold font-display">{{ $booking->booking_ref }}</div>
                    </div>
                    <span class="status-{{ $booking->status }} text-sm px-3 py-1">{{ $booking->statusLabel() }}</span>
                </div>
            </div>

            <div class="p-6 space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <div class="text-xs text-gray-500 uppercase tracking-wide mb-0.5">Area</div>
                        <div class="font-semibold text-gray-900">{{ $booking->conservationArea->short_name }}</div>
                    </div>
                    @if($booking->package)
                    <div>
                        <div class="text-xs text-gray-500 uppercase tracking-wide mb-0.5">Package</div>
                        <div class="font-semibold text-gray-900">{{ $booking->package->name }}</div>
                    </div>
                    @endif
                    <div>
                        <div class="text-xs text-gray-500 uppercase tracking-wide mb-0.5">Check-in</div>
                        <div class="font-semibold">{{ $booking->check_in_date->format('d M Y') }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-500 uppercase tracking-wide mb-0.5">Check-out</div>
                        <div class="font-semibold">{{ $booking->check_out_date->format('d M Y') }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-500 uppercase tracking-wide mb-0.5">Total Amount</div>
                        <div class="font-bold text-forest-700 text-lg">{{ \App\Support\Money::rm($booking->payableAmount()) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-500 uppercase tracking-wide mb-0.5">Payment</div>
                        <span class="badge {{ $booking->payment_status === 'paid' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' }}">
                            {{ ucfirst($booking->payment_status) }}
                        </span>
                    </div>
                </div>

                @if($booking->awaitingPayment() && $booking->hasReceipt())
                <div class="rounded-xl bg-sand-50 ring-1 ring-sand-200 p-4 flex flex-col sm:flex-row sm:items-center gap-3 justify-between">
                    <p class="text-sm text-gray-700">
                        @if($booking->receiptToCheck())
                            We have your payment receipt ({{ $booking->receipt_uploaded_at?->toMalaysia()->format('d M Y') }}) and will confirm it shortly.
                        @else
                            Paid by bank transfer or DuitNow QR? Upload your receipt so we can confirm your booking.
                        @endif
                    </p>
                    <a href="{{ route('booking.payment', ['ref' => $booking->booking_ref]) }}" class="btn-earth py-2 px-4 text-sm justify-center shrink-0">
                        <x-icon name="upload" class="w-4 h-4" /> {{ $booking->receiptToCheck() ? 'Replace receipt' : 'Upload receipt' }}
                    </a>
                </div>
                @endif

                {{-- Status timeline --}}
                <div class="mt-4 pt-4 border-t border-gray-100">
                    <div class="text-sm font-medium text-gray-700 mb-3">Booking Status</div>
                    <div class="flex items-center gap-0">
                        @foreach(['pending', 'confirmed', 'completed'] as $s)
                        @php
                            $statuses = ['pending', 'confirmed', 'completed'];
                            // Checked in sits between confirmed and completed; a no-show reads as cancelled.
                            $currentIdx = ['pending' => 0, 'confirmed' => 1, 'checked_in' => 1, 'completed' => 2][$booking->status] ?? -1;
                            $sIdx = array_search($s, $statuses);
                            $isCancelled = in_array($booking->status, ['cancelled', 'no_show'], true);
                            $isActive = $sIdx <= $currentIdx && ! $isCancelled;
                        @endphp
                        <div class="flex items-center flex-1 {{ !$loop->last ? '' : '' }}">
                            <div class="flex flex-col items-center flex-1">
                                <div class="w-8 h-8 rounded-full flex items-center justify-center text-sm font-bold
                                    {{ $isCancelled ? 'bg-gray-200 text-gray-500' : ($isActive ? 'bg-forest-600 text-white' : 'bg-gray-200 text-gray-500') }}">
                                    @if($isCancelled && $s === 'pending')
                                        ✕
                                    @else
                                        {{ $sIdx + 1 }}
                                    @endif
                                </div>
                                <div class="text-xs mt-1 capitalize {{ $isActive && !$isCancelled ? 'text-forest-700 font-semibold' : 'text-gray-500' }}">
                                    {{ $s }}
                                </div>
                            </div>
                            @if(!$loop->last)
                            <div class="flex-1 h-0.5 mb-5 {{ $sIdx < ($currentIdx ?? -1) && !$isCancelled ? 'bg-forest-500' : 'bg-gray-200' }}"></div>
                            @endif
                        </div>
                        @endforeach
                        @if($booking->status === 'cancelled')
                        <div class="ml-2 text-red-500 text-xs font-semibold">CANCELLED</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- Not paid yet: how to pay, then the receipt upload, right here --}}
        @if($booking->awaitingPayment() && ! $booking->hasReceipt())
        <div class="mt-8">
            <h2 class="font-sans font-semibold text-gray-900 mb-3 px-1"><span class="text-earth-700">Step 1 ·</span> Make your payment</h2>
            @include('partials.payment.how-to-pay', ['showUpload' => false])
        </div>
        <div class="panel shadow-lift p-5 sm:p-6 mt-6">
            <h2 class="font-sans font-semibold text-gray-900 mb-4"><span class="text-earth-700">Step 2 ·</span> Upload your receipt</h2>
            @include('partials.payment.upload-form', ['changeLink' => false])
        </div>
        @endif
        @endif

    </div>
</div>

@endsection
