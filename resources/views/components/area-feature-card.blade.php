{{--
    Image-led card for one of the five conservation areas. Fills its parent's
    height; the parent sets the size (aspect or grid row).

    <x-area-feature-card :area="$area" large class="aspect-[4/5]" />
--}}
@props(['area', 'large' => false, 'sizes' => '(min-width: 1024px) 40vw, 85vw', 'headingLevel' => 'h3'])

@php($id = $area->identity)

<a href="{{ route('areas.show', $area->slug) }}"
   {{ $attributes->merge(['class' => 'group relative isolate flex flex-col justify-end overflow-hidden rounded-2xl bg-forest-950 text-white shadow-soft ring-1 ring-black/10 transition-shadow duration-300 hover:shadow-lift']) }}
   style="--tint: {{ $id['tint'] }}; --accent: {{ $id['accent'] }}">
    <div class="absolute inset-0 -z-10">
        <x-area-cover :area="$area" :show-code="false" :sizes="$sizes" />
    </div>
    <div class="area-scrim absolute inset-0 -z-10" aria-hidden="true"></div>

    <div class="p-5 sm:p-6 {{ $large ? 'lg:p-9' : '' }}">
        <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-(--accent)">{{ $id['theme'] }}</p>
        <{{ $headingLevel }} class="font-display font-semibold leading-[1.08] mt-2 {{ $large ? 'text-2xl sm:text-3xl lg:text-[2.6rem]' : 'text-2xl sm:text-[1.7rem]' }}">
            {{ $area->short_name }}
        </{{ $headingLevel }}>
        <p class="text-white/80 text-sm leading-relaxed mt-2.5 line-clamp-2 {{ $large ? 'lg:text-base lg:max-w-lg lg:line-clamp-3' : 'max-w-md' }}">{{ $area->description }}</p>

        <div class="flex items-center justify-between gap-3 mt-5 pt-4 border-t border-white/20 text-sm">
            <span class="text-white/75 truncate">
                @if($area->packages_min_price_per_person)
                    From <span class="font-semibold text-white">RM {{ number_format($area->packages_min_price_per_person, 0) }}</span>
                @else
                    {{ $area->location }}
                @endif
            </span>
            <span class="inline-flex items-center gap-1.5 shrink-0 rounded-full bg-white/15 ring-1 ring-white/30 backdrop-blur-sm px-3.5 py-1.5 font-semibold
                         transition-colors duration-300 group-hover:bg-white group-hover:text-forest-950">
                Explore <x-icon name="arrow-right" class="w-4 h-4 transition-transform duration-300 group-hover:translate-x-0.5" />
            </span>
        </div>
    </div>
</a>
