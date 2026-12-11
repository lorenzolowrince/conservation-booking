@extends('layouts.app')

@section('title', 'Contact — Yayasan Sabah Conservation')
@section('meta_description', "Contact Yayasan Sabah's Conservation Division by phone or email about visits, bookings and conservation programmes in Sabah, Borneo.")

@php
    $phone = '+60 87-870 000';
    $email = 'conservation@yayasansabah.org';
    $contacts = [
        ['icon' => 'phone', 'label' => 'Phone', 'value' => $phone, 'href' => 'tel:'.preg_replace('/[^+\d]/', '', $phone)],
        ['icon' => 'mail', 'label' => 'Email', 'value' => $email, 'href' => 'mailto:'.$email],
        ['icon' => 'location', 'label' => 'Address', 'value' => 'Wisma Yayasan Sabah, Kota Kinabalu, Sabah, Malaysia', 'href' => null],
    ];
@endphp

@section('content')

<header class="relative overflow-hidden bg-forest-950 pt-28 pb-14 md:pb-16">
    <div class="absolute -top-32 right-0 w-[28rem] h-[28rem] bg-forest-600/20 rounded-full blur-3xl pointer-events-none" aria-hidden="true"></div>
    <div class="relative max-w-3xl mx-auto px-4 text-center">
        <h1 class="text-[clamp(2rem,1.4rem+2.8vw,3rem)] leading-tight font-display font-bold text-white">Contact Us</h1>
        <p class="text-forest-100/80 mt-3 text-base sm:text-lg">Get in touch with Yayasan Sabah's Conservation Division.</p>
    </div>
</header>

<div class="bg-canvas">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-10 md:py-16 grid grid-cols-1 md:grid-cols-5 gap-6 md:gap-8">

        <section class="md:col-span-3 panel p-5 sm:p-7" aria-labelledby="get-in-touch">
            <h2 id="get-in-touch" class="text-2xl font-display font-bold text-gray-900">Get in touch</h2>
            <p class="text-gray-600 text-sm mt-1">Reach the Conservation Division team by phone or email.</p>

            <ul class="mt-6 divide-y divide-gray-100">
                @foreach($contacts as $c)
                <li>
                    @if($c['href'])
                        <a href="{{ $c['href'] }}" class="group flex items-center gap-4 py-4 -mx-2 px-2 rounded-xl hover:bg-forest-50/60 transition-colors">
                    @else
                        <div class="flex items-center gap-4 py-4">
                    @endif
                        <span class="w-11 h-11 bg-forest-50 ring-1 ring-forest-100 rounded-xl flex items-center justify-center shrink-0 text-forest-700">
                            <x-icon :name="$c['icon']" class="w-5 h-5" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $c['label'] }}</span>
                            <span class="block text-gray-900 font-medium break-words">{{ $c['value'] }}</span>
                        </span>
                    @if($c['href'])
                            <x-icon name="chevron-right" class="w-4 h-4 text-gray-400 group-hover:text-forest-700 shrink-0" />
                        </a>
                    @else
                        </div>
                    @endif
                </li>
                @endforeach
            </ul>
        </section>

        <aside class="md:col-span-2 space-y-5">
            <div class="rounded-2xl bg-forest-900 text-white p-6 sm:p-7 relative overflow-hidden">
                <div class="absolute -right-16 -top-16 w-48 h-48 bg-forest-700/40 rounded-full blur-2xl pointer-events-none" aria-hidden="true"></div>
                <h2 class="relative text-xl font-display font-bold">Send us an email</h2>
                <p class="relative text-forest-100/80 text-sm mt-2">Tell us your preferred dates, group size and the area you're interested in.</p>
                <a href="mailto:{{ $email }}?subject={{ rawurlencode('Enquiry from the booking website') }}" class="relative btn-earth w-full justify-center mt-5">
                    <x-icon name="mail" class="w-5 h-5" /> Email the team
                </a>
            </div>

            <div class="rounded-2xl bg-white ring-1 ring-forest-200 p-6">
                <h2 class="font-sans font-semibold text-forest-900">Already booked?</h2>
                <p class="text-gray-600 text-sm mt-1.5">Check your booking's status with the reference from your confirmation, or quote it when you email us.</p>
                <a href="{{ route('booking.track') }}" class="btn-secondary w-full justify-center mt-4">
                    <x-icon name="search" class="w-4 h-4" /> Track a booking
                </a>
            </div>
        </aside>
    </div>
</div>

@endsection
