@extends('layouts.app')

@section('title', 'Receipt Received — Borneo Refugia Adventure')
@push('styles')<meta name="robots" content="noindex">@endpush

@section('content')

<x-page-header eyebrow="Payment" title="Thank you" :overlap="true" lead="Your receipt has reached us.">
    <div class="w-16 h-16 bg-white/10 ring-1 ring-white/20 rounded-full flex items-center justify-center mx-auto mb-5 animate-fade-up">
        <x-icon name="check" class="w-8 h-8 text-earth-300" />
    </div>
</x-page-header>

<div class="max-w-xl mx-auto px-5 sm:px-6 -mt-24 pb-20 relative">
    <div class="panel p-7 text-center" role="status">
        <p class="text-lg text-gray-900 font-medium">Your payment proof has been received. We will check it and confirm shortly.</p>
        <div class="mt-5 text-xs font-semibold text-gray-500 uppercase tracking-wider">Booking reference</div>
        <div class="text-2xl font-bold font-mono text-gray-900 mt-1">{{ $ref }}</div>
        <p class="text-sm text-gray-600 mt-5">We will email you once your payment is confirmed, usually within 1–2 business days.</p>
        <div class="flex flex-col sm:flex-row gap-3 mt-7">
            <a href="{{ route('booking.track', ['ref' => $ref]) }}" class="btn-primary flex-1 justify-center"><x-icon name="search" class="w-4 h-4" /> Track this booking</a>
            <a href="{{ route('home') }}" class="btn-secondary flex-1 justify-center">Back to home</a>
        </div>
    </div>
</div>

@endsection
