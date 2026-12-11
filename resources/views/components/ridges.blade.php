{{--
    Layered rainforest ridgelines with mist — the site's signature graphic.
    Sits at the bottom of a dark section; the front layer is filled with the
    colour of the NEXT section so the two flow into each other.

    <x-ridges class="absolute inset-x-0 bottom-0 h-24 sm:h-32" />
    <x-ridges to="#0e1c13" />     front layer colour (default: canvas)
    <x-ridges split />            far ridges in their own layer ([data-ridge-back])
                                  so the homepage hero can move them on the
                                  compositor without repainting the SVG
--}}
@props(['to' => 'var(--color-canvas)', 'split' => false])

@php
    $id = 'rg'.substr(md5(uniqid('', true)), 0, 8);
    $svg = 'viewBox="0 0 1440 320" preserveAspectRatio="none" aria-hidden="true" focusable="false"';
@endphp

@if($split)
<div {{ $attributes->merge(['class' => 'pointer-events-none']) }} aria-hidden="true">
    <svg class="absolute inset-0 w-full h-full" data-ridge-back {!! $svg !!}>
        @include('components.partials.ridges-back', ['id' => $id])
    </svg>
    <svg class="absolute inset-0 w-full h-full" {!! $svg !!}>
        @include('components.partials.ridges-front', ['id' => $id, 'to' => $to])
    </svg>
</div>
@else
<svg {{ $attributes->merge(['class' => 'pointer-events-none']) }} {!! $svg !!}>
    @include('components.partials.ridges-back', ['id' => $id])
    @include('components.partials.ridges-front', ['id' => $id, 'to' => $to])
</svg>
@endif
