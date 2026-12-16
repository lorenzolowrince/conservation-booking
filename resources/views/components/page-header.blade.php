{{--
    Standard dark page header with the ridgeline transition into the page.

    <x-page-header eyebrow="Sabah, Malaysia" title="Our Conservation Areas" lead="…" />
    <x-page-header title="…" :overlap="true" />   extra room for a card that overlaps the ridges
    Slot content renders above the title (breadcrumbs, back links).
--}}
@props(['title', 'eyebrow' => null, 'lead' => null, 'overlap' => false, 'align' => 'center', 'to' => 'var(--color-canvas)'])

<header {{ $attributes->merge(['class' => 'relative isolate overflow-hidden bg-forest-950 text-white']) }} data-nav-over>
    {{-- Dawn light: one soft warm wash, top right --}}
    <div class="absolute inset-0 -z-10 bg-[radial-gradient(70%_90%_at_85%_0%,rgb(192_117_57/0.20),transparent_60%),radial-gradient(60%_70%_at_10%_10%,rgb(75_119_85/0.25),transparent_65%)]" aria-hidden="true"></div>

    <div class="container-page relative pt-28 sm:pt-32 {{ $overlap ? 'pb-36 sm:pb-40' : 'pb-24 sm:pb-28' }} {{ $align === 'center' ? 'text-center' : '' }}">
        {{ $slot }}
        @if($eyebrow)
            <p class="inline-flex items-center gap-2.5 text-earth-300 text-xs font-semibold uppercase tracking-[0.18em] mb-4">
                <span class="w-6 h-px bg-earth-300/70" aria-hidden="true"></span>{{ $eyebrow }}
            </p>
        @endif
        <h1 class="text-display-lg font-display font-semibold text-white {{ $align === 'center' ? 'max-w-3xl mx-auto' : 'max-w-3xl' }}">{{ $title }}</h1>
        @if($lead)
            <p class="text-lead text-forest-100/80 mt-4 sm:mt-5 {{ $align === 'center' ? 'max-w-2xl mx-auto' : 'max-w-2xl' }}">{{ $lead }}</p>
        @endif
    </div>

    <x-ridges :to="$to" class="absolute inset-x-0 bottom-0 w-full h-16 sm:h-24 lg:h-28" />
</header>
