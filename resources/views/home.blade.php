@extends('layouts.app')

@section('title', 'Yayasan Sabah Conservation Booking — Heart of Borneo')

@php
    // Drop an official photo at public/images/hero.jpg to use it as the hero background.
    $heroImage = is_file(public_path('images/hero.jpg')) ? asset('images/hero.jpg') : null;
    $maxHectares = max(1, (int) $areas->max('area_hectares'));
    // Placeholder tints (used until official photos are added), cycled per card.
    $tints = ['from-forest-800 via-forest-700 to-[#0f5132]', 'from-teal-900 via-teal-700 to-emerald-700', 'from-[#1f3d2b] via-[#2f5d3a] to-[#5b7a3a]', 'from-emerald-900 via-emerald-700 to-teal-600', 'from-[#3b3a1f] via-[#5c5a2c] to-[#2f5d3a]'];
    $compact = fn(int $n) => $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K' : (string) $n;
@endphp

@section('content')

{{-- ============================== Hero ============================== --}}
<section class="relative overflow-hidden bg-forest-950 pt-16">
    @if($heroImage)
        <img src="{{ $heroImage }}" alt="" class="absolute inset-0 w-full h-full object-cover" fetchpriority="high">
        <div class="absolute inset-0 bg-gradient-to-r from-forest-950/95 via-forest-950/80 to-forest-950/40"></div>
    @else
        {{-- Illustrated backdrop: contour lines + soft canopy glows --}}
        <div class="absolute inset-0 bg-gradient-to-br from-forest-950 via-forest-900 to-[#0b3b22]"></div>
        <svg class="absolute inset-0 w-full h-full opacity-[0.09] text-forest-200" aria-hidden="true" preserveAspectRatio="xMidYMid slice" viewBox="0 0 1200 700" fill="none" stroke="currentColor" stroke-width="1.2">
            @for($i = 0; $i < 14; $i++)
                <path d="M-50 {{ 80 + $i * 45 }} C 200 {{ 20 + $i * 45 }}, 380 {{ 160 + $i * 45 }}, 620 {{ 90 + $i * 45 }} S 1000 {{ 10 + $i * 45 }}, 1260 {{ 110 + $i * 45 }}"/>
            @endfor
        </svg>
        <div class="absolute -top-32 right-0 w-[36rem] h-[36rem] bg-forest-600/20 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-40 -left-24 w-[30rem] h-[30rem] bg-earth-600/15 rounded-full blur-3xl pointer-events-none"></div>
    @endif

    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 md:py-24 lg:py-28 grid lg:grid-cols-12 gap-12 items-center">
        {{-- Copy --}}
        <div class="lg:col-span-7 animate-fade-up">
            <div class="inline-flex items-center gap-2 bg-white/5 border border-white/10 text-forest-200 px-3.5 py-1.5 rounded-full text-xs font-medium mb-7 backdrop-blur-sm">
                <span class="w-1.5 h-1.5 bg-forest-400 rounded-full"></span>
                Yayasan Sabah · Conservation Division
            </div>

            <h1 class="text-4xl sm:text-5xl lg:text-6xl font-display font-bold text-white leading-[1.08] tracking-tight">
                Explore the<br class="hidden sm:block">
                <span class="text-earth-300">Heart of Borneo</span>
            </h1>

            <p class="text-lg text-forest-100/80 max-w-xl mt-6 leading-relaxed">
                Book guided programmes and stays across Yayasan Sabah's protected rainforests, rivers and coastline — and help fund the people who look after them.
            </p>

            <div class="flex flex-col sm:flex-row gap-3 mt-9">
                <a href="{{ route('booking.create') }}" class="btn-earth justify-center text-base px-7 py-3.5">
                    <x-icon name="calendar" /> Book a visit
                </a>
                <a href="{{ route('areas.index') }}" class="inline-flex items-center justify-center gap-2 px-7 py-3.5 rounded-xl font-semibold text-white border border-white/20 hover:bg-white/10 transition-colors">
                    Explore the areas <x-icon name="arrow-right" class="w-4 h-4" />
                </a>
            </div>

            <dl class="grid grid-cols-3 gap-6 max-w-lg mt-12 pt-8 border-t border-white/10">
                <div class="flex flex-col-reverse gap-1">
                    <dt class="text-forest-300/80 text-xs sm:text-sm">Conservation areas</dt>
                    <dd class="text-2xl sm:text-3xl font-bold text-white font-display">{{ $stats['areas'] }}</dd>
                </div>
                <div class="flex flex-col-reverse gap-1">
                    <dt class="text-forest-300/80 text-xs sm:text-sm">Hectares protected</dt>
                    <dd class="text-2xl sm:text-3xl font-bold text-white font-display">{{ $compact($stats['hectares']) }}</dd>
                </div>
                <div class="flex flex-col-reverse gap-1">
                    <dt class="text-forest-300/80 text-xs sm:text-sm">Bookable programmes</dt>
                    <dd class="text-2xl sm:text-3xl font-bold text-white font-display">{{ $stats['packages'] }}</dd>
                </div>
            </dl>
        </div>

        {{-- Quick search → prefills the booking wizard --}}
        <div class="lg:col-span-5 animate-fade-up [animation-delay:120ms]">
            <form action="{{ route('booking.create') }}" method="GET"
                  class="bg-white rounded-3xl shadow-lift p-6 sm:p-7 ring-1 ring-black/5"
                  x-data="{ checkIn: '', checkOut: '' }">
                <div class="flex items-center justify-between mb-5">
                    <h2 class="text-xl font-display font-bold text-gray-900">Plan your visit</h2>
                    <span class="badge bg-forest-50 text-forest-700">Live availability</span>
                </div>

                <div class="space-y-4">
                    <div>
                        <label for="qs-area" class="form-label">Destination</label>
                        <select id="qs-area" name="area" class="form-input" required>
                            <option value="">Choose a conservation area</option>
                            @foreach($areas as $area)
                            <option value="{{ $area->slug }}">{{ $area->short_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="qs-in" class="form-label">Check-in</label>
                            <input id="qs-in" type="date" name="check_in" class="form-input" min="{{ date('Y-m-d') }}" x-model="checkIn"
                                   @change="if (checkOut && checkOut <= checkIn) checkOut = ''">
                        </div>
                        <div>
                            <label for="qs-out" class="form-label">Check-out</label>
                            <input id="qs-out" type="date" name="check_out" class="form-input" :min="checkIn || '{{ date('Y-m-d', strtotime('+1 day')) }}'" x-model="checkOut">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="qs-adults" class="form-label">Adults</label>
                            <select id="qs-adults" name="adults" class="form-input">
                                @for($i = 1; $i <= 20; $i++)<option value="{{ $i }}" @selected($i === 2)>{{ $i }}</option>@endfor
                            </select>
                        </div>
                        <div>
                            <label for="qs-children" class="form-label">Children</label>
                            <select id="qs-children" name="children" class="form-input">
                                @for($i = 0; $i <= 20; $i++)<option value="{{ $i }}">{{ $i }}</option>@endfor
                            </select>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn-primary w-full justify-center mt-6 py-3.5">
                    Check availability <x-icon name="arrow-right" class="w-4 h-4" />
                </button>
                <p class="text-xs text-gray-500 text-center mt-3">No payment now — our team confirms every request.</p>
            </form>
        </div>
    </div>
</section>

{{-- ============================== Areas ============================== --}}
<section class="py-20 md:py-24 bg-canvas">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4 mb-10" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <div>
                <div class="eyebrow mb-3"><span class="w-6 h-px bg-forest-600"></span>Conservation areas</div>
                <h2 class="section-title max-w-xl">{{ $stats['areas'] }} protected landscapes, each with its own character</h2>
            </div>
            <a href="{{ route('areas.index') }}" class="inline-flex items-center gap-1.5 text-forest-700 font-semibold hover:gap-2.5 transition-all shrink-0">
                View all areas <x-icon name="arrow-right" class="w-4 h-4" />
            </a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($areas as $area)
            <a href="{{ route('areas.show', $area->slug) }}"
               class="group card flex flex-col hover:-translate-y-0.5 transition-[transform,box-shadow] duration-300"
               data-reveal x-intersect.once="$el.classList.add('is-visible')" style="transition-delay: {{ ($loop->index % 3) * 70 }}ms">
                <div class="relative h-52 overflow-hidden">
                    @if($area->cover_image_url)
                        <img src="{{ $area->cover_image_url }}" alt="{{ $area->short_name }}" loading="lazy"
                             class="w-full h-full object-cover group-hover:scale-[1.03] transition-transform duration-700">
                        <div class="absolute inset-0 bg-gradient-to-t from-black/50 via-black/0"></div>
                    @else
                        <div class="absolute inset-0 bg-gradient-to-br {{ $tints[$loop->index % count($tints)] }}"></div>
                        <svg class="absolute inset-0 w-full h-full text-white/10 group-hover:scale-105 transition-transform duration-700" aria-hidden="true" preserveAspectRatio="none" viewBox="0 0 400 200" fill="none" stroke="currentColor">
                            @for($i = 0; $i < 9; $i++)
                                <path d="M-10 {{ 30 + $i * 22 + ($loop->index % 3) * 6 }} Q 100 {{ 5 + $i * 22 }}, 200 {{ 35 + $i * 22 }} T 410 {{ 25 + $i * 22 }}"/>
                            @endfor
                        </svg>
                        <span class="absolute bottom-3 right-4 font-display font-bold text-5xl text-white/15 tracking-tight select-none" aria-hidden="true">{{ $area->code }}</span>
                    @endif
                    <div class="absolute top-3 left-3 flex gap-1.5">
                        <span class="bg-white/90 text-forest-900 text-[11px] font-bold px-2 py-0.5 rounded-full">{{ $area->code }}</span>
                        @if($area->difficulty_level)
                        <span class="bg-black/25 backdrop-blur-sm text-white text-[11px] font-medium px-2 py-0.5 rounded-full capitalize">{{ $area->difficulty_level }}</span>
                        @endif
                    </div>
                </div>

                <div class="p-5 flex flex-col flex-1">
                    <h3 class="font-display font-bold text-lg text-gray-900 group-hover:text-forest-700 transition-colors leading-snug">{{ $area->short_name }}</h3>
                    <p class="text-gray-500 text-sm mt-1 flex items-center gap-1">
                        <x-icon name="location" class="w-4 h-4 text-forest-600" />
                        <span class="truncate">{{ $area->location }}</span>
                    </p>
                    <p class="text-gray-600 text-sm line-clamp-2 mt-3">{{ $area->description }}</p>

                    <div class="flex items-center justify-between mt-auto pt-5 text-sm">
                        <span class="text-gray-500">
                            @if($area->packages_min_price_per_person)
                                From <span class="font-semibold text-gray-900">RM {{ number_format($area->packages_min_price_per_person, 0) }}</span>
                            @elseif($area->area_hectares)
                                {{ number_format($area->area_hectares) }} ha
                            @endif
                        </span>
                        <span class="text-forest-700 font-semibold flex items-center gap-1">
                            Explore <x-icon name="chevron-right" class="w-4 h-4 group-hover:translate-x-0.5 transition-transform" />
                        </span>
                    </div>
                </div>
            </a>
            @endforeach
        </div>
    </div>
</section>

{{-- ============================== How it works ============================== --}}
<section class="py-20 md:py-24 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-2xl mx-auto mb-14" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <div class="eyebrow mb-3 justify-center">How booking works</div>
            <h2 class="section-title">From idea to confirmed visit in four steps</h2>
        </div>

        <ol class="grid grid-cols-1 md:grid-cols-4 gap-8 md:gap-6 relative">
            <div class="hidden md:block absolute top-7 left-[12.5%] right-[12.5%] h-px bg-gradient-to-r from-forest-200 via-forest-300 to-forest-200" aria-hidden="true"></div>
            @foreach([
                ['icon' => 'search', 'title' => 'Choose an area', 'desc' => 'Compare landscapes, wildlife and difficulty across our conservation areas.'],
                ['icon' => 'cube', 'title' => 'Pick an experience', 'desc' => 'A guided package, accommodation only, or a day trip.'],
                ['icon' => 'calendar', 'title' => 'Select dates', 'desc' => 'See availability for your group on the calendar and send your request.'],
                ['icon' => 'mail', 'title' => 'Get confirmed', 'desc' => 'Our team reviews it and emails confirmation and payment details.'],
            ] as $i => $s)
            <li class="relative text-center" data-reveal x-intersect.once="$el.classList.add('is-visible')" style="transition-delay: {{ $i * 80 }}ms">
                <div class="relative w-14 h-14 mx-auto rounded-2xl bg-white border border-forest-200 shadow-soft flex items-center justify-center text-forest-700">
                    <x-icon :name="$s['icon']" class="w-6 h-6" />
                    <span class="absolute -top-2 -right-2 w-6 h-6 rounded-full bg-forest-700 text-white text-xs font-bold flex items-center justify-center">{{ $i + 1 }}</span>
                </div>
                <h3 class="font-sans font-semibold text-gray-900 mt-5">{{ $s['title'] }}</h3>
                <p class="text-sm text-gray-500 mt-1.5 max-w-[16rem] mx-auto">{{ $s['desc'] }}</p>
            </li>
            @endforeach
        </ol>

        <div class="text-center mt-12">
            <a href="{{ route('booking.create') }}" class="btn-primary">Start a booking <x-icon name="arrow-right" class="w-4 h-4" /></a>
        </div>
    </div>
</section>

{{-- ============================== Why visit ============================== --}}
<section class="py-20 md:py-24 bg-canvas">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-2 gap-12 lg:gap-16 items-center">
        <div data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <div class="eyebrow mb-3"><span class="w-6 h-px bg-forest-600"></span>Why visit</div>
            <h2 class="section-title mb-5">Protecting Borneo's natural heritage</h2>
            <p class="text-gray-600 leading-relaxed mb-8">
                Yayasan Sabah's Conservation Division manages some of the most biodiverse habitats on Earth. Your visit directly supports conservation efforts, local communities, and the long-term preservation of Borneo's irreplaceable natural heritage.
            </p>
            <ul class="space-y-5">
                @foreach([
                    ['icon' => 'check-circle', 'title' => 'UNESCO-recognised biodiversity', 'desc' => 'Home to rare and endemic species found nowhere else on Earth.'],
                    ['icon' => 'globe', 'title' => 'Expert-guided experiences', 'desc' => 'Professional naturalist guides with decades of local knowledge.'],
                    ['icon' => 'currency', 'title' => 'Revenue funds conservation', 'desc' => 'Every booking contributes directly to protecting these wild places.'],
                ] as $feat)
                <li class="flex gap-4">
                    <div class="w-11 h-11 bg-white border border-forest-100 shadow-soft rounded-xl flex items-center justify-center shrink-0 text-forest-700">
                        <x-icon :name="$feat['icon']" />
                    </div>
                    <div>
                        <div class="font-semibold text-gray-900">{{ $feat['title'] }}</div>
                        <div class="text-gray-500 text-sm mt-0.5">{{ $feat['desc'] }}</div>
                    </div>
                </li>
                @endforeach
            </ul>
        </div>

        {{-- Area sizes, from live data --}}
        <div class="panel p-6 sm:p-8" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <div class="flex items-baseline justify-between mb-6">
                <h3 class="font-display font-bold text-lg text-gray-900">Protected land by area</h3>
                <span class="text-sm text-gray-500">{{ number_format($stats['hectares']) }} ha total</span>
            </div>
            <ul class="space-y-4">
                @foreach($areas->sortByDesc('area_hectares') as $area)
                    @continue(! $area->area_hectares)
                    <li>
                        <div class="flex justify-between text-sm mb-1.5">
                            <a href="{{ route('areas.show', $area->slug) }}" class="font-medium text-gray-800 hover:text-forest-700">{{ $area->short_name }}</a>
                            <span class="text-gray-500 tabular-nums">{{ number_format($area->area_hectares) }} ha</span>
                        </div>
                        <div class="h-2 rounded-full bg-gray-100 overflow-hidden">
                            <div class="h-full rounded-full bg-gradient-to-r from-forest-600 to-forest-400" style="width: {{ round($area->area_hectares / $maxHectares * 100, 1) }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

{{-- ============================== CTA + tracking ============================== --}}
<section class="py-16 md:py-20 bg-forest-900 relative overflow-hidden">
    <div class="absolute -right-24 -top-24 w-96 h-96 bg-forest-700/40 rounded-full blur-3xl pointer-events-none"></div>
    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-2 gap-10 items-center">
        <div>
            <h2 class="text-3xl md:text-4xl font-display font-bold text-white tracking-tight">Ready for your Borneo adventure?</h2>
            <p class="text-forest-200/80 text-lg mt-3">Start a new booking request, or check the status of one you've already made.</p>
            <a href="{{ route('booking.create') }}" class="btn-earth mt-7">Book a visit <x-icon name="arrow-right" class="w-4 h-4" /></a>
        </div>
        <form action="{{ route('booking.track') }}" method="GET" class="bg-white/5 border border-white/10 rounded-2xl p-6 backdrop-blur-sm">
            <label for="track-ref" class="block text-white font-semibold mb-1">Track a booking</label>
            <p class="text-forest-200/70 text-sm mb-4">Enter the reference from your confirmation, e.g. DVCA-20261102-0001.</p>
            <div class="flex flex-col sm:flex-row gap-3">
                <input id="track-ref" type="text" name="ref" required autocomplete="off"
                       class="flex-1 rounded-xl bg-white px-4 py-3 text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-earth-400"
                       placeholder="Booking reference">
                <button type="submit" class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-white/10 text-white font-semibold border border-white/20 hover:bg-white/20 transition-colors">
                    <x-icon name="search" class="w-4 h-4" /> Track
                </button>
            </div>
        </form>
    </div>
</section>

@endsection
