@extends('layouts.app')

@section('title', 'Yayasan Sabah Conservation Booking — Heart of Borneo')

@php
    // Drop an official photo at public/images/hero.jpg to use it as the hero background.
    $heroImage = is_file(public_path('images/hero.jpg')) ? asset('images/hero.jpg') : null;
    $maxHectares = max(1, (int) $areas->max('area_hectares'));
    $compact = fn(int $n) => $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K' : (string) $n;
@endphp

@section('content')

{{-- ================================ Hero ================================ --}}
<section class="relative isolate overflow-hidden bg-forest-950 text-white" data-hero>
    @if($heroImage)
        <img src="{{ $heroImage }}" alt="" class="absolute inset-0 -z-10 w-full h-full object-cover" fetchpriority="high" decoding="async">
        <div class="absolute inset-0 -z-10 bg-gradient-to-r from-forest-950/95 via-forest-950/75 to-forest-950/30" aria-hidden="true"></div>
    @else
        {{-- Dawn over the canopy: a warm wash top-right, cool canopy light left --}}
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(60%_80%_at_80%_8%,rgb(192_117_57/0.28),transparent_62%),radial-gradient(55%_60%_at_8%_20%,rgb(75_119_85/0.30),transparent_65%)]" aria-hidden="true"></div>
        {{-- Sun rising behind the ridges --}}
        <div class="absolute -z-10 right-[10%] lg:right-[16%] bottom-28 sm:bottom-36 lg:bottom-44 w-24 h-24 sm:w-36 sm:h-36 lg:w-48 lg:h-48 rounded-full
                    bg-[radial-gradient(circle_at_40%_35%,#f6e8d6_0%,#e0b07e_48%,#c07539_100%)] shadow-[0_0_90px_30px_rgb(224_176_126/0.22)]"
             data-hero-sun aria-hidden="true"></div>
    @endif

    <div class="container-page relative pt-32 sm:pt-36 lg:pt-44 pb-48 sm:pb-56 lg:pb-64">
        <div class="max-w-3xl">
            <p class="inline-flex items-center gap-2.5 text-earth-300 text-xs font-semibold uppercase tracking-[0.18em]" data-hero-item>
                <span class="w-6 h-px bg-earth-300/70" aria-hidden="true"></span>Yayasan Sabah<span class="hidden sm:inline">&nbsp;· Conservation Division</span>
            </p>

            <h1 class="text-display-xl font-display font-semibold mt-6" data-hero-item>
                Into the ancient rainforests of <em class="font-normal italic text-earth-300">Borneo</em>
            </h1>

            <p class="text-lead text-forest-100/80 max-w-xl mt-6" data-hero-item>
                Book guided programmes and stays across Yayasan Sabah's protected rainforests, rivers and coastline — and help fund the people who look after them.
            </p>

            <div class="flex flex-col min-[420px]:flex-row gap-3 mt-9" data-hero-item>
                <a href="{{ route('booking.create') }}" class="btn-earth justify-center px-7 py-3.5">
                    <x-icon name="calendar" class="w-5 h-5" /> Book a visit
                </a>
                <a href="{{ route('areas.index') }}" class="btn-on-dark justify-center px-7 py-3.5">
                    Explore the areas <x-icon name="arrow-right" class="w-4 h-4" />
                </a>
            </div>
        </div>
    </div>

    <x-ridges class="absolute inset-x-0 bottom-0 w-full h-40 sm:h-52 lg:h-64" data-hero-ridges />
</section>

{{-- ======================= Quick search (overlaps hero) ======================= --}}
<section class="relative z-10 -mt-24 sm:-mt-28 lg:-mt-32" aria-labelledby="plan-visit">
    <div class="container-page">
        <form action="{{ route('booking.create') }}" method="GET"
              class="bg-white rounded-3xl shadow-lift ring-1 ring-gray-900/5 p-5 sm:p-6 lg:p-3 lg:pl-6"
              x-data="{ checkIn: '', checkOut: '' }">
            <div class="flex items-center justify-between mb-4 lg:mb-0">
                <h2 id="plan-visit" class="text-xl font-display font-semibold text-gray-900 lg:sr-only">Plan your visit</h2>
                <span class="badge bg-forest-50 text-forest-700 ring-1 ring-forest-200 lg:hidden">Live availability</span>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr_0.7fr_0.7fr_auto] gap-3 lg:gap-0 lg:items-center lg:divide-x lg:divide-gray-200">
                <div class="col-span-2 lg:col-span-1 lg:pr-5">
                    <label for="qs-area" class="form-label lg:text-xs lg:uppercase lg:tracking-wider lg:text-gray-500 lg:mb-0.5">Destination</label>
                    <select id="qs-area" name="area" class="form-input lg:border-0 lg:shadow-none lg:px-0 lg:min-h-9 lg:py-1 lg:focus:ring-0 lg:font-medium" required>
                        <option value="">Choose an area</option>
                        @foreach($areas as $area)
                            <option value="{{ $area->slug }}">{{ $area->short_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:px-5">
                    <label for="qs-in" class="form-label lg:text-xs lg:uppercase lg:tracking-wider lg:text-gray-500 lg:mb-0.5">Check-in</label>
                    <input id="qs-in" type="date" name="check_in" class="form-input lg:border-0 lg:shadow-none lg:px-0 lg:min-h-9 lg:py-1 lg:focus:ring-0 lg:font-medium" min="{{ date('Y-m-d') }}" x-model="checkIn"
                           @change="if (checkOut && checkOut <= checkIn) checkOut = ''">
                </div>
                <div class="lg:px-5">
                    <label for="qs-out" class="form-label lg:text-xs lg:uppercase lg:tracking-wider lg:text-gray-500 lg:mb-0.5">Check-out</label>
                    <input id="qs-out" type="date" name="check_out" class="form-input lg:border-0 lg:shadow-none lg:px-0 lg:min-h-9 lg:py-1 lg:focus:ring-0 lg:font-medium" :min="checkIn || '{{ date('Y-m-d', strtotime('+1 day')) }}'" x-model="checkOut">
                </div>
                <div class="lg:px-5">
                    <label for="qs-adults" class="form-label lg:text-xs lg:uppercase lg:tracking-wider lg:text-gray-500 lg:mb-0.5">Adults</label>
                    <select id="qs-adults" name="adults" class="form-input lg:border-0 lg:shadow-none lg:px-0 lg:min-h-9 lg:py-1 lg:focus:ring-0 lg:font-medium">
                        @for($i = 1; $i <= 20; $i++)<option value="{{ $i }}" @selected($i === 2)>{{ $i }}</option>@endfor
                    </select>
                </div>
                <div class="lg:px-5">
                    <label for="qs-children" class="form-label lg:text-xs lg:uppercase lg:tracking-wider lg:text-gray-500 lg:mb-0.5">Children</label>
                    <select id="qs-children" name="children" class="form-input lg:border-0 lg:shadow-none lg:px-0 lg:min-h-9 lg:py-1 lg:focus:ring-0 lg:font-medium">
                        @for($i = 0; $i <= 20; $i++)<option value="{{ $i }}">{{ $i }}</option>@endfor
                    </select>
                </div>
                <div class="col-span-2 lg:col-span-1 lg:pl-3 lg:border-l-0!">
                    <button type="submit" class="btn-primary w-full justify-center py-3.5 lg:py-4 lg:px-7 mt-2 lg:mt-0">
                        <x-icon name="search" class="w-4 h-4" /> Check availability
                    </button>
                </div>
            </div>
        </form>
        <p class="text-xs text-gray-500 text-center mt-3">No payment now — our team confirms every request.</p>
    </div>
</section>

{{-- ============================ Intro + figures ============================ --}}
<section class="section bg-canvas">
    <div class="container-page grid lg:grid-cols-12 gap-12 lg:gap-16 items-end">
        <div class="lg:col-span-7" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>The Heart of Borneo</p>
            <h2 class="text-display-lg font-display font-semibold text-forest-950 mt-5">
                Some of the oldest rainforest on Earth — <em class="italic font-normal text-earth-700">and every visit helps keep it standing.</em>
            </h2>
        </div>
        <dl class="lg:col-span-5 grid grid-cols-3 border-t border-gray-300" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            @foreach([
                ['value' => $stats['areas'], 'label' => 'Conservation areas'],
                ['value' => $compact($stats['hectares']), 'label' => 'Hectares protected'],
                ['value' => $stats['packages'], 'label' => 'Programmes to book'],
            ] as $fig)
                <div class="min-w-0 flex flex-col-reverse gap-1.5 pt-5 {{ ! $loop->first ? 'pl-4 sm:pl-6 border-l border-gray-300' : '' }}">
                    <dt class="text-xs sm:text-sm text-gray-600 leading-snug">{{ $fig['label'] }}</dt>
                    <dd class="font-display font-semibold text-forest-900 text-[clamp(1.85rem,1.4rem+1.4vw,2.6rem)] leading-none tracking-tight tabular-nums">{{ $fig['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>

{{-- ============================== Areas ============================== --}}
<section class="pb-16 sm:pb-20 lg:pb-28 bg-canvas" aria-labelledby="areas-heading">
    <div class="container-page">
        <div class="flex items-end justify-between gap-6 mb-8 sm:mb-10">
            <div data-reveal x-intersect.once="$el.classList.add('is-visible')">
                <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Where you can go</p>
                <h2 id="areas-heading" class="section-title mt-4 max-w-xl">{{ $stats['areas'] }} protected landscapes, each with its own character</h2>
            </div>
            <a href="{{ route('areas.index') }}" class="btn-tertiary shrink-0 hidden sm:inline-flex">
                All areas <x-icon name="arrow-right" class="w-4 h-4" />
            </a>
        </div>

        {{-- Phones: swipeable row with scroll-snap (no JS). sm+: grid. --}}
        <div class="-mx-5 px-5 flex gap-4 overflow-x-auto snap-x snap-mandatory scroll-px-5 pb-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden
                    sm:mx-0 sm:px-0 sm:pb-0 sm:grid sm:grid-cols-2 lg:grid-cols-3 sm:gap-5 lg:gap-6 sm:overflow-visible">
            @foreach($areas as $area)
            <a href="{{ route('areas.show', $area->slug) }}"
               class="group relative isolate flex flex-col justify-end w-[80%] max-w-[19rem] shrink-0 snap-start sm:w-auto sm:max-w-none
                      aspect-[4/5] sm:aspect-[4/3.4] rounded-2xl overflow-hidden ring-1 ring-gray-900/10 shadow-soft hover:shadow-lift transition-shadow duration-300"
               data-reveal x-intersect.once="$el.classList.add('is-visible')" style="transition-delay: {{ ($loop->index % 3) * 70 }}ms">
                <div class="absolute inset-0 -z-10">
                    <x-area-cover :area="$area" :index="$loop->index" />
                </div>
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-black/75 via-black/25 to-transparent" aria-hidden="true"></div>

                @if($area->difficulty_level)
                    <span class="absolute top-3 left-3 bg-white/90 text-forest-900 text-[11px] font-semibold px-2.5 py-1 rounded-full capitalize">{{ $area->difficulty_level }}</span>
                @endif

                <div class="p-5 text-white">
                    <h3 class="font-display font-semibold text-xl sm:text-2xl leading-tight">{{ $area->short_name }}</h3>
                    <p class="text-white/80 text-sm mt-1 flex items-center gap-1">
                        <x-icon name="location" class="w-4 h-4 shrink-0" /><span class="truncate">{{ $area->location }}</span>
                    </p>
                    <div class="flex items-center justify-between mt-4 pt-4 border-t border-white/20 text-sm">
                        <span class="text-white/80">
                            @if($area->packages_min_price_per_person)
                                From <span class="font-semibold text-white">RM {{ number_format($area->packages_min_price_per_person, 0) }}</span>
                            @elseif($area->area_hectares)
                                {{ number_format($area->area_hectares) }} ha
                            @endif
                        </span>
                        <span class="inline-flex items-center gap-1 font-semibold">
                            Explore <x-icon name="arrow-right" class="w-4 h-4 transition-transform group-hover:translate-x-1" />
                        </span>
                    </div>
                </div>
            </a>
            @endforeach
        </div>

        <a href="{{ route('areas.index') }}" class="btn-tertiary mt-6 sm:hidden">
            All conservation areas <x-icon name="arrow-right" class="w-4 h-4" />
        </a>
    </div>
</section>

{{-- ============================ How it works ============================ --}}
<section class="section bg-paper border-y border-gray-200/70" aria-labelledby="how-heading">
    <div class="container-page">
        <div class="max-w-2xl" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>How booking works</p>
            <h2 id="how-heading" class="section-title mt-4">From first idea to a confirmed visit</h2>
        </div>

        <ol class="mt-12 grid sm:grid-cols-2 lg:grid-cols-4 gap-x-8 gap-y-10">
            @foreach([
                ['title' => 'Choose an area', 'desc' => 'Compare landscapes, wildlife and difficulty across our conservation areas.'],
                ['title' => 'Pick an experience', 'desc' => 'A guided package, accommodation only, or a day trip.'],
                ['title' => 'Select your dates', 'desc' => 'See live availability for your group and send your request.'],
                ['title' => 'Get confirmed', 'desc' => 'Our team reviews it and emails confirmation and payment details.'],
            ] as $i => $s)
            <li class="border-t-2 border-forest-800 pt-5" data-reveal x-intersect.once="$el.classList.add('is-visible')" style="transition-delay: {{ $i * 80 }}ms">
                <span class="font-display text-earth-700 text-lg font-semibold tabular-nums" aria-hidden="true">{{ sprintf('%02d', $i + 1) }}</span>
                <h3 class="font-sans font-semibold text-gray-900 text-lg mt-3">{{ $s['title'] }}</h3>
                <p class="text-gray-600 mt-2 leading-relaxed">{{ $s['desc'] }}</p>
            </li>
            @endforeach
        </ol>

        <div class="mt-12">
            <a href="{{ route('booking.create') }}" class="btn-primary">Start a booking <x-icon name="arrow-right" class="w-4 h-4" /></a>
        </div>
    </div>
</section>

{{-- ============================== Impact ============================== --}}
<section class="section bg-canvas" aria-labelledby="impact-heading">
    <div class="container-page grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-16 items-start">
        <div class="lg:col-span-5" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Why visit</p>
            <h2 id="impact-heading" class="section-title mt-4">Protecting Borneo's natural heritage</h2>
            <p class="lead mt-5">
                Yayasan Sabah's Conservation Division manages some of the most biodiverse habitats on Earth. Your visit directly supports conservation, local communities and the long-term protection of these places.
            </p>
            <ul class="mt-9 space-y-6">
                @foreach([
                    ['icon' => 'globe', 'title' => 'Extraordinary biodiversity', 'desc' => 'Home to rare and endemic species found nowhere else on Earth.'],
                    ['icon' => 'users', 'title' => 'Expert-guided experiences', 'desc' => 'Naturalist guides with deep local knowledge.'],
                    ['icon' => 'currency', 'title' => 'Revenue funds conservation', 'desc' => 'Every booking contributes to protecting these wild places.'],
                ] as $feat)
                <li class="flex gap-4">
                    <span class="w-11 h-11 rounded-full bg-forest-800 text-earth-200 flex items-center justify-center shrink-0">
                        <x-icon :name="$feat['icon']" class="w-5 h-5" />
                    </span>
                    <div>
                        <div class="font-semibold text-gray-900">{{ $feat['title'] }}</div>
                        <div class="text-gray-600 text-sm mt-0.5">{{ $feat['desc'] }}</div>
                    </div>
                </li>
                @endforeach
            </ul>
        </div>

        {{-- Area sizes, from live data --}}
        <figure class="lg:col-span-7 panel p-6 sm:p-8" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <figcaption class="flex flex-wrap items-baseline justify-between gap-2 mb-7">
                <span class="font-display font-semibold text-xl text-gray-900">Protected land by area</span>
                <span class="text-sm text-gray-500 tabular-nums">{{ number_format($stats['hectares']) }} ha in total</span>
            </figcaption>
            <ul class="space-y-4">
                @foreach($areas->sortByDesc('area_hectares') as $area)
                    @continue(! $area->area_hectares)
                    <li>
                        <div class="flex justify-between gap-3 text-sm mb-1.5">
                            <a href="{{ route('areas.show', $area->slug) }}" class="font-medium text-gray-800 hover:text-forest-700 truncate">{{ $area->short_name }}</a>
                            <span class="text-gray-500 tabular-nums shrink-0">{{ number_format($area->area_hectares) }} ha</span>
                        </div>
                        <div class="h-2 rounded-full bg-gray-100 overflow-hidden">
                            <div class="h-full rounded-full {{ $loop->first ? 'bg-earth-500' : 'bg-forest-600' }}" style="width: {{ round($area->area_hectares / $maxHectares * 100, 1) }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </figure>
    </div>
</section>

{{-- ============================ CTA + tracking ============================ --}}
<section class="relative isolate overflow-hidden bg-forest-900 text-white" aria-labelledby="cta-heading">
    <div class="absolute inset-0 -z-10 bg-[radial-gradient(60%_90%_at_90%_10%,rgb(192_117_57/0.22),transparent_60%)]" aria-hidden="true"></div>
    <div class="container-page py-16 sm:py-20 lg:py-24 grid grid-cols-1 lg:grid-cols-2 gap-10 lg:gap-16 items-center">
        <div>
            <h2 id="cta-heading" class="text-display-md font-display font-semibold">Ready for your Borneo adventure?</h2>
            <p class="text-lead text-forest-100/80 mt-4 max-w-lg">Start a new booking request, or check the status of one you've already made.</p>
            <a href="{{ route('booking.create') }}" class="btn-earth mt-8">Book a visit <x-icon name="arrow-right" class="w-4 h-4" /></a>
        </div>
        <form action="{{ route('booking.track') }}" method="GET" class="rounded-2xl bg-white/[0.06] ring-1 ring-white/15 p-6 sm:p-7">
            <label for="track-ref" class="block font-display text-xl font-semibold">Track a booking</label>
            <p class="text-forest-100/80 text-sm mt-1.5 mb-5">Enter the reference from your confirmation, e.g. DVCA-20261102-0001.</p>
            <div class="flex flex-col sm:flex-row gap-3">
                <input id="track-ref" type="text" name="ref" required autocomplete="off" autocapitalize="characters" spellcheck="false"
                       class="form-input flex-1" placeholder="Booking reference">
                <button type="submit" class="btn-on-dark justify-center">
                    <x-icon name="search" class="w-4 h-4" /> Track
                </button>
            </div>
        </form>
    </div>
</section>

@endsection
