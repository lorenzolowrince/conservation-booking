@extends('layouts.app')

@php
    $d = $destination;
    $img = $d['image_data'];
    $enquiry = ['destination' => $d['key'], 'type' => $d['enquiry'] ?? 'general'];
@endphp

@section('title', $d['name'] . ' — Borneo Refugia Adventure')
@section('meta_description', $d['summary'] ?? $d['name'])

@section('content')

{{-- Hero: the destination's photo, or a plain panel in its colours until one is added --}}
<header data-nav-over class="relative isolate overflow-hidden bg-forest-950 text-white" style="--accent: {{ $d['accent'] ?? '#e0b07e' }}">
    @if($img)
        <img src="{{ $img['url'] }}" alt="" fetchpriority="high" decoding="async" class="absolute inset-0 -z-10 w-full h-full object-cover" style="object-position: {{ $img['position'] }}">
        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-forest-950/90 via-forest-950/45 to-forest-950/30" aria-hidden="true"></div>
    @else
        <div class="absolute inset-0 -z-10" aria-hidden="true"
             style="background:
                radial-gradient(70% 90% at 85% 0%, color-mix(in oklab, {{ $d['accent'] ?? '#e0b07e' }} 22%, transparent), transparent 62%),
                linear-gradient(160deg, color-mix(in oklab, {{ $d['tint'] ?? '#16301f' }} 70%, #385f42) 0%, {{ $d['tint'] ?? '#16301f' }} 80%)"></div>
    @endif

    <div class="container-page relative pt-28 sm:pt-36 pb-24 sm:pb-32">
        <a href="{{ route('destinations.index') }}" class="inline-flex items-center gap-1.5 text-sm text-white/75 hover:text-white">
            <x-icon name="arrow-left" class="w-4 h-4" /> All destinations
        </a>
        @if(! empty($d['theme']))
            <p class="mt-6 text-xs font-semibold uppercase tracking-[0.18em] text-(--accent)">{{ $d['theme'] }}</p>
        @endif
        <h1 class="text-display-lg font-display font-semibold mt-3 max-w-3xl">{{ $d['name'] }}</h1>
        @if(! empty($d['summary']))
            <p class="text-lead text-white/85 mt-5 max-w-2xl">{{ $d['summary'] }}</p>
        @endif
        <div class="flex flex-col min-[420px]:flex-row gap-3 mt-8">
            <a href="{{ route('enquiry.create', $enquiry) }}" class="btn-earth justify-center px-7 py-3.5"><x-icon name="calendar" class="w-5 h-5" /> Plan Your Journey</a>
            <a href="#about" class="btn-on-dark justify-center px-7 py-3.5 bg-forest-950/35">Discover more <x-icon name="arrow-right" class="w-4 h-4 rotate-90" /></a>
        </div>
    </div>
    <x-ridges class="absolute inset-x-0 bottom-0 w-full h-16 sm:h-24" />
</header>

<section id="about" class="section bg-canvas scroll-mt-20">
    <div class="container-page grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-16 items-start">
        <div class="lg:col-span-8 space-y-10">
            @if(! empty($d['about']))
            <div>
                <h2 class="section-title">About</h2>
                <div class="mt-5 space-y-4 text-gray-700 leading-relaxed text-[1.05rem] max-w-3xl">
                    @foreach($d['about'] as $p)<p>{{ $p }}</p>@endforeach
                </div>
            </div>
            @endif

            @if(! empty($d['highlights']))
            <div>
                <h2 class="section-title">Highlights</h2>
                <ul class="mt-5 grid sm:grid-cols-2 gap-3">
                    @foreach($d['highlights'] as $h)
                        <li class="flex gap-3 rounded-xl bg-white ring-1 ring-gray-200 p-4 text-gray-800">
                            <x-icon name="check-circle" class="w-5 h-5 text-forest-600 mt-0.5" /> <span>{{ $h }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            @endif

            @if(! empty($d['visit']))
            <div>
                <h2 class="section-title">Planning your visit</h2>
                <div class="mt-5 space-y-3 text-gray-700 leading-relaxed max-w-3xl">
                    @foreach($d['visit'] as $p)<p>{{ $p }}</p>@endforeach
                </div>
            </div>
            @endif
        </div>

        <aside class="lg:col-span-4 lg:sticky lg:top-24 space-y-5">
            <div class="rounded-2xl bg-forest-900 text-white p-6 sm:p-7">
                <h2 class="font-display text-xl font-semibold">Plan your visit</h2>
                <p class="text-forest-100/80 text-sm mt-2">Send us your dates and group size, and our team will reply with options and prices.</p>
                <a href="{{ route('enquiry.create', $enquiry) }}" class="btn-earth w-full justify-center mt-5"><x-icon name="calendar" class="w-5 h-5" /> Plan Your Journey</a>
                @if(($d['enquiry'] ?? null) === 'kawag_reservation')
                    <a href="{{ route('enquiry.create', ['destination' => $d['key'], 'type' => 'transport']) }}" class="btn-on-dark w-full justify-center mt-3"><x-icon name="truck" class="w-5 h-5" /> Arrange transport</a>
                @endif
            </div>
            <div class="rounded-2xl bg-white ring-1 ring-gray-200 p-6 text-sm text-gray-600">
                Operated by <span class="font-semibold text-gray-900">{{ config('site.company.name') }}</span>, a wholly-owned company of Yayasan Sabah.
            </div>
        </aside>
    </div>
</section>

@if($others->isNotEmpty())
<section class="section bg-paper border-t border-gray-200/70" aria-labelledby="more-heading">
    <div class="container-page">
        <div class="flex items-end justify-between gap-6">
            <h2 id="more-heading" class="section-title">More destinations</h2>
            <a href="{{ route('destinations.index') }}" class="btn-tertiary shrink-0 hidden sm:inline-flex">All destinations <x-icon name="arrow-right" class="w-4 h-4" /></a>
        </div>
        <ul class="mt-8 -mx-5 px-5 flex gap-4 overflow-x-auto snap-x snap-mandatory scroll-px-5 pb-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden
                   sm:mx-0 sm:px-0 sm:pb-0 sm:overflow-visible sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:gap-5">
            @foreach($others->take(4) as $o)
                <li class="w-[80%] max-w-[20rem] shrink-0 snap-start sm:w-auto sm:max-w-none">
                    <x-destination-card :destination="$o" sizes="(min-width: 1024px) 25vw, (min-width: 640px) 46vw, 80vw" class="aspect-[4/5] h-full" />
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif

@include('partials.brasb.enquiry-cta', ['ctaDestination' => $d['key'], 'ctaType' => $d['enquiry'] ?? null, 'ctaTitle' => 'Visit ' . $d['name']])

@endsection
