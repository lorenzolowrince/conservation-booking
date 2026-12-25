{{--
    Standard dark page header with the ridgeline transition into the page.

    <x-page-header eyebrow="Sabah, Malaysia" title="Our Conservation Areas" lead="…" />
    <x-page-header title="…" :overlap="true" />   extra room for a card that overlaps the ridges
    <x-page-header title="…" photo />            the homepage's main header photo as the background
                                                 (its credit goes in the footer: the licence requires one)
    Slot content renders above the title (breadcrumbs, back links).
--}}
@props(['title', 'eyebrow' => null, 'lead' => null, 'overlap' => false, 'align' => 'center', 'to' => 'var(--color-canvas)', 'photo' => false])

@php($hero = $photo ? \App\Support\HeroPhoto::get() : null)

<header {{ $attributes->merge(['class' => 'relative isolate overflow-hidden bg-forest-950 text-white']) }} data-nav-over>
    @if($hero)
    {{-- Layers as on the homepage: photo, forest-green grade (darkest behind the
         text, which is centred here), then mist fading into the page below. --}}
    <div class="absolute inset-0 -z-10" data-header-photo aria-hidden="true">
        <picture>
            @if($hero['portrait'])
                <source media="(orientation: portrait)" srcset="{{ $hero['portrait'] }}" sizes="100vw">
            @endif
            <img src="{{ $hero['src'] }}" @if($hero['srcset']) srcset="{{ $hero['srcset'] }}" sizes="100vw" @endif
                 alt="" fetchpriority="high" decoding="async" class="hero-photo w-full h-full object-cover" style="--pos: 50% 35%">
        </picture>
    </div>
    <div class="absolute inset-0 -z-10 bg-forest-950/30 mix-blend-multiply" aria-hidden="true"></div>
    <div class="absolute inset-0 -z-10 bg-gradient-to-b from-forest-950/65 via-forest-950/45 via-65% to-forest-950/5" aria-hidden="true"></div>
    <div class="absolute inset-x-0 bottom-0 h-24 sm:h-32 -z-10" style="background: linear-gradient(to top, {{ $to }}, color-mix(in srgb, {{ $to }} 45%, transparent), transparent)" aria-hidden="true"></div>
    @if($hero['credit'])
        @push('photo-credit')
        <p class="mt-10 text-xs text-forest-100/60">Header photo: <a href="{{ $hero['credit']['url'] }}" class="underline underline-offset-2 hover:text-white" rel="noopener">{{ $hero['credit']['title'] }}</a> by {{ $hero['credit']['author'] }}, <a href="{{ $hero['credit']['license_url'] }}" class="underline underline-offset-2 hover:text-white" rel="noopener license">{{ $hero['credit']['license'] }}</a></p>
        @endpush
    @endif
    @else
    {{-- Dawn light: one soft warm wash, top right --}}
    <div class="absolute inset-0 -z-10 bg-[radial-gradient(70%_90%_at_85%_0%,rgb(192_117_57/0.20),transparent_60%),radial-gradient(60%_70%_at_10%_10%,rgb(75_119_85/0.25),transparent_65%)]" aria-hidden="true"></div>
    @endif

    <div class="container-page relative pt-28 sm:pt-32 {{ $overlap ? 'pb-36 sm:pb-40' : 'pb-24 sm:pb-28' }} {{ $align === 'center' ? 'text-center' : '' }}">
        {{ $slot }}
        @if($eyebrow)
            <p class="inline-flex items-center gap-2.5 {{ $hero ? 'text-sand-300' : 'text-earth-300' }} text-xs font-semibold uppercase tracking-[0.18em] mb-4">
                <span class="w-6 h-px bg-earth-300/70" aria-hidden="true"></span>{{ $eyebrow }}
            </p>
        @endif
        <h1 class="text-display-lg font-display font-semibold text-white {{ $align === 'center' ? 'max-w-3xl mx-auto' : 'max-w-3xl' }}">{{ $title }}</h1>
        @if($lead)
            <p class="text-lead {{ $hero ? 'text-[#efeadf] [text-shadow:0_1px_16px_rgb(0_0_0/0.4)]' : 'text-forest-100/80' }} mt-4 sm:mt-5 {{ $align === 'center' ? 'max-w-2xl mx-auto' : 'max-w-2xl' }}">{{ $lead }}</p>
        @endif
    </div>

    @unless($hero)
    <x-ridges :to="$to" class="absolute inset-x-0 bottom-0 w-full h-16 sm:h-24 lg:h-28" />
    @endunless
</header>
