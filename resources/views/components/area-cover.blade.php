{{--
    Conservation-area cover: the uploaded photo when there is one, otherwise an
    on-brand placeholder (forest-toned gradient + contour lines + area code).
    Fills its parent, so give the parent a size and `relative overflow-hidden`.

    <div class="relative h-48 overflow-hidden"><x-area-cover :area="$area" :index="$loop->index" /></div>
--}}
@props(['area', 'index' => 0, 'eager' => false])

@php
    $tints = [
        'from-forest-900 via-forest-800 to-[#0f5132]',
        'from-[#0d3b33] via-[#14594a] to-[#1f6f50]',
        'from-[#1f3d2b] via-[#2f5d3a] to-[#4d6b34]',
        'from-[#08322a] via-[#0f5145] to-[#16695a]',
        'from-[#2d3520] via-[#47512b] to-[#2f5d3a]',
    ];
    $tint = $tints[$index % count($tints)];
@endphp

@if($area->cover_image_url)
    <img src="{{ $area->cover_image_url }}" alt="" width="800" height="520" decoding="async"
         @if($eager) fetchpriority="high" @else loading="lazy" @endif
         class="absolute inset-0 w-full h-full object-cover group-hover:scale-[1.03] transition-transform duration-700 ease-out">
    <div class="absolute inset-0 bg-gradient-to-t from-black/45 via-black/0" aria-hidden="true"></div>
@else
    <div class="absolute inset-0 bg-gradient-to-br {{ $tint }}" aria-hidden="true"></div>
    <svg class="absolute inset-0 w-full h-full text-white/10 group-hover:scale-105 transition-transform duration-700 ease-out" aria-hidden="true"
         preserveAspectRatio="none" viewBox="0 0 400 200" fill="none" stroke="currentColor">
        @for($i = 0; $i < 9; $i++)
            <path d="M-10 {{ 30 + $i * 22 + ($index % 3) * 6 }} Q 100 {{ 5 + $i * 22 }}, 200 {{ 35 + $i * 22 }} T 410 {{ 25 + $i * 22 }}"/>
        @endfor
    </svg>
    <span class="absolute bottom-3 right-4 font-display font-bold text-5xl text-white/15 tracking-tight select-none" aria-hidden="true">{{ $area->code }}</span>
@endif
