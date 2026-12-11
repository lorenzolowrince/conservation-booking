@extends('layouts.app')

@section('title', 'Conservation Areas — Yayasan Sabah')
@section('meta_description', "Explore Yayasan Sabah's protected rainforests, rivers and coastline in Sabah, Borneo — compare areas, wildlife, difficulty and the best time to visit.")

@section('content')

{{-- Page header --}}
<header class="relative overflow-hidden bg-forest-950 pt-28 pb-14 md:pb-16">
    <div class="absolute -top-32 right-0 w-[30rem] h-[30rem] bg-forest-600/20 rounded-full blur-3xl pointer-events-none" aria-hidden="true"></div>
    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <div class="inline-flex items-center gap-2 text-forest-300 text-xs font-semibold uppercase tracking-[0.14em] mb-4">
            <span class="w-6 h-px bg-forest-400" aria-hidden="true"></span>
            Sabah, Malaysia
            <span class="w-6 h-px bg-forest-400" aria-hidden="true"></span>
        </div>
        <h1 class="text-[clamp(2rem,1.4rem+2.8vw,3rem)] leading-tight font-display font-bold text-white text-balance">Our Conservation Areas</h1>
        <p class="text-forest-100/80 max-w-2xl mx-auto text-base sm:text-lg mt-4 text-pretty">
            {{ $areas->count() }} distinct wilderness destinations, each protecting irreplaceable Bornean ecosystems and offering extraordinary wildlife encounters.
        </p>
    </div>
</header>

<div class="bg-canvas">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 md:py-16">
        <ul class="grid grid-cols-1 lg:grid-cols-2 gap-5 md:gap-6">
            @foreach($areas as $area)
            <li data-reveal x-intersect.once="$el.classList.add('is-visible')" style="transition-delay: {{ ($loop->index % 2) * 70 }}ms">
                <a href="{{ route('areas.show', $area->slug) }}"
                   class="group card h-full flex flex-col sm:flex-row hover:-translate-y-0.5 transition-[transform,box-shadow] duration-300">
                    <div class="relative h-40 sm:h-auto sm:w-48 md:w-56 shrink-0 overflow-hidden">
                        <x-area-cover :area="$area" :index="$loop->index" />
                        <span class="absolute top-3 left-3 bg-white/90 text-forest-900 text-[11px] font-bold px-2 py-0.5 rounded-full">{{ $area->code }}</span>
                    </div>

                    <div class="p-5 sm:p-6 flex flex-col flex-1 min-w-0">
                        <div class="flex items-start justify-between gap-3">
                            <h2 class="font-display font-bold text-lg sm:text-xl text-gray-900 group-hover:text-forest-700 transition-colors leading-snug">
                                {{ $area->name }}
                            </h2>
                            @if($area->difficulty_level)
                                <span class="badge bg-forest-50 text-forest-800 ring-1 ring-forest-200 shrink-0 capitalize">{{ $area->difficulty_level }}</span>
                            @endif
                        </div>

                        <p class="text-sm mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-gray-600">
                            <span class="inline-flex items-center gap-1 text-forest-700">
                                <x-icon name="location" class="w-4 h-4 shrink-0" />{{ $area->location }}
                            </span>
                            @if($area->area_hectares)
                                <span class="text-gray-500 tabular-nums">· {{ number_format($area->area_hectares) }} ha</span>
                            @endif
                        </p>

                        <p class="text-gray-600 text-sm line-clamp-2 mt-3">{{ $area->description }}</p>

                        @if($area->highlights)
                        <ul class="mt-4 flex flex-wrap gap-1.5" aria-label="Highlights">
                            @foreach(array_slice($area->highlights, 0, 3) as $highlight)
                                <li class="bg-gray-100 text-gray-700 text-xs px-2.5 py-1 rounded-full">{{ $highlight }}</li>
                            @endforeach
                            @if(count($area->highlights) > 3)
                                <li class="bg-gray-100 text-gray-600 text-xs px-2.5 py-1 rounded-full">+{{ count($area->highlights) - 3 }} more</li>
                            @endif
                        </ul>
                        @endif

                        <div class="mt-auto pt-5 flex items-center justify-between gap-3">
                            @if($area->best_time_to_visit)
                                <span class="text-xs text-gray-500 flex items-center gap-1 min-w-0">
                                    <x-icon name="calendar" class="w-3.5 h-3.5 shrink-0" />
                                    <span class="truncate">Best: {{ $area->best_time_to_visit }}</span>
                                </span>
                            @endif
                            <span class="text-forest-700 text-sm font-semibold flex items-center gap-1 ml-auto shrink-0">
                                View details
                                <x-icon name="chevron-right" class="w-4 h-4 group-hover:translate-x-0.5 transition-transform" />
                            </span>
                        </div>
                    </div>
                </a>
            </li>
            @endforeach
        </ul>
    </div>
</div>

@endsection
