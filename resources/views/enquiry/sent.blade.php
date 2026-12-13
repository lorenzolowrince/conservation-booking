@extends('layouts.app')

@section('title', 'Enquiry sent — Borneo Refugia Adventure')

@push('styles')<meta name="robots" content="noindex">@endpush

@section('content')

<x-page-header eyebrow="Plan Your Journey" title="Thank you, we have your enquiry" :overlap="true" />

<div class="bg-canvas">
    <div class="container-page -mt-24 sm:-mt-28 pb-16 sm:pb-24 relative">
        <div class="max-w-2xl mx-auto bg-white rounded-3xl shadow-lift ring-1 ring-gray-900/5 p-6 sm:p-10 text-center">
            <span class="mx-auto w-14 h-14 rounded-full bg-forest-50 ring-1 ring-forest-200 text-forest-700 flex items-center justify-center">
                <x-icon name="check" class="w-7 h-7" />
            </span>
            @if($sent['reference'])
                <p class="mt-5 text-sm text-gray-600">Your reference</p>
                <p class="font-display font-semibold text-2xl text-gray-900 tracking-wide">{{ $sent['reference'] }}</p>
                <p class="mt-5 text-gray-700 leading-relaxed">
                    Our team will reply to <span class="font-semibold break-all">{{ $sent['email'] }}</span> as soon as possible. We've also sent you an email confirming your enquiry; if it isn't in your inbox, please check your spam folder.
                </p>
            @else
                <p class="mt-5 text-gray-700 leading-relaxed">Our team will reply by email as soon as possible.</p>
            @endif

            <div class="mt-8 flex flex-col sm:flex-row gap-3 justify-center">
                <a href="{{ route('destinations.index') }}" class="btn-primary justify-center">Explore destinations <x-icon name="arrow-right" class="w-4 h-4" /></a>
                <a href="{{ route('home') }}" class="btn-secondary justify-center">Back to home</a>
            </div>
        </div>
    </div>
</div>

@endsection
