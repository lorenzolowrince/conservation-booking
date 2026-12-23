{{--
    Shown in place of the booking form while pre-launch mode is on
    (App\Services\PreLaunch, App\Http\Middleware\EnsureBookingOpen).
--}}
@extends('layouts.app')

@section('title', 'Online Booking Opens Soon')
@section('hide_prelaunch_banner', '1')

@push('styles')
    <meta name="robots" content="noindex">
@endpush

@php
    $c = config('site.contact');
    $tel = fn (string $n) => 'tel:' . preg_replace('/[^+\d]/', '', $n);
@endphp

@section('content')

<x-page-header eyebrow="Coming soon" title="Online booking opens soon" :overlap="true" :lead="$message" />

<div class="bg-canvas">
    <div class="container-page -mt-24 sm:-mt-28 pb-16 sm:pb-24 relative grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">

        <section class="lg:col-span-8 bg-white rounded-3xl shadow-lift ring-1 ring-gray-900/5 p-5 sm:p-8" aria-labelledby="book-now-h">
            <h2 id="book-now-h" class="font-display font-semibold text-gray-900 text-xl">Book with our reservations team</h2>
            <p class="text-gray-600 mt-2">Our team can check availability, give you a price and make your booking now.</p>

            <ul class="mt-6 grid grid-cols-1 sm:grid-cols-3 gap-3">
                <li>
                    <a href="{{ $tel($c['phone']) }}" class="flex flex-col gap-1 h-full rounded-2xl ring-1 ring-gray-200 hover:ring-forest-400 hover:bg-forest-50 p-4 transition">
                        <x-icon name="phone" class="w-5 h-5 text-forest-700" />
                        <span class="text-xs uppercase tracking-wide text-gray-500 mt-1">Call</span>
                        <span class="font-semibold text-gray-900">{{ $c['phone'] }}</span>
                    </a>
                </li>
                <li>
                    <a href="https://wa.me/{{ preg_replace('/\D/', '', $c['whatsapp']) }}" class="flex flex-col gap-1 h-full rounded-2xl ring-1 ring-gray-200 hover:ring-forest-400 hover:bg-forest-50 p-4 transition">
                        <x-icon name="chat" class="w-5 h-5 text-forest-700" />
                        <span class="text-xs uppercase tracking-wide text-gray-500 mt-1">WhatsApp</span>
                        <span class="font-semibold text-gray-900">{{ $c['whatsapp'] }}</span>
                    </a>
                </li>
                <li>
                    <a href="mailto:{{ $c['email'] }}" class="flex flex-col gap-1 h-full rounded-2xl ring-1 ring-gray-200 hover:ring-forest-400 hover:bg-forest-50 p-4 transition">
                        <x-icon name="mail" class="w-5 h-5 text-forest-700" />
                        <span class="text-xs uppercase tracking-wide text-gray-500 mt-1">Email</span>
                        <span class="font-semibold text-gray-900 break-all">{{ $c['email'] }}</span>
                    </a>
                </li>
            </ul>

            @if(! empty($c['reservations']))
            <h3 class="font-semibold text-gray-900 mt-8">Reservation lines by area</h3>
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @foreach($c['reservations'] as $line)
                <li class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1 py-2.5">
                    <span class="text-gray-700">{{ $line['areas'] }}</span>
                    <a href="{{ $tel($line['phone']) }}" class="font-semibold text-forest-800 hover:underline">{{ $line['phone'] }}</a>
                </li>
                @endforeach
            </ul>
            @endif

            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('enquiry.create') }}" class="btn-primary">Send us an enquiry</a>
                <a href="{{ route('destinations.index') }}" class="btn-secondary">Explore destinations</a>
            </div>
        </section>

        <aside class="lg:col-span-4 bg-white rounded-3xl shadow-lift ring-1 ring-gray-900/5 p-5 sm:p-6" aria-labelledby="applied-h">
            <h2 id="applied-h" class="font-semibold text-gray-900">Already sent us a booking request?</h2>
            <p class="text-sm text-gray-600 mt-2">It is still with our team, and we will contact you about it.</p>
            <ul class="mt-4 space-y-2 text-sm">
                <li><a href="{{ route('booking.track') }}" class="inline-flex items-center gap-2 min-h-10 font-semibold text-forest-800 hover:underline"><x-icon name="search" class="w-4 h-4" />Track your booking</a></li>
                <li><a href="{{ route('booking.payment') }}" class="inline-flex items-center gap-2 min-h-10 font-semibold text-forest-800 hover:underline"><x-icon name="receipt" class="w-4 h-4" />Upload a payment receipt</a></li>
            </ul>
        </aside>
    </div>
</div>
@endsection
