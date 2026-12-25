@extends('layouts.app')

{{--
    Homepage (docs/homepage.md): photographs lead, seven sections.
      1 hero + journey panel   2 the conservation areas (large, once) + projects
      3 wildlife               4 why a visit matters
      5 how it works           6 closing call to action   7 footer (layout)
    $bookingOpen is false while pre-launch mode closes booking to this visitor:
    the page then leads to the enquiry form instead of the booking form.
--}}
@section('title', 'NeoGia — Conserving Nature, Creating Sustainable Value | Borneo Refugia Adventure')
@section('meta_description', "NeoGia (Borneo Refugia Adventure Sdn. Bhd.): protecting biodiversity, restoring forests and connecting people with nature through responsible experiences and sustainable conservation initiatives in Sabah, Borneo.")

{{-- The pre-launch notice sits under the journey panel here, not floating over it. --}}
@unless($bookingOpen)
    @section('hide_prelaunch_banner', '1')
@endunless

@php
    $compact = fn (int $n) => $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K' : (string) $n;
    $numbers = [2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight'];
    $count = $numbers[$featured->count()] ?? null;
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
<section class="relative isolate overflow-hidden bg-forest-950 text-white flex items-end min-h-[min(92svh,820px)]" data-nav-over>
    @if($hero)
        {{-- Photo, then shade only where text sits (top for the menu, bottom for
             the headline). Focal points: config/site.php. Portrait phones ask for
             ~75% resolution: the shading hides the difference and it halves the bytes. --}}
        <picture class="hero-media absolute inset-0 -z-10" aria-hidden="true">
            @if($hero['portrait'])
                <source media="(orientation: portrait)" srcset="{{ $hero['portrait'] }}" sizes="75vw">
                <source srcset="{{ $hero['srcset'] }}" sizes="100vw">
            @endif
            <img src="{{ $hero['src'] }}"
                 @if(! $hero['portrait'] && $hero['srcset']) srcset="{{ $hero['srcset'] }}" sizes="(orientation: portrait) 230vw, 100vw" @endif
                 alt="" fetchpriority="high" decoding="async" class="hero-photo w-full h-full object-cover"
                 style="--pos: {{ $hero['portrait'] ? '50% 50%' : config('site.hero.position') }}; --pos-mobile: {{ $hero['portrait'] ? '50% 50%' : config('site.hero.position_mobile') }}">
        </picture>
        <div class="absolute inset-x-0 top-0 h-48 -z-10 bg-gradient-to-b from-forest-950/65 to-transparent" aria-hidden="true"></div>
        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-forest-950/95 from-5% via-forest-950/65 via-40% to-transparent to-80%" aria-hidden="true"></div>
    @else
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(60%_80%_at_80%_8%,rgb(192_117_57/0.28),transparent_62%),radial-gradient(55%_60%_at_8%_20%,rgb(75_119_85/0.30),transparent_65%)]" aria-hidden="true"></div>
    @endif

    <div class="container-page w-full pt-36 pb-28 sm:pb-32">
        <h1 class="text-display-xl font-display font-semibold text-[#fbf8f1] text-balance [text-shadow:0_2px_28px_rgb(0_0_0/0.45)]" data-hero-item>
            Conserving Nature, <span class="lg:block">Creating Sustainable Value</span>
        </h1>
        <p class="text-lead text-[#f3efe4] max-w-xl mt-5 [text-shadow:0_1px_16px_rgb(0_0_0/0.4)]" data-hero-item>
            Protecting our natural heritage. Restoring our landscapes. Connecting people with nature.
        </p>
        <div class="flex flex-col min-[420px]:flex-row gap-3 mt-8" data-hero-item>
            @if($bookingOpen)
                <a href="{{ route('booking.create') }}" class="btn-earth justify-center px-7 py-3.5">Book now</a>
                <a href="{{ route('enquiry.create') }}" class="btn-on-dark justify-center px-7 py-3.5 bg-forest-950/35">Plan your journey</a>
            @else
                <a href="{{ route('enquiry.create') }}" class="btn-earth justify-center px-7 py-3.5">Plan your journey</a>
                @if($featured->isNotEmpty())
                    <a href="#areas" class="btn-on-dark justify-center px-7 py-3.5 bg-forest-950/35">See the {{ $count ? strtolower($count) : 'conservation' }} areas</a>
                @endif
            @endif
        </div>
        @if($hero && $hero['credit'])
            {{-- Required by the photo's licence --}}
            <p class="mt-7 lg:mt-0 lg:text-right text-xs leading-relaxed text-[#f3efe4]/90">
                Danum Valley, morning fog<br>
                Photo: <a href="{{ $hero['credit']['url'] }}" class="underline underline-offset-2 hover:text-white" rel="noopener">{{ $hero['credit']['title'] }}</a>
                by {{ $hero['credit']['author'] }}, <a href="{{ $hero['credit']['license_url'] }}" class="underline underline-offset-2 hover:text-white" rel="noopener license">{{ $hero['credit']['license'] }}</a>
            </p>
        @endif
    </div>
</section>

<div class="container-page relative z-10 -mt-14">
    @include('partials.journey-panel')
    @unless($bookingOpen)
        <p class="mt-4 px-1 flex items-start gap-2.5 text-sm text-gray-700">
            <x-icon name="information" class="w-5 h-5 shrink-0 text-earth-700" />
            <span><strong class="font-semibold text-gray-900">Online booking opens soon.</strong> {{ app(\App\Services\PreLaunch::class)->message() }}
                <a href="{{ route('contact') }}" class="font-semibold text-forest-800 underline underline-offset-2 hover:text-forest-950">Contact reservations</a></span>
        </p>
    @endunless
</div>

{{-- ================= The conservation areas, then the projects ================= --}}
@if($featured->isNotEmpty())
<section id="areas" class="section bg-canvas scroll-mt-16" aria-labelledby="areas-heading">
    <div class="container-page">
        <div class="grid lg:grid-cols-[1.3fr_1fr] gap-4 lg:gap-8 items-end mb-9">
            <h2 id="areas-heading" class="text-display-lg font-display font-semibold text-forest-950">{{ $count ?? 'The' }} places kept wild</h2>
            <p class="text-gray-700 max-w-md">Each conservation area has its own landscape, wildlife and season. Choose one to see how to visit.</p>
        </div>

        <ul class="grid grid-cols-2 lg:grid-cols-[2fr_1fr_1fr] auto-rows-[13.75rem] sm:auto-rows-[16rem] lg:auto-rows-[18.75rem] gap-3 sm:gap-3.5">
            @foreach($featured as $area)
            <li class="{{ $loop->first ? 'col-span-2 lg:col-span-1 lg:row-span-2' : '' }}">
                <a href="{{ route('areas.show', $area->slug) }}" class="group relative isolate flex items-end h-full overflow-hidden rounded-2xl bg-forest-800 text-white focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-earth-600">
                    <x-area-cover :area="$area" :show-code="false" :sizes="$loop->first ? '(min-width: 1024px) 50vw, 100vw' : '(min-width: 1024px) 25vw, 50vw'" />
                    <span class="absolute inset-x-0 bottom-0 h-3/5 bg-gradient-to-t from-forest-950/90 to-transparent" aria-hidden="true"></span>
                    <span class="relative p-4 sm:p-5">
                        <span class="block font-display font-semibold leading-tight {{ $loop->first ? 'text-[clamp(1.75rem,1.3rem+1.6vw,2.7rem)]' : 'text-xl sm:text-2xl' }}">{{ $area->short_name }}</span>
                        <span class="block text-sm text-[#f3efe4] mt-1">{{ $area->identity['theme'] }}</span>
                    </span>
                </a>
            </li>
            @endforeach
        </ul>

        @if($others->isNotEmpty())
        <h3 id="projects" class="font-display font-semibold text-forest-950 text-2xl sm:text-3xl mt-14 scroll-mt-24">Where the forest is growing back</h3>
        <ul class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3.5 mt-5">
            @foreach($others as $area)
            <li>
                <a href="{{ route('areas.show', $area->slug) }}" class="group grid grid-cols-[7rem_1fr] gap-4 items-center h-full rounded-2xl overflow-hidden bg-paper ring-1 ring-gray-300/80 hover:ring-forest-600 transition-shadow">
                    <span class="relative block h-full min-h-26 overflow-hidden"><x-area-cover :area="$area" :show-code="false" sizes="112px" /></span>
                    <span class="py-3 pr-3">
                        <span class="block font-display font-semibold text-lg text-gray-900 group-hover:text-forest-700">{{ $area->short_name }}</span>
                        <span class="block text-sm text-gray-600">{{ $area->identity['theme'] }}</span>
                    </span>
                </a>
            </li>
            @endforeach
        </ul>
        @endif

        <a href="{{ route('destinations.index') }}" class="btn-tertiary mt-7">All destinations, including community-based tourism <x-icon name="arrow-right" class="w-4 h-4" /></a>
    </div>
</section>
@endif

{{-- ============================== Wildlife ============================== --}}
@if($wildlife->isNotEmpty())
<section id="wildlife" class="defer-render section bg-forest-950 text-white scroll-mt-16" aria-labelledby="wildlife-heading">
    <div class="container-page">
        <div class="grid lg:grid-cols-[1.3fr_1fr] gap-4 lg:gap-8 items-end mb-9">
            <h2 id="wildlife-heading" class="text-display-lg font-display font-semibold">Who lives in these forests</h2>
            <p class="text-forest-100/85 max-w-md">Wildlife is wild: sightings are never guaranteed, and your guide will know where to look.</p>
        </div>

        {{-- Clearly marked placeholders until real photos from the areas are
             supplied. Never fill these with stock photos. --}}
        <ul class="grid sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr] gap-3.5">
            @foreach($wildlife->take(3) as $s)
            <li class="flex flex-col justify-end min-h-48 lg:min-h-80 rounded-2xl border border-dashed border-forest-400 bg-forest-900 p-5 {{ $loop->first ? 'sm:col-span-2 lg:col-span-1' : '' }}">
                <span class="text-xs font-semibold text-sand-300 mb-auto">Photo to come</span>
                <span class="font-display font-semibold text-2xl leading-tight mt-6">{{ $s['name'] }}</span>
                <span class="text-sm text-forest-100/85 mt-1.5">{{ $s['areas']->pluck('short_name')->implode(', ') }}</span>
            </li>
            @endforeach
        </ul>
        @if($wildlife->count() > 3)
            <p class="mt-7 text-forest-100/85 leading-relaxed max-w-4xl"><span class="font-semibold text-white">Also recorded:</span> {{ $wildlife->slice(3)->pluck('name')->implode(', ') }}.</p>
        @endif
    </div>
</section>
@endif

{{-- ======================== Why a visit matters ======================== --}}
<section class="defer-render grid lg:grid-cols-[1.15fr_1fr] bg-paper" aria-labelledby="story-heading">
    <div class="relative min-h-80 lg:min-h-[32rem] overflow-hidden bg-forest-900">
        @if($storyArea)
            <x-area-cover :area="$storyArea" :show-code="false" sizes="(min-width: 1024px) 54vw, 100vw" />
        @endif
    </div>
    <div class="self-center px-5 py-12 sm:p-14 lg:p-20">
        <h2 id="story-heading" class="text-display-lg font-display font-semibold text-forest-950">Every visit helps keep it standing</h2>
        <p class="text-gray-700 text-lg leading-relaxed mt-5 max-w-lg">Yayasan Sabah's Conservation Division looks after these forests, rivers and coastline for wildlife, for science and for the generations who will visit after us.</p>
        <dl class="flex flex-wrap gap-x-10 gap-y-5 mt-8">
            @foreach([[$stats['areas'], 'areas and projects'], [$compact($stats['hectares']), 'hectares']] as [$value, $label])
                <div class="flex flex-col-reverse gap-1.5">
                    <dt class="text-sm text-gray-600">{{ $label }}</dt>
                    <dd class="font-display font-semibold text-forest-700 text-[2.6rem] leading-none">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        <a href="{{ route('about') }}" class="btn-tertiary mt-8">Our conservation work <x-icon name="arrow-right" class="w-4 h-4" /></a>
    </div>
</section>

{{-- ============================ How it works ============================ --}}
<section class="defer-render section bg-canvas" aria-labelledby="how-heading">
    <div class="container-page">
        <h2 id="how-heading" class="text-display-lg font-display font-semibold text-forest-950">From first idea to a confirmed visit</h2>
        <ol class="mt-10 grid sm:grid-cols-2 lg:grid-cols-4 gap-x-7 gap-y-8">
            @foreach([
                ['Choose an area', 'Compare landscapes, wildlife and difficulty.'],
                ['Pick an experience', 'A guided package, a stay or a day trip.'],
                $bookingOpen ? ['Select your dates', 'See live availability for your group.'] : ['Share your dates', 'Tell us when you would like to come, and how many of you.'],
                ['Get confirmed', $bookingOpen ? 'Our team reviews it and emails the payment details.' : 'Our team replies by email with options and prices.'],
            ] as [$title, $desc])
            <li class="border-t-2 border-forest-800 pt-4">
                <h3 class="font-sans font-semibold text-gray-900 text-lg">{{ $title }}</h3>
                <p class="text-gray-600 mt-1.5">{{ $desc }}</p>
            </li>
            @endforeach
        </ol>
    </div>
</section>

{{-- ============================ Call to action ============================ --}}
<section class="defer-render relative isolate overflow-hidden bg-forest-800 text-white" aria-labelledby="cta-heading">
    @if($closingArea)
        <div class="absolute inset-0 -z-10" aria-hidden="true">
            <x-area-cover :area="$closingArea" :show-code="false" sizes="100vw" />
            <div class="absolute inset-0 bg-forest-950/70"></div>
        </div>
    @endif
    <div class="container-page section">
        <h2 id="cta-heading" class="text-display-lg font-display font-semibold">Tell us what you have in mind</h2>
        <p class="text-lead text-[#f3efe4] mt-4 max-w-lg">Share your dates and interests, and our team will put a journey together.</p>
        <div class="flex flex-col min-[420px]:flex-row gap-3 mt-7">
            <a href="{{ route('enquiry.create') }}" class="btn-earth justify-center px-7 py-3.5">Plan your journey</a>
            <a href="{{ route('booking.track') }}" class="btn-on-dark justify-center px-7 py-3.5">Track a booking</a>
        </div>
    </div>
</section>

@endsection
