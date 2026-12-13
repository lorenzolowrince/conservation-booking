@extends('layouts.app')

@section('title', 'Contact — Borneo Refugia Adventure')
@section('meta_description', "Contact Borneo Refugia Adventure, a wholly-owned company of Yayasan Sabah, about journeys, bookings, transport and collaborations in Sabah, Borneo. Offices in Kota Kinabalu and Lahad Datu.")

@php
    $phone = config('site.contact.phone');
    $email = config('site.contact.email');
    $contacts = [
        ['icon' => 'phone', 'label' => 'Phone', 'value' => $phone, 'href' => 'tel:'.preg_replace('/[^+\d]/', '', $phone)],
        ['icon' => 'mail', 'label' => 'Email', 'value' => $email, 'href' => 'mailto:'.$email],
        ['icon' => 'location', 'label' => 'Address', 'value' => config('site.contact.address'), 'href' => null],
    ];
@endphp

@section('content')

<x-page-header eyebrow="Get in touch" title="Contact Us" lead="Questions about a journey, a booking, transport or a collaboration? Send us an enquiry or reach our team by phone or email." />

<div class="bg-canvas">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-10 md:py-16 grid grid-cols-1 md:grid-cols-5 gap-6 md:gap-8">

        <section class="md:col-span-3 panel p-5 sm:p-7" aria-labelledby="get-in-touch">
            <h2 id="get-in-touch" class="text-2xl font-display font-bold text-gray-900">Get in touch</h2>
            <p class="text-gray-600 text-sm mt-1">Reach our team by phone or email.</p>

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

            <h3 class="mt-6 pt-6 border-t border-gray-100 text-xs font-semibold uppercase tracking-wide text-gray-500">Our offices</h3>
            <ul class="mt-3 grid sm:grid-cols-2 gap-3">
                @foreach(config('site.company.offices') as $o)
                <li class="rounded-xl bg-forest-50/60 ring-1 ring-forest-100 p-4">
                    <span class="block text-xs font-semibold uppercase tracking-wide text-forest-700">{{ $o['label'] }}</span>
                    <span class="block text-gray-900 font-medium mt-0.5">{{ $o['city'] }}</span>
                </li>
                @endforeach
            </ul>
        </section>

        <aside class="md:col-span-2 space-y-5">
            <div class="rounded-2xl bg-forest-900 text-white p-6 sm:p-7 relative overflow-hidden">
                <div class="absolute -right-16 -top-16 w-48 h-48 bg-forest-700/40 rounded-full blur-2xl pointer-events-none" aria-hidden="true"></div>
                <h2 class="relative text-xl font-display font-bold">Make an Enquiry</h2>
                <p class="relative text-forest-100/80 text-sm mt-2">Tell us your preferred destination, dates and group size, and our team will reply by email.</p>
                <a href="{{ route('enquiry.create') }}" class="relative btn-earth w-full justify-center mt-5">
                    <x-icon name="calendar" class="w-5 h-5" /> Plan Your Journey
                </a>
                <a href="mailto:{{ $email }}?subject={{ rawurlencode('Enquiry from the website') }}" class="relative btn-on-dark w-full justify-center mt-3">
                    <x-icon name="mail" class="w-5 h-5" /> Or email the team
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
