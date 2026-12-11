@extends('layouts.app')

@section('title', 'Yayasan Sabah Conservation Areas — Rainforests of Borneo')
@section('meta_description', "Explore and book visits to Yayasan Sabah's protected rainforests, rivers and coastline in Sabah, Borneo: Danum Valley, Maliau Basin, Imbak Canyon, Silam Coast and Taliwas River.")

@php
    $maxHectares = max(1, (int) $areas->max('area_hectares'));
    $compact = fn(int $n) => $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K' : (string) $n;
    $research = $areas->filter(fn ($a) => collect($a->highlights ?? [])->contains(fn ($h) => str_contains(strtolower($h), 'research')));
@endphp

@if($hero)
    @push('styles')
        @if($hero['portrait'])
            <link rel="preload" as="image" media="(orientation: portrait)" imagesrcset="{{ $hero['portrait'] }}" imagesizes="75vw" fetchpriority="high">
            <link rel="preload" as="image" media="(orientation: landscape)" imagesrcset="{{ $hero['srcset'] }}" imagesizes="100vw" fetchpriority="high">
        @else
            <link rel="preload" as="image" href="{{ $hero['src'] }}" @if($hero['srcset']) imagesrcset="{{ $hero['srcset'] }}" imagesizes="(orientation: portrait) 230vw, 100vw" @endif fetchpriority="high">
        @endif
    @endpush
@endif

@section('content')

