{{--
    Conservation-area cover: the area's photo (admin upload, or the licensed
    default in config/areas.php), filling its parent. Areas with no photo yet
    get a plain panel in the area's own colours: no illustration.
    Give the parent a size and `relative overflow-hidden`.

    <div class="relative aspect-[4/3] overflow-hidden"><x-area-cover :area="$area" /></div>
--}}
@props(['area', 'index' => 0, 'eager' => false, 'showCode' => true, 'sizes' => '(min-width: 1024px) 33vw, 85vw'])

@php
    $cover = $area->cover();
    $id = $area->identity;
@endphp

@if($cover)
    <img src="{{ $cover['url'] }}" alt="" width="800" height="600" decoding="async"
         @if($cover['srcset']) srcset="{{ $cover['srcset'] }}" sizes="{{ $sizes }}" @endif
         @if($eager) fetchpriority="high" @else loading="lazy" @endif
         style="object-position: {{ $cover['position'] }}"
         class="absolute inset-0 w-full h-full object-cover bg-forest-900 transition-[transform,filter] duration-700 ease-out
                group-hover:scale-[1.045] group-hover:brightness-[1.08]">
@else
    <div class="absolute inset-0" aria-hidden="true"
         style="background:
            radial-gradient(90% 70% at 75% 15%, color-mix(in oklab, {{ $id['accent'] }} 22%, transparent), transparent 70%),
            linear-gradient(160deg, color-mix(in oklab, {{ $id['tint'] }} 70%, #385f42) 0%, {{ $id['tint'] }} 75%)"></div>
@endif

@if($showCode && $area->code)
    <span class="absolute top-3 right-4 font-display font-semibold text-sm tracking-[0.2em] text-white/45 select-none" aria-hidden="true">{{ $area->code }}</span>
@endif
