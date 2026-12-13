{{--
    Image-led card for one destination (App\Support\Destinations). The whole
    card opens the destination ("Discover More"); the enquiry button sits above
    that link. Destinations with no photo get a plain panel in their colours.
    Fills its parent's height; the parent sets the size.

    <x-destination-card :destination="$d" large class="aspect-[4/5]" />
--}}
@props(['destination', 'large' => false, 'sizes' => '(min-width: 1024px) 40vw, 85vw', 'headingLevel' => 'h3'])

@php
    $d = $destination;
    $img = $d['image'];
    $enquiryUrl = route('enquiry.create', ['destination' => $d['key'], 'type' => $d['enquiry']]);
@endphp

<article {{ $attributes->merge(['class' => 'group relative isolate flex flex-col justify-end overflow-hidden rounded-2xl bg-forest-950 text-white shadow-soft ring-1 ring-black/10 transition-shadow duration-300 hover:shadow-lift']) }}
         style="--tint: {{ $d['tint'] }}; --accent: {{ $d['accent'] }}">
    <div class="absolute inset-0 -z-10">
        @if($img)
            <img src="{{ $img['url'] }}" alt="" width="800" height="600" decoding="async" loading="lazy"
                 @if($img['srcset']) srcset="{{ $img['srcset'] }}" sizes="{{ $sizes }}" @endif
                 style="object-position: {{ $img['position'] }}"
                 class="absolute inset-0 w-full h-full object-cover bg-forest-900 transition-[transform,filter] duration-700 ease-out group-hover:scale-[1.045] group-hover:brightness-[1.08]">
        @else
            <div class="absolute inset-0" aria-hidden="true"
                 style="background:
                    radial-gradient(90% 70% at 75% 15%, color-mix(in oklab, {{ $d['accent'] }} 22%, transparent), transparent 70%),
                    linear-gradient(160deg, color-mix(in oklab, {{ $d['tint'] }} 70%, #385f42) 0%, {{ $d['tint'] }} 75%)"></div>
        @endif
    </div>
    <div class="area-scrim absolute inset-0 -z-10" aria-hidden="true"></div>

    @if($large)
        <span class="absolute top-4 left-4 sm:top-6 sm:left-6 inline-flex items-center gap-1.5 rounded-full bg-earth-700 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-white shadow">
            <x-icon name="sparkles" class="w-3.5 h-3.5" /> Flagship
        </span>
    @endif

    <div class="p-5 sm:p-6 {{ $large ? 'lg:p-9' : '' }}">
        @if($d['theme'])
            <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-(--accent)">{{ $d['theme'] }}</p>
        @endif
        <{{ $headingLevel }} class="font-display font-semibold leading-[1.08] mt-2 {{ $large ? 'text-2xl sm:text-3xl lg:text-[2.6rem]' : 'text-2xl sm:text-[1.7rem]' }}">
            <a href="{{ $d['href'] }}" class="after:absolute after:inset-0 after:content-[''] focus-visible:outline-none">{{ $d['name'] }}</a>
        </{{ $headingLevel }}>
        @if($d['summary'])
            <p class="text-white/80 text-sm leading-relaxed mt-2.5 line-clamp-2 {{ $large ? 'lg:text-base lg:max-w-lg lg:line-clamp-3' : 'max-w-md' }}">{{ $d['summary'] }}</p>
        @endif

        <div class="flex flex-wrap items-center gap-2.5 mt-5 pt-4 border-t border-white/20 text-sm">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 ring-1 ring-white/30 backdrop-blur-sm px-3.5 py-1.5 font-semibold
                         transition-colors duration-300 group-hover:bg-white group-hover:text-forest-950" aria-hidden="true">
                Discover More <x-icon name="arrow-right" class="w-4 h-4 transition-transform duration-300 group-hover:translate-x-0.5" />
            </span>
            <a href="{{ $enquiryUrl }}" class="relative z-10 inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 font-semibold text-(--accent) hover:text-white hover:bg-white/10 transition-colors">
                <x-icon name="mail" class="w-4 h-4" /> {{ $large ? 'Plan Your Journey' : 'Enquire' }}<span class="sr-only"> about {{ $d['name'] }}</span>
            </a>
        </div>
    </div>
</article>