{{-- ================================ Hero ================================ --}}
<section class="relative isolate overflow-hidden bg-forest-950 text-white" data-hero>
    @if($hero)
        {{-- Photographic hero. Layers, back to front: photo (slow settle-in,
             desktop parallax) → forest-green grade → left shade for the
             headline → top shade for the navigation → vignette → mist that
             fades into the page below. Focal points: config/site.php.
             Portrait phones ask for ~75% resolution (sizes="75vw"): the photo
             sits under shading, and this halves the bytes on high-DPR phones. --}}
        <div class="hero-media absolute inset-0 -z-10" data-hero-media aria-hidden="true">
            <picture>
                @if($hero['portrait'])
                    <source media="(orientation: portrait)" srcset="{{ $hero['portrait'] }}" sizes="75vw">
                    <source srcset="{{ $hero['srcset'] }}" sizes="100vw">
                @endif
                <img src="{{ $hero['src'] }}"
                     @if(! $hero['portrait'] && $hero['srcset']) srcset="{{ $hero['srcset'] }}" sizes="(orientation: portrait) 230vw, 100vw" @endif
                     alt="" fetchpriority="high" decoding="async"
                     class="hero-photo w-full h-full object-cover"
                     style="--pos: {{ $hero['portrait'] ? '50% 50%' : config('site.hero.position') }}; --pos-mobile: {{ $hero['portrait'] ? '50% 50%' : config('site.hero.position_mobile') }}">
            </picture>
        </div>
        <div class="absolute inset-0 -z-10 bg-forest-950/20 sm:bg-forest-950/35 mix-blend-multiply" aria-hidden="true"></div>
        <div class="absolute inset-0 -z-10 bg-gradient-to-b from-forest-950/70 via-forest-950/30 to-forest-950/5
                    sm:bg-gradient-to-r sm:from-forest-950/90 sm:via-forest-950/50 sm:to-forest-950/5" aria-hidden="true"></div>
        <div class="absolute inset-x-0 top-0 h-36 -z-10 bg-gradient-to-b from-forest-950/75 to-transparent" aria-hidden="true"></div>
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(120%_90%_at_60%_40%,transparent_55%,rgb(8_16_11/0.55)_100%)]" aria-hidden="true"></div>
        <div class="absolute inset-x-0 bottom-0 h-40 sm:h-56 -z-10 bg-gradient-to-t from-canvas via-canvas/45 to-transparent" aria-hidden="true"></div>
    @else
        {{-- Fallback until a hero photo exists (see HomeController::heroImage):
             dawn over the canopy, a warm wash top-right, cool canopy light left --}}
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(60%_80%_at_80%_8%,rgb(192_117_57/0.28),transparent_62%),radial-gradient(55%_60%_at_8%_20%,rgb(75_119_85/0.30),transparent_65%)]" aria-hidden="true"></div>
        {{-- Sun rising behind the ridges --}}
        <div class="absolute -z-10 right-[10%] lg:right-[16%] bottom-28 sm:bottom-36 lg:bottom-44 w-24 h-24 sm:w-36 sm:h-36 lg:w-48 lg:h-48 rounded-full
                    bg-[radial-gradient(circle_at_40%_35%,#f6e8d6_0%,#e0b07e_48%,#c07539_100%)] shadow-[0_0_90px_30px_rgb(224_176_126/0.22)]"
             data-hero-sun aria-hidden="true"></div>
    @endif

    <div class="container-page relative {{ $hero ? 'pt-28 sm:pt-36 lg:pt-44 pb-40 sm:pb-56 lg:pb-64 min-h-[88svh] sm:min-h-0 flex flex-col justify-center sm:block' : 'pt-32 sm:pt-36 lg:pt-44 pb-48 sm:pb-56 lg:pb-64' }}">
        <div class="max-w-3xl">
            <p class="inline-flex items-center gap-2.5 text-sand-300 text-xs font-semibold uppercase tracking-[0.18em] [text-shadow:0_1px_12px_rgb(0_0_0/0.35)]" data-hero-item>
                <span class="w-6 h-px bg-sand-300/70" aria-hidden="true"></span>Yayasan Sabah<span class="hidden sm:inline">&nbsp;· Conservation Division</span>
            </p>

            <h1 class="text-display-xl font-display font-semibold mt-6 text-[#fbf8f1] [text-shadow:0_2px_24px_rgb(0_0_0/0.35)]" data-hero-item>
                Into the ancient rainforests of <em class="font-normal italic text-sand-300">Borneo</em>
            </h1>

            <p class="text-lead text-[#efeadf] max-w-xl mt-6 [text-shadow:0_1px_16px_rgb(0_0_0/0.4)]" data-hero-item>
                Five protected landscapes — lowland rainforest, a lost-world basin, a hidden canyon, coast and river. Explore them, and help fund the people who look after them.
            </p>

            <div class="flex flex-col min-[420px]:flex-row gap-3 mt-9" data-hero-item>
                <a href="{{ route('booking.create') }}" class="btn-earth justify-center px-7 py-3.5">
                    <x-icon name="calendar" class="w-5 h-5" /> Book a visit
                </a>
                <a href="#areas" class="btn-on-dark justify-center px-7 py-3.5 bg-forest-950/35 backdrop-blur-sm">
                    Discover the areas <x-icon name="arrow-right" class="w-4 h-4 rotate-90" />
                </a>
            </div>
        </div>
    </div>


    @unless($hero)
        <x-ridges split class="absolute inset-x-0 bottom-0 w-full h-40 sm:h-52 lg:h-64" />
    @endunless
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
        @if($hero && $hero['credit'])
            {{-- Required by the photo's CC BY licence --}}
            <p class="mt-2 text-center sm:text-right text-[11px] text-gray-500">
                Photo: <a href="{{ $hero['credit']['url'] }}" class="underline decoration-gray-300 underline-offset-2 hover:text-gray-800" rel="noopener">{{ $hero['credit']['title'] }}</a>
                by {{ $hero['credit']['author'] }}, <a href="{{ $hero['credit']['license_url'] }}" class="underline decoration-gray-300 underline-offset-2 hover:text-gray-800" rel="noopener license">{{ $hero['credit']['license'] }}</a>
            </p>
        @endif
    </div>
</section>

{{-- ============================ Intro + figures ============================ --}}
<section class="section bg-canvas" aria-labelledby="intro-heading">
    <div class="container-page grid lg:grid-cols-12 gap-12 lg:gap-16 items-end">
        <div class="lg:col-span-7" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>The Heart of Borneo</p>
            <h2 id="intro-heading" class="text-display-lg font-display font-semibold text-forest-950 mt-5">
                Some of the oldest rainforest on Earth — <em class="italic font-normal text-earth-700">and every visit helps keep it standing.</em>
            </h2>
            <p class="lead mt-6 max-w-2xl">
                Yayasan Sabah's Conservation Division looks after these forests, rivers and coastline for wildlife, for science and for the generations who will visit after us.
            </p>
        </div>
        <dl class="lg:col-span-5 grid grid-cols-3 border-t border-gray-300" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            @foreach([
                ['value' => $stats['areas'], 'label' => 'Protected areas'],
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

{{-- ======================= The five conservation areas ======================= --}}
<section id="areas" class="pb-16 sm:pb-20 lg:pb-28 bg-canvas scroll-mt-20" aria-labelledby="areas-heading">
    <div class="container-page">
        <div class="flex items-end justify-between gap-6 mb-8 sm:mb-10">
            <div data-reveal x-intersect.once="$el.classList.add('is-visible')">
                <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Explore</p>
                <h2 id="areas-heading" class="section-title mt-4 max-w-2xl">
                    {{ $featured->count() === 5 ? 'Five' : $featured->count() }} conservation areas, each a world of its own
                </h2>
            </div>
            <a href="{{ route('areas.index') }}" class="btn-tertiary shrink-0 hidden sm:inline-flex">
                All areas <x-icon name="arrow-right" class="w-4 h-4" />
            </a>
        </div>

        {{-- Phones: swipeable row (scroll-snap, no JS). Tablet: 2 columns.
             Desktop: editorial grid, the first area large. --}}
        <ul class="-mx-5 px-5 flex gap-4 overflow-x-auto snap-x snap-mandatory scroll-px-5 pb-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden
                   sm:mx-0 sm:px-0 sm:pb-0 sm:overflow-visible sm:grid sm:grid-cols-2 sm:gap-5
                   lg:grid-cols-12 lg:auto-rows-[18.5rem] lg:gap-6">
            @foreach($featured as $area)
                @php
                    $span = match ($loop->index) {
                        0 => 'sm:col-span-2 lg:col-span-7 lg:row-span-2',
                        1, 2 => 'lg:col-span-5',
                        default => 'lg:col-span-6',
                    };
                @endphp
                <li class="w-[85%] max-w-[22rem] shrink-0 snap-start sm:w-auto sm:max-w-none {{ $span }}"
                    data-reveal x-intersect.once="$el.classList.add('is-visible')" style="transition-delay: {{ ($loop->index % 3) * 70 }}ms">
                    <x-area-feature-card :area="$area" :large="$loop->first"
                        :sizes="$loop->first ? '(min-width: 1024px) 58vw, (min-width: 640px) 92vw, 85vw' : '(min-width: 1024px) 42vw, (min-width: 640px) 46vw, 85vw'"
                        class="h-full aspect-[4/5] sm:aspect-[4/3] {{ $loop->first ? 'sm:aspect-[16/9]' : '' }} lg:aspect-auto" />
                </li>
            @endforeach
        </ul>

        {{-- Rehabilitation & restoration projects --}}
        @if($others->isNotEmpty())
        <div class="mt-14 sm:mt-16" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <h3 class="font-sans text-xs font-semibold uppercase tracking-[0.16em] text-gray-600">Rehabilitation &amp; restoration projects</h3>
            <ul class="mt-5 grid sm:grid-cols-2 gap-4 sm:gap-5">
                @foreach($others as $area)
                <li>
                    <a href="{{ route('areas.show', $area->slug) }}" class="group panel flex gap-4 sm:gap-5 p-3 pr-5 hover:shadow-lift transition-shadow duration-300">
                        <div class="relative w-24 sm:w-32 shrink-0 aspect-square rounded-xl overflow-hidden">
                            <x-area-cover :area="$area" :show-code="false" sizes="128px" />
                        </div>
                        <div class="min-w-0 self-center">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-moss-700">{{ $area->identity['theme'] }}</p>
                            <p class="font-display font-semibold text-lg text-gray-900 mt-1 group-hover:text-forest-700">{{ $area->short_name }}</p>
                            <p class="text-sm text-gray-600 mt-1 line-clamp-2">{{ $area->description }}</p>
                        </div>
                    </a>
                </li>
                @endforeach
            </ul>
        </div>
        @endif

        <a href="{{ route('areas.index') }}" class="btn-tertiary mt-8 sm:hidden">
            All conservation areas <x-icon name="arrow-right" class="w-4 h-4" />
        </a>
    </div>
</section>

{{-- ============================== Wildlife ============================== --}}
@if($wildlife->isNotEmpty())
@php
    $lead = $wildlife->take(6);
    $rest = $wildlife->slice(6);
@endphp
<section class="defer-render relative isolate overflow-hidden bg-forest-950 text-white" aria-labelledby="wildlife-heading">
    <div class="absolute inset-0 -z-10 bg-[radial-gradient(50%_70%_at_100%_0%,rgb(100_141_145/0.18),transparent_65%),radial-gradient(45%_60%_at_0%_100%,rgb(192_117_57/0.12),transparent_65%)]" aria-hidden="true"></div>
    <div class="container-page section">
        <div class="grid lg:grid-cols-12 gap-8 lg:gap-16 items-end">
            <div class="lg:col-span-7" data-reveal x-intersect.once="$el.classList.add('is-visible')">
                <p class="eyebrow text-earth-300!"><span class="w-6 h-px bg-earth-300/70" aria-hidden="true"></span>Biodiversity</p>
                <h2 id="wildlife-heading" class="text-display-md font-display font-semibold mt-4">Who lives in these forests</h2>
            </div>
            <p class="lg:col-span-5 text-forest-100/80 leading-relaxed" data-reveal x-intersect.once="$el.classList.add('is-visible')">
                Animals named for each of the {{ strtolower($featured->count() === 5 ? 'five' : (string) $featured->count()) }} conservation areas. Wildlife is wild: sightings are never guaranteed, and your guide will know where to look.
            </p>
        </div>

        <ul class="mt-12 grid grid-cols-1 min-[480px]:grid-cols-2 lg:grid-cols-3 border-t border-white/15">
            @foreach($lead as $s)
            <li class="py-6 min-[480px]:px-0 border-b border-white/15 min-[480px]:odd:pr-6 lg:odd:pr-0 lg:pr-8"
                data-reveal x-intersect.once="$el.classList.add('is-visible')" style="transition-delay: {{ ($loop->index % 3) * 70 }}ms">
                <p class="font-display text-[clamp(1.5rem,1.2rem+1vw,2rem)] font-semibold leading-tight">{{ $s['name'] }}</p>
                <p class="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-sm">
                    @foreach($s['areas'] as $a)
                        <span class="inline-flex items-center gap-1.5 text-forest-100/75">
                            <span class="w-1.5 h-1.5 rounded-full" style="background: {{ $a->identity['accent'] }}" aria-hidden="true"></span>{{ $a->short_name }}
                        </span>
                    @endforeach
                </p>
            </li>
            @endforeach
        </ul>

        @if($rest->isNotEmpty())
        <div class="mt-10" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <h3 class="font-sans text-xs font-semibold uppercase tracking-[0.16em] text-forest-100/60">Also recorded</h3>
            <ul class="mt-4 flex flex-wrap gap-2">
                @foreach($rest as $s)
                    <li class="rounded-full px-3.5 py-1.5 text-sm text-forest-50 ring-1 ring-white/15 bg-white/[0.04]">
                        {{ $s['name'] }} <span class="text-forest-100/55">· {{ $s['areas']->pluck('short_name')->implode(', ') }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
        @endif
    </div>
</section>
@endif

{{-- ===================== Conservation & sustainability ===================== --}}
<section class="defer-render section bg-canvas" aria-labelledby="impact-heading">
    <div class="container-page">
        <div class="max-w-3xl" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Conservation</p>
            <h2 id="impact-heading" class="section-title mt-4">Protecting Borneo's natural heritage</h2>
            <p class="lead mt-5">
                Yayasan Sabah's Conservation Division manages some of the most biodiverse habitats on Earth. Your visit directly supports conservation, local communities and the long-term protection of these places.
            </p>
        </div>

        <div class="mt-12 grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-16 items-start">
            <ul class="lg:col-span-5 divide-y divide-gray-300 border-y border-gray-300">
                <li class="py-6" data-reveal x-intersect.once="$el.classList.add('is-visible')">
                    <h3 class="font-sans font-semibold text-gray-900 text-lg">Protect</h3>
                    <p class="text-gray-600 mt-1.5 leading-relaxed">
                        {{ number_format($stats['hectares']) }} hectares across {{ $stats['areas'] }} areas, kept as forest, river and coast.
                    </p>
                </li>
                @if($others->isNotEmpty())
                <li class="py-6" data-reveal x-intersect.once="$el.classList.add('is-visible')">
                    <h3 class="font-sans font-semibold text-gray-900 text-lg">Restore</h3>
                    <p class="text-gray-600 mt-1.5 leading-relaxed">
                        Rehabilitation projects replant logged-over forest with native trees —
                        @foreach($others as $a)<a href="{{ route('areas.show', $a->slug) }}" class="font-medium text-forest-800 underline decoration-forest-300 underline-offset-4 hover:decoration-forest-700">{{ $a->short_name }}</a>{{ $loop->last ? '' : ($loop->remaining === 1 ? ' and ' : ', ') }}@endforeach
                        welcome visitors.
                    </p>
                </li>
                @endif
                @if($research->isNotEmpty())
                <li class="py-6" data-reveal x-intersect.once="$el.classList.add('is-visible')">
                    <h3 class="font-sans font-semibold text-gray-900 text-lg">Research &amp; learn</h3>
                    <p class="text-gray-600 mt-1.5 leading-relaxed">
                        Research and education programmes run at
                        @foreach($research as $a)<a href="{{ route('areas.show', $a->slug) }}" class="font-medium text-forest-800 underline decoration-forest-300 underline-offset-4 hover:decoration-forest-700">{{ $a->short_name }}</a>{{ $loop->last ? '.' : ($loop->remaining === 1 ? ' and ' : ', ') }}@endforeach
                    </p>
                </li>
                @endif
                <li class="py-6" data-reveal x-intersect.once="$el.classList.add('is-visible')">
                    <h3 class="font-sans font-semibold text-gray-900 text-lg">Visit responsibly</h3>
                    <p class="text-gray-600 mt-1.5 leading-relaxed">Guided, limited-capacity visits. Every booking contributes to protecting these wild places.</p>
                </li>
            </ul>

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
                                <div class="h-full rounded-full {{ $area->is_featured ? 'bg-forest-600' : 'bg-moss-500' }}" style="width: {{ round($area->area_hectares / $maxHectares * 100, 1) }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if($others->isNotEmpty())
                <p class="mt-6 flex items-center gap-4 text-xs text-gray-600">
                    <span class="inline-flex items-center gap-1.5"><span class="w-3 h-2 rounded-full bg-forest-600" aria-hidden="true"></span>Conservation area</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-3 h-2 rounded-full bg-moss-500" aria-hidden="true"></span>Rehabilitation project</span>
                </p>
                @endif
            </figure>
        </div>
    </div>
</section>

{{-- ============================== Experiences ============================== --}}
@if($packages->isNotEmpty())
<section class="defer-render section bg-paper border-y border-gray-200/70" aria-labelledby="experiences-heading">
    <div class="container-page">
        <div class="flex items-end justify-between gap-6" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <div class="max-w-2xl">
                <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Experiences</p>
                <h2 id="experiences-heading" class="section-title mt-4">Guided programmes you can book</h2>
            </div>
        </div>

        <ul class="mt-10 grid sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-5">
            @foreach($packages as $pkg)
            @php($a = $pkg->conservationArea)
            <li data-reveal x-intersect.once="$el.classList.add('is-visible')" style="transition-delay: {{ ($loop->index % 3) * 60 }}ms">
                <a href="{{ route('areas.show', $a->slug) }}#packages" class="group card h-full flex flex-col p-6 hover:shadow-lift transition-shadow duration-300">
                    <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.14em] text-gray-600">
                        <span class="w-2 h-2 rounded-full" style="background: {{ $a->identity['tint'] }}" aria-hidden="true"></span>{{ $a->short_name }}
                    </p>
                    <h3 class="font-display font-semibold text-xl text-gray-900 mt-3 leading-snug group-hover:text-forest-700">{{ $pkg->name }}</h3>
                    @if($pkg->description)
                        <p class="text-sm text-gray-600 mt-2 leading-relaxed line-clamp-3">{{ $pkg->description }}</p>
                    @endif
                    <div class="mt-auto pt-5 flex items-center justify-between gap-3 text-sm">
                        <span class="text-gray-600">
                            @if($pkg->duration_days){{ $pkg->duration_days }} {{ Str::plural('day', $pkg->duration_days) }} · @endif
                            from <span class="font-semibold text-gray-900">RM {{ number_format($pkg->price_per_person, 0) }}</span>
                        </span>
                        <x-icon name="arrow-right" class="w-4 h-4 text-forest-700 transition-transform duration-300 group-hover:translate-x-1" />
                    </div>
                </a>
            </li>
            @endforeach
        </ul>
        <p class="mt-6 text-sm text-gray-600">Prices are per person for Malaysian visitors; see each area for full details, other rates and accommodation.</p>
    </div>
</section>
@endif

{{-- ============================== Gallery ============================== --}}
@if($photos->isNotEmpty())
<section class="defer-render section bg-forest-950 text-white overflow-hidden" aria-labelledby="gallery-heading">
    <div class="container-page">
        <div class="max-w-2xl" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <p class="eyebrow text-earth-300!"><span class="w-6 h-px bg-earth-300/70" aria-hidden="true"></span>Gallery</p>
            <h2 id="gallery-heading" class="text-display-md font-display font-semibold mt-4">From the field</h2>
        </div>
        <x-photo-gallery :photos="$photos" label="Photos from the conservation areas" dark class="mt-10" />
    </div>
</section>
@endif

{{-- ============================ How it works ============================ --}}
<section class="defer-render section bg-paper border-y border-gray-200/70" aria-labelledby="how-heading">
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

{{-- ============================ CTA + tracking ============================ --}}
<section class="defer-render relative isolate overflow-hidden bg-forest-900 text-white" aria-labelledby="cta-heading">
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
