{{--
    Conservation-area cover: the uploaded photo when there is one, otherwise a
    small illustrated landscape (sky, sun, three ridgelines) in one of five
    palettes, so cards look intentional before official photos are added.
    Fills its parent: give the parent a size and `relative overflow-hidden`.

    <div class="relative aspect-[4/3] overflow-hidden"><x-area-cover :area="$area" :index="$loop->index" /></div>
--}}
@props(['area', 'index' => 0, 'eager' => false, 'showCode' => true, 'sizes' => '(min-width: 1024px) 33vw, 85vw'])

@php
    // [sky top, sky bottom, sun, far ridge, mid ridge, near ridge]
    $palettes = [
        ['#1a2f21', '#4b7755', '#e0b07e', '#5f8a68', '#2b4b34', '#14261a'],
        ['#0f2e2c', '#3a6e64', '#ecd0ae', '#4a8478', '#24504a', '#10292a'],
        ['#33261c', '#a26a3c', '#f6e8d6', '#7a6a48', '#45402a', '#1d2016'],
        ['#1f2d1a', '#6b8a52', '#f6e8d6', '#7d9a62', '#455f34', '#1b2a16'],
        ['#26332f', '#7d958b', '#fbf5ee', '#94aca2', '#556f65', '#22322d'],
    ];
    // Each area keeps its own palette (config/areas.php); the shape varies by id.
    [$skyA, $skyB, $sun, $r1, $r2, $r3] = $palettes[$area->identity['palette'] % count($palettes)];
    $shape = (int) $area->id + $index;
    $s = ($shape * 37) % 90;           // shifts the ridges so no two covers match
    $sunX = 250 + ($shape * 53) % 110;
    $gid = 'ac'.$area->id.'-'.$index;
@endphp

@if($area->cover_image_url)
    <img src="{{ $area->cover_image_url }}" alt="" width="800" height="600" decoding="async"
         @if($area->cover_image_srcset) srcset="{{ $area->cover_image_srcset }}" sizes="{{ $sizes }}" @endif
         @if($eager) fetchpriority="high" @else loading="lazy" @endif
         class="absolute inset-0 w-full h-full object-cover transition-transform duration-700 ease-out group-hover:scale-[1.04]">
@else
    <svg class="absolute inset-0 w-full h-full transition-transform duration-700 ease-out group-hover:scale-[1.04]" viewBox="0 0 400 300"
         preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
        <defs>
            <linearGradient id="{{ $gid }}" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="{{ $skyA }}"/>
                <stop offset="1" stop-color="{{ $skyB }}"/>
            </linearGradient>
        </defs>
        <rect width="400" height="300" fill="url(#{{ $gid }})"/>
        <circle cx="{{ $sunX }}" cy="{{ 92 + $s % 30 }}" r="26" fill="{{ $sun }}" opacity="0.9"/>
        <path fill="{{ $r1 }}" opacity="0.85" d="M0 {{ 170 + $s % 20 }}C60 {{ 140 + $s % 25 }} 110 {{ 160 }} 170 {{ 128 + $s % 30 }}S310 {{ 118 + $s % 15 }} 400 {{ 140 + $s % 20 }}V300H0Z"/>
        <path fill="{{ $r2 }}" d="M0 {{ 215 - $s % 15 }}C70 {{ 190 }} 130 {{ 215 + $s % 10 }} 200 {{ 190 - $s % 20 }}S320 {{ 175 + $s % 25 }} 400 {{ 200 }}V300H0Z"/>
        <path fill="{{ $r3 }}" d="M0 {{ 255 }}C90 {{ 235 + $s % 15 }} 160 {{ 262 }} 240 {{ 242 - $s % 10 }}S350 {{ 250 }} 400 {{ 236 + $s % 15 }}V300H0Z"/>
    </svg>
    @if($showCode)
        <span class="absolute top-3 right-4 font-display font-semibold text-sm tracking-[0.2em] text-white/45 select-none" aria-hidden="true">{{ $area->code }}</span>
    @endif
@endif
