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
                <h2 class="text-xl font-display font-semibold text-gray-900">Who can see it</h2>
                <p class="mt-2">Only authorised staff who need it to handle your booking, enquiry or complaint. Staff access is limited by role and by conservation area, and access to records is logged. We may share data with the conservation area teams and service providers involved in your visit, and with authorities where the law requires it.</p>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">How we protect and keep it</h2>
                <p class="mt-2">Your data is stored on secured servers. Uploaded receipts and complaint documents are kept in private storage and are never publicly accessible. We keep records for as long as needed for the purposes above and for our record-keeping and legal obligations.</p>
            </div>

            <div>
                <h2 class="text-xl font-display font-semibold text-gray-900">Website visit statistics and cookies</h2>
                <p class="mt-2">We count visits to this website to understand which pages are useful and how people find us. When you view a page, we record the page, the time, how long it was open, the website or campaign link that brought you here, the type of device, browser and operating system you use, and the country your IP address belongs to.</p>
                <ul class="mt-2 list-disc pl-5 space-y-1">
                    <li>We do not store your IP address, and we do not use cookies or store anything on your device for these statistics.</li>
                    <li>To count each visitor only once a day, we combine your IP address and browser details with a random code that changes every day, and keep only the result. The day's code is deleted when the day ends, so the result cannot be traced back to you or linked to another day.</li>
                    <li>We do not count visits from browsers that send a Global Privacy Control or Do Not Track signal.</li>
                    <li>When you send a booking request, we note with it how you found our website that day (for example a search engine, social media, another website or a campaign link). Your booking is not linked to the pages you viewed.</li>
                    <li>These statistics are seen only by authorised staff and are not shared with advertisers or other companies.</li>
                </ul>
                <p class="mt-2">The website also uses two cookies it needs to work: one keeps you signed in and remembers your session for up to two hours, and one protects forms against misuse. While your session lasts, our server keeps your IP address and browser details with it for security.</p>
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
