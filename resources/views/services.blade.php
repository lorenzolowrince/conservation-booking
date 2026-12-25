@extends('layouts.app')

@section('title', 'Services & Capabilities — Borneo Refugia Adventure')
@section('meta_description', 'Inbound tour operations, eco-tourism management, conservation-related activities, research and educational collaboration, community-based tourism and transportation in Sabah.')

@php($company = config('site.company'))

@section('content')

<x-page-header photo to="var(--color-paper)" eyebrow="{{ $company['name'] }}" title="Services & Capabilities"
    lead="A conservation-driven company wholly owned by Yayasan Sabah, working with travellers, organisations, institutions and communities." />

@include('partials.brasb.services', ['servicesPage' => true])

{{-- Corporate background --}}
<section class="section bg-canvas" aria-labelledby="partners-heading">
    <div class="container-page grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-16 items-start">
        <div class="lg:col-span-7">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Working with us</p>
            <h2 id="partners-heading" class="section-title mt-4">For corporate &amp; institutional partners</h2>
            <div class="mt-5 space-y-4 text-gray-700 leading-relaxed max-w-2xl">
                <p>{{ $company['short'] }} was established in 2015 and is wholly owned by Yayasan Sabah, whose Conservation Division manages Danum Valley, Maliau Basin, Imbak Canyon and Sabah's other conservation areas.</p>
                <p>We organise programmes for corporate groups, schools and universities, and research teams, and arrange transport and logistics from our regional office in Lahad Datu.</p>
            </div>
        </div>
        <div class="lg:col-span-5 rounded-2xl bg-white ring-1 ring-gray-200 p-6 sm:p-7">
            <h3 class="font-sans font-semibold text-gray-900">Our offices</h3>
            <ul class="mt-4 space-y-3">
                @foreach($company['offices'] as $o)
                <li class="flex gap-3">
                    <span class="w-10 h-10 rounded-xl bg-forest-50 ring-1 ring-forest-100 text-forest-700 flex items-center justify-center shrink-0"><x-icon name="location" class="w-5 h-5" /></span>
                    <span><span class="block text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $o['label'] }}</span><span class="block font-medium text-gray-900">{{ $o['city'] }}</span></span>
                </li>
                @endforeach
            </ul>
            <a href="{{ route('enquiry.create', ['type' => 'collaboration']) }}" class="btn-primary w-full justify-center mt-6"><x-icon name="users" class="w-5 h-5" /> Contact Our Team</a>
        </div>
    </div>
</section>

@include('partials.brasb.glance', ['sectionClass' => 'pb-16 sm:pb-20 bg-canvas'])

@endsection
