@extends('layouts.app')

@section('title', 'Complaint submitted — Borneo Refugia Adventure')

@push('styles')<meta name="robots" content="noindex">@endpush

@section('content')

<x-page-header eyebrow="Grievance / Complaints" title="Complaint submitted" :overlap="true" />

<div class="bg-canvas">
    <div class="container-page -mt-24 sm:-mt-28 pb-16 sm:pb-24 relative">
        <div class="max-w-2xl mx-auto bg-white rounded-3xl shadow-lift ring-1 ring-gray-900/5 p-6 sm:p-10 text-center">
            <span class="mx-auto w-14 h-14 rounded-full bg-forest-50 ring-1 ring-forest-200 text-forest-700 flex items-center justify-center">
                <x-icon name="check" class="w-7 h-7" />
            </span>
            <p class="mt-5 text-gray-700 leading-relaxed">
                Thank you for contacting us. Your complaint has been successfully submitted and registered. Our team will review your submission and take the necessary action.
            </p>
            @if($submitted['reference'])
                <p class="mt-6 text-sm text-gray-600">Your complaint reference number</p>
                <p class="font-display font-semibold text-2xl sm:text-3xl text-gray-900 tracking-wide select-all">{{ $submitted['reference'] }}</p>
                <p class="mt-5 text-gray-700 leading-relaxed">
                    Please retain your complaint reference number for future enquiries.
                    We've also sent it to <span class="font-semibold break-all">{{ $submitted['email'] }}</span>; if the email isn't in your inbox, please check your spam folder.
                </p>
            @else
                <p class="mt-5 text-gray-700 leading-relaxed">Please retain your complaint reference number for future enquiries.</p>
            @endif

            <div class="mt-8 flex flex-col sm:flex-row gap-3 justify-center">
                <a href="{{ route('home') }}" class="btn-primary justify-center">Back to home <x-icon name="arrow-right" class="w-4 h-4" /></a>
                <a href="{{ route('contact') }}" class="btn-secondary justify-center">Contact us</a>
            </div>
        </div>
    </div>
</div>

@endsection
