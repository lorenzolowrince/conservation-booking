@extends('layouts.app')

@section('title', 'Privacy Notice — Borneo Refugia Adventure')
@section('meta_description', 'How Borneo Refugia Adventure collects, uses and protects the personal data you give us when you book, make an enquiry or submit a complaint.')

@php
    $company = config('site.company');
    $c = config('site.contact');
@endphp

@section('content')

<x-page-header eyebrow="{{ $company['name'] }}" title="Privacy Notice"
    lead="How we collect, use and protect the personal data you give us, in line with Malaysia's Personal Data Protection Act 2010." />

<section class="section bg-canvas">
    <div class="container-page max-w-3xl">
        <div class="bg-white rounded-3xl ring-1 ring-gray-900/5 shadow-soft p-6 sm:p-10 space-y-8 text-gray-700 leading-relaxed">
            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">Who we are</h2>
                <p class="mt-2">{{ $company['name'] }} ({{ $company['short'] }}), a wholly-owned company of Yayasan Sabah, operates this website and the bookings, enquiries and complaints made through it.</p>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">The personal data we collect</h2>
                <ul class="mt-2 list-disc pl-5 space-y-1">
                    <li>Your name, email address, contact number and nationality or country of residence.</li>
                    <li>Booking details: dates, visitors, room and package choices, payment records and receipts you upload.</li>
                    <li>What you tell us in an enquiry or a complaint, and any documents or photos you attach.</li>
                </ul>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">How we use it</h2>
                <ul class="mt-2 list-disc pl-5 space-y-1">
                    <li>To process and manage your booking, payment and visit.</li>
                    <li>To reply to your enquiries.</li>
                    <li>To register, investigate and resolve complaints, and to tell you the outcome.</li>
                    <li>To improve our services and meet our legal and regulatory obligations.</li>
                </ul>
                <p class="mt-2">We do not sell your personal data or use it for marketing without your consent.</p>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">Website visitor statistics</h2>
                <p class="mt-2">We count visits to this website to see how it is used, for example which pages are read most and which countries visitors come from. We do not use advertising cookies, and we do not share these statistics with advertisers.</p>
                <ul class="mt-2 list-disc pl-5 space-y-1">
                    <li>Your full IP address is never stored. It is used once to find your country, then discarded.</li>
                    <li>We record the page, how you reached it (for example a search engine or a link), and your browser, operating system and type of device. We never record what you type into forms.</li>
                    <li>If you choose <strong>Allow</strong> in the notice at the bottom of the page, your browser keeps a random ID so we can tell first visits from return visits. If you choose <strong>No thanks</strong>, or your browser sends a Do Not Track or Global Privacy Control signal, no ID is kept and each day's visits are counted separately.</li>
                    <li>Detailed visit records are deleted after 13 months; only daily totals are kept after that.</li>
                </ul>
                @if(\App\Analytics\Analytics::shouldTrackOwnSite())
                <p class="mt-3"><button type="button" x-on:click="$dispatch('analytics-consent')" class="text-forest-700 font-medium underline underline-offset-2 hover:text-forest-800">Change my choice</button></p>
                @endif
                <p class="mt-3 text-sm text-gray-500">Country information: <a href="https://db-ip.com" class="underline underline-offset-2" rel="noopener">IP data by DB-IP</a>, licensed under CC BY 4.0.</p>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">Who can see it</h2>
                <p class="mt-2">Only authorised staff who need it to handle your booking, enquiry or complaint. Staff access is limited by role and by conservation area, and access to records is logged. We may share data with the conservation area teams and service providers involved in your visit, and with authorities where the law requires it.</p>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">How we protect and keep it</h2>
                <p class="mt-2">Your data is stored on secured servers. Uploaded receipts and complaint documents are kept in private storage and are never publicly accessible. We keep records for as long as needed for the purposes above and for our record-keeping and legal obligations.</p>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">Your rights</h2>
                <p class="mt-2">You may ask to access or correct your personal data, or ask us to limit how we use it, by contacting us below. We may need to verify your identity first.</p>
            </div>

            <div class="pt-6 border-t border-gray-100">
                <h2 class="text-xl font-display font-semibold text-gray-900">Contact us</h2>
                <ul class="mt-2 space-y-1">
                    <li><a href="mailto:{{ $c['email'] }}" class="text-forest-700 font-medium hover:underline break-all">{{ $c['email'] }}</a></li>
                    <li>{{ $c['phone'] }}</li>
                    <li>{{ $c['address'] }}</li>
                </ul>
            </div>
        </div>
    </div>
</section>

@endsection
