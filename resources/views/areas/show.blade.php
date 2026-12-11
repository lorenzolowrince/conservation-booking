@extends('layouts.app')

@section('title', $area->name . ' — Yayasan Sabah Conservation')
@section('meta_description', \Illuminate\Support\Str::limit(strip_tags((string) $area->description), 155))
@if($area->cover_image_url)
    @section('og_image', $area->cover_image_srcset ? \App\Support\ResponsiveImage::url($area->cover_image, 1280) : $area->cover_image_url)
@endif

@section('content')

@php
    $identity = $area->identity;
    $gallery = $area->gallery;
    $minPrice = $area->packages->min('price_per_person');
    $facts = array_filter([
        'Difficulty' => $area->difficulty_level ? ucfirst($area->difficulty_level) : null,
        'Protected area' => $area->area_hectares ? number_format($area->area_hectares).' ha' : null,
        'Best season' => $area->best_time_to_visit,
        'Packages' => $area->packages->count().' available',
    ]);
@endphp

{{-- Hero: tinted and accented in the area's own colours (config/areas.php) --}}
<header class="relative isolate overflow-hidden bg-(--tint) text-white" style="--tint: {{ $identity['tint'] }}; --accent: {{ $identity['accent'] }}">
    @if($area->cover_image_url)
        <img src="{{ $area->cover_image_url }}" @if($area->cover_image_srcset) srcset="{{ $area->cover_image_srcset }}" sizes="100vw" @endif
             alt="" fetchpriority="high" decoding="async" width="1920" height="1080" class="absolute inset-0 -z-10 w-full h-full object-cover"
             style="object-position: {{ $area->cover()['position'] }}">
        <div class="area-hero-scrim absolute inset-0 -z-10" aria-hidden="true"></div>
    @else
        <div class="absolute inset-0 -z-10 bg-[radial-gradient(60%_80%_at_85%_5%,color-mix(in_oklab,var(--accent)_28%,transparent),transparent_62%),radial-gradient(55%_60%_at_8%_15%,rgb(75_119_85/0.28),transparent_65%)]" aria-hidden="true"></div>
    @endif

    <div class="container-page relative pt-24 sm:pt-28 pb-28 sm:pb-36 lg:pb-44 {{ $area->cover_image_url ? 'lg:min-h-[78svh] lg:flex lg:flex-col lg:justify-end' : '' }}">
        <nav aria-label="Breadcrumb" class="{{ $area->cover_image_url ? 'lg:absolute lg:top-28' : '' }}">
            <a href="{{ route('areas.index') }}" class="-ml-1 px-1 min-h-11 inline-flex items-center gap-1.5 text-white/75 hover:text-white text-sm">
                <x-icon name="arrow-left" class="w-4 h-4" /> All conservation areas
            </a>
        </nav>
        <p class="inline-flex items-center gap-2.5 text-(--accent) text-xs font-semibold uppercase tracking-[0.18em] mt-4">
            <span class="w-6 h-px bg-(--accent) opacity-70" aria-hidden="true"></span>{{ $identity['theme'] }} · {{ $area->location }}
        </p>
        <h1 class="text-display-lg font-display font-semibold mt-4 max-w-4xl">{{ $area->name }}</h1>
        @if($identity['headline'])
            <p class="font-display italic text-(--accent) text-[clamp(1.25rem,1rem+1vw,1.75rem)] leading-snug mt-3">{{ $identity['headline'] }}</p>
        @endif
        @if($area->description)
            <p class="text-lead text-white/85 mt-5 max-w-2xl">{{ \Illuminate\Support\Str::limit(strip_tags((string) $area->description), 180) }}</p>
        @endif
        <div class="flex flex-col min-[420px]:flex-row gap-3 mt-8">
            <a href="{{ route('booking.create', ['area' => $area->slug]) }}" class="btn-earth justify-center px-7 py-3.5">
                <x-icon name="calendar" class="w-5 h-5" /> Book this area
            </a>
            @if($area->packages->count() > 0)
                <a href="#packages" class="btn-on-dark justify-center px-7 py-3.5">See packages <x-icon name="chevron-down" class="w-4 h-4" /></a>
            @endif
        </div>
    </div>

    <x-ridges class="absolute inset-x-0 bottom-0 w-full h-16 sm:h-24 lg:h-28" />
</header>

{{-- Key facts --}}
@if($facts)
<div class="container-page -mt-6 sm:-mt-10 relative z-10">
    <dl class="panel grid grid-cols-2 lg:grid-cols-4 divide-gray-200 [&>div]:p-4 sm:[&>div]:p-6 [&>div:nth-child(n+3)]:border-t lg:[&>div:nth-child(n+3)]:border-t-0 [&>div:nth-child(even)]:border-l lg:[&>div:not(:first-child)]:border-l border-gray-200">
        @foreach($facts as $label => $value)
            <div class="flex flex-col-reverse gap-1 border-gray-200 min-w-0">
                <dt class="text-xs uppercase tracking-wider text-gray-500">{{ $label }}</dt>
                <dd class="font-display font-semibold text-gray-900 text-base sm:text-xl leading-snug">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
</div>
@endif
<x-photo-credit :credit="$area->cover_credit" class="container-page mt-3 text-right" />

<div class="container-page py-14 sm:py-16 lg:py-20">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-14">

        {{-- Main content --}}
        <div class="lg:col-span-8 space-y-14">

            <section aria-labelledby="about-area">
                <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>About</p>
                <h2 id="about-area" class="section-title mt-4">About {{ $area->short_name }}</h2>
                <div class="lead mt-5">
                    {{ $area->about ?? $area->description }}
                </div>
            </section>

            @if($area->highlights)
            <section aria-labelledby="highlights">
                <h2 id="highlights" class="text-2xl font-display font-semibold text-gray-900">Key highlights</h2>
                <ul class="mt-5 grid sm:grid-cols-2 gap-x-8 border-t border-gray-300">
                    @foreach($area->highlights as $highlight)
                    <li class="flex items-center gap-3 py-3.5 border-b border-gray-300">
                        <span class="w-7 h-7 rounded-full bg-forest-800 text-earth-200 flex items-center justify-center shrink-0">
                            <x-icon name="check" class="w-4 h-4" />
                        </span>
                        <span class="text-gray-800 font-medium">{{ $highlight }}</span>
                    </li>
                    @endforeach
                </ul>
            </section>
            @endif

            @if($area->wildlife)
            <section aria-labelledby="wildlife">
                <h2 id="wildlife" class="text-2xl font-display font-semibold text-gray-900">Wildlife you may encounter</h2>
                <ul class="mt-5 flex flex-wrap gap-2">
                    @foreach($area->wildlife as $animal)
                    <li class="bg-earth-50 ring-1 ring-earth-200 text-earth-900 text-sm px-3.5 py-1.5 rounded-full font-medium">{{ $animal }}</li>
                    @endforeach
                </ul>
            </section>
            @endif

            @if($area->packages->count() > 0)
            <section id="packages" class="scroll-mt-24" aria-labelledby="packages-heading">
                <h2 id="packages-heading" class="text-2xl font-display font-semibold text-gray-900">Available packages</h2>
                <div class="mt-5 space-y-4">
                    @foreach($area->packages as $package)
                    <article class="card hover:shadow-lift">
                        <div class="p-5 sm:p-7 flex flex-col sm:flex-row gap-6 sm:gap-8">
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="badge bg-forest-50 text-forest-800 ring-1 ring-forest-200">{{ $package->duration_days }} day{{ $package->duration_days > 1 ? 's' : '' }}</span>
                                    <span class="text-xs text-gray-500">Min {{ $package->min_pax }} pax{{ $package->max_pax ? ' · max ' . $package->max_pax : '' }}</span>
                                </div>
                                <h3 class="font-display font-semibold text-xl text-gray-900 mt-3">{{ $package->name }}</h3>
                                <p class="text-gray-600 text-sm mt-2 leading-relaxed">{{ $package->description }}</p>
                                @if($package->inclusions)
                                <ul class="mt-4 flex flex-wrap gap-x-4 gap-y-1.5 text-sm text-gray-700">
                                    @foreach(array_slice($package->inclusions, 0, 4) as $inc)
                                        <li class="inline-flex items-center gap-1.5"><x-icon name="check" class="w-4 h-4 text-forest-600" />{{ $inc }}</li>
                                    @endforeach
                                    @if(count($package->inclusions) > 4)
                                        <li class="text-gray-500">+{{ count($package->inclusions) - 4 }} more</li>
                                    @endif
                                </ul>
                                @endif
                            </div>
                            <div class="sm:w-48 shrink-0 flex sm:flex-col items-end sm:items-end justify-between gap-4 pt-5 sm:pt-0 border-t sm:border-t-0 sm:border-l border-gray-200 sm:pl-8">
                                <div class="sm:text-right">
                                    <div class="font-display font-semibold text-3xl text-forest-900 leading-none">RM {{ number_format($package->price_per_person, 0) }}</div>
                                    <div class="text-gray-500 text-xs mt-1.5">per person (Malaysian)</div>
                                    @if($package->price_per_person_foreigner)
                                        <div class="text-gray-600 text-sm mt-1">RM {{ number_format($package->price_per_person_foreigner, 0) }} <span class="text-xs text-gray-500">(Foreigner)</span></div>
                                    @endif
                                </div>
                                <a href="{{ route('booking.create', ['area' => $area->slug, 'package' => $package->id]) }}" class="btn-primary text-sm px-5 py-2.5 shrink-0">
                                    Book package
                                </a>
                            </div>
                        </div>
                    </article>
                    @endforeach
                </div>
            </section>
            @endif
        </div>

        {{-- Sidebar --}}
        <aside class="lg:col-span-4 space-y-6">
            <div class="lg:sticky lg:top-24 space-y-6">
                <div class="hidden lg:block relative overflow-hidden rounded-2xl bg-forest-900 text-white p-7">
                    <div class="absolute inset-0 bg-[radial-gradient(80%_70%_at_100%_0%,rgb(192_117_57/0.25),transparent_60%)]" aria-hidden="true"></div>
                    <div class="relative">
                        <h2 class="font-display font-semibold text-2xl">Plan your visit</h2>
                        <p class="text-forest-100/80 text-sm mt-2">Book your {{ $area->short_name }} experience — our team confirms every request.</p>
                        @if($minPrice)
                            <p class="mt-5 text-sm text-forest-100/80">From <span class="font-display font-semibold text-3xl text-white">RM {{ number_format($minPrice, 0) }}</span> per person</p>
                        @endif
                        <a href="{{ route('booking.create', ['area' => $area->slug]) }}" class="btn-earth w-full justify-center mt-6">
                            <x-icon name="calendar" class="w-5 h-5" /> Book now
                        </a>
                    </div>
                </div>

                @include('areas.partials.accommodations')
            </div>
        </aside>
    </div>
</div>

{{-- Gallery --}}
@if($gallery->isNotEmpty())
<section class="defer-render section bg-(--tint) text-white overflow-hidden" style="--tint: {{ $identity['tint'] }}" aria-labelledby="gallery-heading">
    <div class="container-page">
        <p class="eyebrow text-earth-300!"><span class="w-6 h-px bg-earth-300/70" aria-hidden="true"></span>Gallery</p>
        <h2 id="gallery-heading" class="text-display-md font-display font-semibold mt-4">{{ $area->short_name }} in pictures</h2>
        <x-photo-gallery :photos="$gallery" :label="$area->short_name.' photos'" dark class="mt-10" />
    </div>
</section>
@endif

{{-- Related areas --}}
@if($related->isNotEmpty())
<section class="defer-render section bg-canvas {{ $gallery->isEmpty() ? 'border-t border-gray-200/80' : '' }}" aria-labelledby="related-heading">
    <div class="container-page">
        <div class="flex items-end justify-between gap-6">
            <h2 id="related-heading" class="section-title">More to explore</h2>
            <a href="{{ route('areas.index') }}" class="btn-tertiary shrink-0 hidden sm:inline-flex">All areas <x-icon name="arrow-right" class="w-4 h-4" /></a>
        </div>
        <ul class="mt-8 -mx-5 px-5 flex gap-4 overflow-x-auto snap-x snap-mandatory scroll-px-5 pb-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden
                   sm:mx-0 sm:px-0 sm:pb-0 sm:overflow-visible sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:gap-5">
            @foreach($related as $other)
                <li class="w-[80%] max-w-[20rem] shrink-0 snap-start sm:w-auto sm:max-w-none">
                    <x-area-feature-card :area="$other" sizes="(min-width: 1024px) 25vw, (min-width: 640px) 46vw, 80vw" class="aspect-[4/5] h-full" />
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif

{{-- Phones: booking bar pinned to the bottom of the screen --}}
<div class="lg:hidden h-20" aria-hidden="true"></div>
<div class="lg:hidden fixed inset-x-0 bottom-0 z-40 bg-white/95 backdrop-blur border-t border-gray-200 shadow-[0_-8px_24px_-12px_rgb(0_0_0/0.18)] pb-[env(safe-area-inset-bottom)]">
    <div class="container-page flex items-center justify-between gap-4 py-3">
        <div class="min-w-0">
            <div class="font-display font-semibold text-gray-900 truncate">{{ $area->short_name }}</div>
            @if($minPrice)
                <div class="text-sm text-gray-600">From <span class="font-semibold text-gray-900">RM {{ number_format($minPrice, 0) }}</span> / person</div>
            @endif
        </div>
        <a href="{{ route('booking.create', ['area' => $area->slug]) }}" class="btn-earth shrink-0 px-6">Book now</a>
    </div>
</div>

@endsection
