@extends('layouts.app')

@section('title', $area->name . ' — Borneo Refugia Adventure')
@section('meta_description', \Illuminate\Support\Str::limit(strip_tags((string) $area->description), 155))
@if($area->cover_image_url)
    @section('og_image', $area->cover_image_srcset ? \App\Support\ResponsiveImage::url($area->cover_image, 1280) : $area->cover_image_url)
@endif

@section('content')

@php
    $identity = $area->identity;
    $gallery = $area->gallery;
    $minPrice = $area->packages->map->display_price->filter()->min();
    $facts = array_filter([
        'Difficulty' => $area->difficulty_level ? ucfirst($area->difficulty_level) : null,
        'Protected area' => $area->area_hectares ? number_format($area->area_hectares).' ha' : null,
        'Best season' => $area->best_time_to_visit,
        'Packages' => $area->packages->count().' available',
    ]);
@endphp

{{-- Hero: tinted and accented in the area's own colours (config/areas.php) --}}
<header data-nav-over class="relative isolate overflow-hidden bg-(--tint) text-white" style="--tint: {{ $identity['tint'] }}; --accent: {{ $identity['accent'] }}">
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
                <x-icon name="arrow-left" class="w-4 h-4" /> All areas &amp; projects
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

@php
    $hasVisitorInfo = $area->visitor_info || $area->best_time_to_visit || $area->contact_phone || $area->contact_email || $area->address;
    $hasDirections = $area->directions || $area->map_url;
    $sections = array_filter([
        'about-area' => 'About',
        'stay' => $area->accommodationTypes->isNotEmpty() ? 'Where to stay' : null,
        'packages' => $area->packages->isNotEmpty() ? 'Packages' : null,
        'activities' => $area->activities->isNotEmpty() ? 'Activities' : null,
        'gallery-heading' => $gallery->isNotEmpty() ? 'Gallery' : null,
        'visit' => ($hasVisitorInfo || $hasDirections) ? 'Plan your visit' : null,
    ]);
@endphp
<nav aria-label="On this page" class="container-page mt-6">
    <ul class="flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach($sections as $id => $label)
        <li class="shrink-0"><a href="#{{ $id }}" class="inline-flex items-center min-h-10 px-4 rounded-full bg-white ring-1 ring-gray-200 text-sm font-medium text-gray-700 hover:ring-forest-400 hover:text-forest-800">{{ $label }}</a></li>
        @endforeach
    </ul>
</nav>

<div class="container-page py-14 sm:py-16 lg:py-20">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-14">

        {{-- Main content --}}
        <div class="lg:col-span-8 space-y-14">

            <section aria-labelledby="about-area" class="scroll-mt-24">
                <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>About</p>
                <h2 id="about-area" class="section-title mt-4 scroll-mt-24">About {{ $area->short_name }}</h2>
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

            @if($area->accommodationTypes->isNotEmpty())
            <section id="stay" class="scroll-mt-24" aria-labelledby="stay-heading">
                <h2 id="stay-heading" class="text-2xl font-display font-semibold text-gray-900">Where to stay</h2>
                <p class="text-gray-600 text-sm mt-2">Room types at {{ $area->short_name }}. {{ config('booking.accommodation_only') ? 'Prices are per unit per night.' : 'Stays are booked as part of a package or a customised tour.' }}</p>
                <div class="mt-5 grid sm:grid-cols-2 gap-4">
                    @foreach($area->accommodationTypes as $acc)
                    <article class="card overflow-hidden flex flex-col">
                        @if($acc->image_url)
                        <img src="{{ $acc->image_url }}" @if($acc->image_srcset) srcset="{{ $acc->image_srcset }}" sizes="(min-width: 1024px) 30vw, (min-width: 640px) 45vw, 92vw" @endif
                             alt="" loading="lazy" decoding="async" class="w-full aspect-[16/9] object-cover">
                        @endif
                        <div class="p-5 flex-1 flex flex-col">
                            <div class="flex items-start justify-between gap-3">
                                <h3 class="font-display font-semibold text-lg text-gray-900">{{ $acc->name }}</h3>
                                <span class="badge bg-forest-50 text-forest-800 ring-1 ring-forest-200 capitalize shrink-0">{{ $acc->type }}</span>
                            </div>
                            <p class="text-sm text-gray-500 mt-1 inline-flex items-center gap-1.5"><x-icon name="users" class="w-4 h-4" /> Up to {{ $acc->capacity }} {{ \Illuminate\Support\Str::plural('guest', $acc->capacity) }}</p>
                            @if($acc->description)<p class="text-gray-600 text-sm mt-3 leading-relaxed">{{ $acc->description }}</p>@endif
                            @if($acc->amenities)
                            <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-sm text-gray-700" aria-label="Facilities">
                                @foreach($acc->amenities as $amenity)
                                <li class="inline-flex items-center gap-1.5"><x-icon name="check" class="w-4 h-4 text-forest-600" />{{ $amenity }}</li>
                                @endforeach
                            </ul>
                            @endif
                            <div class="mt-auto pt-4 flex items-end justify-between gap-3">
                                @if(config('booking.accommodation_only'))
                                <div>
                                    <div class="font-display font-semibold text-2xl text-forest-900 leading-none">RM {{ number_format($acc->price_per_night, 0) }}</div>
                                    <div class="text-gray-500 text-xs mt-1">per night (Malaysian)@if($acc->price_per_night_foreigner) · RM {{ number_format($acc->price_per_night_foreigner, 0) }} non-Malaysian @endif</div>
                                </div>
                                @else
                                <p class="text-sm text-gray-600">{{ $acc->total_units }} {{ \Illuminate\Support\Str::plural(match ($acc->type) { 'hostel', 'dormitory' => 'bed', 'camp', 'camping' => 'place', default => 'room' }, $acc->total_units) }}</p>
                                @endif
                                <a href="{{ route('booking.create', ['area' => $area->slug]) }}" class="btn-secondary text-sm px-4 py-2 shrink-0">Book a stay</a>
                            </div>
                        </div>
                    </article>
                    @endforeach
                </div>
            </section>
            @endif

            @if($area->packages->count() > 0)
            <section id="packages" class="scroll-mt-24" aria-labelledby="packages-heading">
                <h2 id="packages-heading" class="text-2xl font-display font-semibold text-gray-900">Available packages</h2>
                <div class="mt-5 space-y-4">
                    @foreach($area->packages as $package)
                    <article class="card hover:shadow-lift overflow-hidden">
                        @if($package->image_url)
                        <img src="{{ $package->image_url }}" @if($package->image_srcset) srcset="{{ $package->image_srcset }}" sizes="(min-width: 1024px) 60vw, 92vw" @endif
                             alt="" loading="lazy" decoding="async" class="w-full aspect-[21/9] object-cover">
                        @endif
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
                                </ul>
                                @endif
                                @if(count($package->inclusions ?? []) > 4 || $package->exclusions)
                                <details class="mt-3 text-sm group">
                                    <summary class="cursor-pointer text-forest-700 font-medium min-h-10 inline-flex items-center">What's included and not included</summary>
                                    <div class="mt-2 grid sm:grid-cols-2 gap-4">
                                        <div>
                                            <h4 class="text-xs uppercase tracking-wider text-gray-500">Included</h4>
                                            <ul class="mt-1.5 space-y-1 text-gray-700">@foreach($package->inclusions ?? [] as $inc)<li class="flex gap-1.5"><x-icon name="check" class="w-4 h-4 mt-0.5 text-forest-600 shrink-0" />{{ $inc }}</li>@endforeach</ul>
                                        </div>
                                        @if($package->exclusions)
                                        <div>
                                            <h4 class="text-xs uppercase tracking-wider text-gray-500">Not included</h4>
                                            <ul class="mt-1.5 space-y-1 text-gray-700">@foreach($package->exclusions as $exc)<li class="flex gap-1.5"><x-icon name="minus" class="w-4 h-4 mt-0.5 text-gray-400 shrink-0" />{{ $exc }}</li>@endforeach</ul>
                                        </div>
                                        @endif
                                    </div>
                                </details>
                                @endif
                            </div>
                            <div class="sm:w-48 shrink-0 flex sm:flex-col items-end sm:items-end justify-between gap-4 pt-5 sm:pt-0 border-t sm:border-t-0 sm:border-l border-gray-200 sm:pl-8">
                                <div class="sm:text-right">
                                    @if($package->priced_from_rates)<div class="text-gray-500 text-xs mb-1">From</div>@endif
                                    <div class="font-display font-semibold text-3xl text-forest-900 leading-none">RM {{ number_format($package->display_price, 0) }}</div>
                                    <div class="text-gray-500 text-xs mt-1.5">per person (Malaysian)</div>
                                    @if($package->display_price_foreigner)
                                        <div class="text-gray-600 text-sm mt-1">RM {{ number_format($package->display_price_foreigner, 0) }} <span class="text-xs text-gray-500">(Foreigner)</span></div>
                                    @endif
                                    @if($package->priced_from_rates)
                                        <div class="text-gray-500 text-xs mt-1">Varies by room type</div>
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

            @if($area->activities->isNotEmpty())
            <section id="activities" class="scroll-mt-24" aria-labelledby="activities-heading">
                <h2 id="activities-heading" class="text-2xl font-display font-semibold text-gray-900">Activities and attractions</h2>
                <ul class="mt-5 grid sm:grid-cols-2 gap-4">
                    @foreach($area->activities as $activity)
                    @php $price = $activity->price(); @endphp
                    <li class="card overflow-hidden flex flex-col">
                        @if($activity->image)
                        <img src="{{ $activity->imageUrl(640) }}" @if($activity->imageSrcset()) srcset="{{ $activity->imageSrcset() }}" sizes="(min-width: 1024px) 30vw, (min-width: 640px) 45vw, 92vw" @endif
                             alt="{{ $activity->image_alt }}" loading="lazy" decoding="async" class="w-full aspect-[16/9] object-cover">
                        @endif
                        <div class="p-5 flex-1 flex flex-col">
                            <h3 class="font-display font-semibold text-lg text-gray-900">{{ $activity->name }}</h3>
                            <dl class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-600">
                                @if($activity->durationLabel())<div class="inline-flex items-center gap-1.5"><dt><x-icon name="clock" class="w-4 h-4" /><span class="sr-only">Duration</span></dt><dd>{{ $activity->durationLabel() }}</dd></div>@endif
                                @if($activity->capacityLabel())<div class="inline-flex items-center gap-1.5"><dt><x-icon name="users" class="w-4 h-4" /><span class="sr-only">Group size</span></dt><dd>{{ $activity->capacityLabel() }}</dd></div>@endif
                                @if($activity->schedule)<div class="inline-flex items-center gap-1.5"><dt><x-icon name="calendar" class="w-4 h-4" /><span class="sr-only">Availability</span></dt><dd>{{ $activity->schedule }}</dd></div>@endif
                            </dl>
                            @if($activity->description)<p class="text-gray-600 text-sm mt-3 leading-relaxed">{{ $activity->description }}</p>@endif
                            @if($price && ($price['malaysian'] !== null || $price['non_malaysian'] !== null))
                            <p class="mt-auto pt-4 text-sm text-gray-700">
                                @if($price['malaysian'] !== null)<span class="font-display font-semibold text-xl text-forest-900">RM {{ number_format($price['malaysian'], 0) }}</span> {{ $price['unit'] }} (Malaysian)@endif
                                @if($price['non_malaysian'] !== null && $price['non_malaysian'] != $price['malaysian'])<span class="block text-gray-500">RM {{ number_format($price['non_malaysian'], 0) }} non-Malaysian</span>@endif
                            </p>
                            @endif
                        </div>
                    </li>
                    @endforeach
                </ul>
                <p class="mt-4 text-sm text-gray-600">Activities are arranged with your stay or package. Mention the ones you would like in your booking request, and our team will confirm them.</p>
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
                        <a href="{{ route('enquiry.create', ['destination' => $area->slug]) }}" class="btn-on-dark w-full justify-center mt-3">
                            <x-icon name="mail" class="w-5 h-5" /> Plan Your Journey
                        </a>
                    </div>
                </div>

                @if($area->contact_phone || $area->contact_email)
                <section class="panel p-6" aria-labelledby="contact-{{ $area->id }}">
                    <h2 id="contact-{{ $area->id }}" class="font-display font-semibold text-xl text-gray-900">Contact {{ $area->short_name }}</h2>
                    <ul class="mt-4 space-y-3 text-sm">
                        @if($area->contact_phone)<li><a href="tel:{{ preg_replace('/[^0-9+]/', '', $area->contact_phone) }}" class="inline-flex items-center gap-2 text-gray-800 hover:text-forest-700 min-h-10"><x-icon name="phone" class="w-4 h-4 text-forest-600" />{{ $area->contact_phone }}</a></li>@endif
                        @if($area->contact_email)<li><a href="mailto:{{ $area->contact_email }}" class="inline-flex items-center gap-2 text-gray-800 hover:text-forest-700 min-h-10 break-all"><x-icon name="mail" class="w-4 h-4 text-forest-600 shrink-0" />{{ $area->contact_email }}</a></li>@endif
                    </ul>
                </section>
                @endif
            </div>
        </aside>
    </div>
</div>

{{-- Gallery --}}
@if($gallery->isNotEmpty())
<section class="defer-render section scroll-mt-24 bg-(--tint) text-white overflow-hidden" style="--tint: {{ $identity['tint'] }}" aria-labelledby="gallery-heading">
    <div class="container-page">
        <p class="eyebrow text-earth-300!"><span class="w-6 h-px bg-earth-300/70" aria-hidden="true"></span>Gallery</p>
        <h2 id="gallery-heading" class="text-display-md font-display font-semibold mt-4">{{ $area->short_name }} in pictures</h2>
        <x-photo-gallery :photos="$gallery" :label="$area->short_name.' photos'" dark class="mt-10" />
    </div>
</section>
@endif

{{-- Visitor information, location and directions --}}
@if($hasVisitorInfo || $hasDirections)
<section id="visit" class="section scroll-mt-24 bg-canvas" aria-labelledby="visit-heading">
    <div class="container-page">
        <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Plan your visit</p>
        <h2 id="visit-heading" class="section-title mt-4">Visiting {{ $area->short_name }}</h2>
        <div class="mt-8 grid lg:grid-cols-2 gap-8 lg:gap-12">
            @if($hasVisitorInfo)
            <div>
                <h3 class="text-xl font-display font-semibold text-gray-900 inline-flex items-center gap-2"><x-icon name="information" class="w-5 h-5 text-forest-600" /> Visitor information</h3>
                @if($area->visitor_info)
                <div class="mt-3 space-y-3 text-gray-700 leading-relaxed">
                    @foreach(preg_split('/\R{2,}/', trim($area->visitor_info)) as $para)<p>{!! nl2br(e($para)) !!}</p>@endforeach
                </div>
                @endif
                <dl class="mt-4 divide-y divide-gray-200 border-y border-gray-200 text-sm">
                    @if($area->best_time_to_visit)<div class="py-3 flex gap-4"><dt class="w-32 shrink-0 text-gray-500">Best season</dt><dd class="text-gray-900">{{ $area->best_time_to_visit }}</dd></div>@endif
                    @if($area->difficulty_level)<div class="py-3 flex gap-4"><dt class="w-32 shrink-0 text-gray-500">Difficulty</dt><dd class="text-gray-900">{{ ucfirst($area->difficulty_level) }}</dd></div>@endif
                    @if($area->contact_phone)<div class="py-3 flex gap-4"><dt class="w-32 shrink-0 text-gray-500">Phone</dt><dd><a class="text-forest-700 hover:underline" href="tel:{{ preg_replace('/[^0-9+]/', '', $area->contact_phone) }}">{{ $area->contact_phone }}</a></dd></div>@endif
                    @if($area->contact_email)<div class="py-3 flex gap-4"><dt class="w-32 shrink-0 text-gray-500">Email</dt><dd><a class="text-forest-700 hover:underline break-all" href="mailto:{{ $area->contact_email }}">{{ $area->contact_email }}</a></dd></div>@endif
                    @if($area->address)<div class="py-3 flex gap-4"><dt class="w-32 shrink-0 text-gray-500">Address</dt><dd class="text-gray-900">{!! nl2br(e($area->address)) !!}</dd></div>@endif
                </dl>
            </div>
            @endif
            @if($hasDirections)
            <div>
                <h3 class="text-xl font-display font-semibold text-gray-900 inline-flex items-center gap-2"><x-icon name="location" class="w-5 h-5 text-forest-600" /> Location and directions</h3>
                <p class="mt-3 text-gray-600 text-sm">{{ $area->location }}</p>
                @if($area->directions)
                <div class="mt-3 space-y-3 text-gray-700 leading-relaxed">
                    @foreach(preg_split('/\R{2,}/', trim($area->directions)) as $para)<p>{!! nl2br(e($para)) !!}</p>@endforeach
                </div>
                @endif
                @if($area->map_url)
                <a href="{{ $area->map_url }}" target="_blank" rel="noopener" class="btn-secondary mt-5 inline-flex">
                    <x-icon name="location" class="w-4 h-4" /> Open in Google Maps<span class="sr-only"> (opens in a new tab)</span>
                </a>
                @endif
            </div>
            @endif
        </div>
    </div>
</section>
@endif

@include('partials.terms.area')

{{-- Related areas --}}
@if($related->isNotEmpty())
<section class="defer-render section bg-canvas border-t border-gray-200/80" aria-labelledby="related-heading">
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

@include('partials.brasb.enquiry-cta', ['ctaDestination' => $area->slug, 'ctaTitle' => 'Planning a trip to ' . $area->short_name . '?', 'ctaText' => 'Book a stay or package online, or tell us your plans: dates, group size, transport from Lahad Datu, research or group visits. Our team will reply by email.'])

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
