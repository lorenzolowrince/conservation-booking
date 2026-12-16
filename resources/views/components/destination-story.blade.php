{{--
    Editorial destination entry for "Explore Our Destinations": a large photo
    (or contour artwork while a destination has no photo), then a numbered
    story with the place, a short description and clear next steps:
    Discover, Book (areas that take bookings online) and Enquire.

    `feature` lays it out as a wide split row (the flagship). Scroll reveals
    and the slow photo drift come from resources/js/stories.js, hooked on the
    data-story-* attributes; without it, everything simply shows.

    <x-destination-story :destination="$d" :number="1" feature />
--}}
@props(['destination', 'number' => 1, 'feature' => false, 'sizes' => '(min-width: 1024px) 46vw, 92vw', 'headingLevel' => 'h3'])

@php
    $d = $destination;
    $img = $d['image'];
    $enquiryUrl = route('enquiry.create', ['destination' => $d['key'], 'type' => $d['enquiry']]);
@endphp

<article {{ $attributes->merge(['class' => 'group relative ' . ($feature ? 'grid lg:grid-cols-12 gap-6 sm:gap-8 lg:gap-14 items-center' : 'flex flex-col')]) }}
         style="--tint: {{ $d['tint'] }}; --accent: {{ $d['accent'] }}" data-story>

    {{-- Photo --}}
    <a href="{{ $d['href'] }}" tabindex="-1" aria-hidden="true"
       class="story-media relative block overflow-hidden rounded-[1.4rem] bg-forest-950 shadow-soft
              {{ $feature ? 'lg:col-span-7 aspect-[4/3] sm:aspect-[16/10] lg:aspect-[5/4]' : 'aspect-[4/3] sm:aspect-[3/2]' }}"
       data-story-media>
        @if($img)
            <img src="{{ $img['url'] }}" alt="" width="1200" height="800" decoding="async" loading="lazy"
                 @if($img['srcset']) srcset="{{ $img['srcset'] }}" sizes="{{ $sizes }}" @endif
                 style="object-position: {{ $img['position'] }}"
                 class="absolute inset-0 w-full h-full object-cover transition-[scale,filter] duration-[1.2s] ease-out group-hover:scale-[1.05] group-hover:brightness-[1.06]"
                 data-story-photo>
            <span class="absolute inset-0 bg-gradient-to-t from-forest-950/45 via-transparent to-transparent" aria-hidden="true"></span>
            @if(is_string($img['credit'] ?? null) && $img['credit'] !== '')
                <span class="absolute right-3 bottom-2 text-[10px] text-white/75 [text-shadow:0_1px_2px_rgb(0_0_0/0.6)]">{{ $img['credit'] }}</span>
            @endif
        @else
            <span class="absolute inset-0 transition-[scale] duration-[1.2s] ease-out group-hover:scale-[1.04]" data-story-photo
                  style="background:
                    radial-gradient(70% 60% at 78% 18%, color-mix(in oklab, {{ $d['accent'] }} 26%, transparent), transparent 70%),
                    linear-gradient(155deg, color-mix(in oklab, {{ $d['tint'] }} 62%, #3d6447) 0%, {{ $d['tint'] }} 70%)">
                <x-contours class="text-white/[0.13]" />
            </span>
            <span class="absolute left-5 bottom-4 sm:left-7 sm:bottom-6 font-display italic text-white/75 text-lg sm:text-xl">{{ $d['theme'] }}</span>
        @endif

        @if($feature && $d['flagship'])
            <span class="absolute top-4 left-4 sm:top-5 sm:left-5 inline-flex items-center gap-1.5 rounded-full bg-earth-700 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-white shadow">
                <x-icon name="sparkles" class="w-3.5 h-3.5" /> Flagship
            </span>
        @endif
    </a>

    {{-- Story --}}
    <div class="{{ $feature ? 'lg:col-span-5' : 'pt-6' }}" data-story-text>
        <div class="flex items-baseline gap-4">
            <span class="font-display text-[2.6rem] leading-none text-earth-600/80 tabular-nums" aria-hidden="true">{{ str_pad($number, 2, '0', STR_PAD_LEFT) }}</span>
            @if($d['theme'])
                <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-moss-700">{{ $d['theme'] }}</p>
            @endif
        </div>

        <{{ $headingLevel }} class="font-display font-semibold text-forest-950 leading-[1.06] mt-4 {{ $feature ? 'text-[clamp(2rem,1.5rem+2vw,3.1rem)]' : 'text-[clamp(1.6rem,1.35rem+0.9vw,2.1rem)]' }}">
            <a href="{{ $d['href'] }}" class="hover:text-forest-700 transition-colors focus-visible:outline-none focus-visible:underline">{{ $d['name'] }}</a>
        </{{ $headingLevel }}>

        @if($d['location'])
            <p class="mt-2 flex items-center gap-1.5 text-sm text-gray-600"><x-icon name="location" class="w-4 h-4 text-moss-700" />{{ $d['location'] }}</p>
        @endif

        @if($d['summary'])
            <p class="text-gray-700 leading-relaxed mt-4 {{ $feature ? 'text-lg max-w-xl' : 'line-clamp-3' }}">{{ $d['summary'] }}</p>
        @endif

        @if($feature && $d['highlights'])
            <ul class="mt-6 space-y-2.5">
                @foreach($d['highlights'] as $h)
                    <li class="flex gap-3 text-sm text-gray-700"><x-icon name="leaf" class="w-4 h-4 mt-0.5 text-moss-700" />{{ $h }}</li>
                @endforeach
            </ul>
        @endif

        <div class="flex flex-wrap items-center gap-x-5 gap-y-3 {{ $feature ? 'mt-8' : 'mt-5' }}">
            @if($d['book'])
                <a href="{{ $d['book'] }}" class="btn-primary text-sm px-5 py-2.5">Book a visit<span class="sr-only"> to {{ $d['name'] }}</span> <x-icon name="arrow-right" class="w-4 h-4" /></a>
            @elseif($feature)
                <a href="{{ $enquiryUrl }}" class="btn-earth text-sm px-5 py-2.5"><x-icon name="calendar" class="w-4 h-4" /> Plan Your Journey</a>
            @endif
            <a href="{{ $d['href'] }}" class="btn-tertiary text-sm">Discover more<span class="sr-only"> about {{ $d['name'] }}</span> <x-icon name="arrow-right" class="w-4 h-4 transition-transform duration-300 group-hover:translate-x-0.5" /></a>
            @if($d['book'] || ! $feature)
                <a href="{{ $enquiryUrl }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-earth-700 hover:text-earth-800"><x-icon name="mail" class="w-4 h-4" /> Enquire<span class="sr-only"> about {{ $d['name'] }}</span></a>
            @endif
        </div>
    </div>
</article>
