{{--
    Layered rainforest ridgelines with mist — the site's signature graphic.
    Sits at the bottom of a dark section; the front layer is filled with the
    colour of the NEXT section so the two flow into each other.

    <x-ridges class="absolute inset-x-0 bottom-0 h-24 sm:h-32" />
    <x-ridges to="#0e1c13" />     front layer colour (default: canvas)
    data-ridge-layer on each layer lets the homepage hero animate them.
--}}
@props(['to' => 'var(--color-canvas)'])

@php
    $id = 'rg'.substr(md5(uniqid('', true)), 0, 8);
@endphp

<svg {{ $attributes->merge(['class' => 'pointer-events-none']) }} viewBox="0 0 1440 320" preserveAspectRatio="none" aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="{{ $id }}a" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#385f42" stop-opacity="0.55"/>
            <stop offset="1" stop-color="#385f42" stop-opacity="0.05"/>
        </linearGradient>
        <linearGradient id="{{ $id }}b" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#223c2a"/>
            <stop offset="1" stop-color="#223c2a" stop-opacity="0.35"/>
        </linearGradient>
        <linearGradient id="{{ $id }}c" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#14261a"/>
            <stop offset="1" stop-color="#14261a" stop-opacity="0.7"/>
        </linearGradient>
    </defs>
    <path data-ridge-layer="1" fill="url(#{{ $id }}a)" d="M0 150C120 105 220 140 320 100S520 30 640 80 860 150 980 95 1200 25 1320 70 1440 110 1440 110V320H0Z"/>
    <path data-ridge-layer="2" fill="url(#{{ $id }}b)" d="M0 205C140 165 260 195 380 155S600 115 720 165 940 215 1080 155 1300 115 1440 165V320H0Z"/>
    <path data-ridge-layer="3" fill="url(#{{ $id }}c)" d="M0 250C160 218 300 250 460 214S700 190 860 234 1100 258 1240 224 1400 208 1440 220V320H0Z"/>
    <path data-ridge-layer="4" fill="{{ $to }}" d="M0 292C200 272 360 302 560 282S900 262 1080 287 1340 302 1440 287V320H0Z"/>
</svg>
