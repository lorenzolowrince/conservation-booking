@extends('layouts.app')

@section('title', 'Conservation Areas — Yayasan Sabah')
@section('meta_description', "Explore Yayasan Sabah's protected rainforests, rivers and coastline in Sabah, Borneo — compare areas, wildlife, difficulty and the best time to visit.")

@php
    [$featured, $others] = $areas->partition(fn ($a) => $a->is_featured);
@endphp

@section('content')

<x-page-header eyebrow="Sabah, Malaysia" title="Our Conservation Areas"
               lead="Lowland rainforest, a lost-world basin, a hidden canyon, coast and river — each protecting irreplaceable Bornean ecosystems." />

<div class="bg-canvas">
    {{-- The five conservation areas: alternating editorial rows --}}
    <div class="container-page py-12 sm:py-16 lg:py-20">
        <ol class="space-y-16 sm:space-y-20 lg:space-y-28">
            @foreach($featured->values() as $area)
            @php($id = $area->identity)
            <li class="grid lg:grid-cols-12 gap-7 lg:gap-14 items-center {{ $loop->index >= 2 ? 'defer-render [contain-intrinsic-size:auto_720px]' : '' }}" style="--tint: {{ $id['tint'] }}"
                data-reveal x-intersect.once="$el.classList.add('is-visible')">
                <a href="{{ route('areas.show', $area->slug) }}" tabindex="-1" aria-hidden="true"
                   class="group relative block overflow-hidden rounded-2xl aspect-[4/3] lg:aspect-[5/4] shadow-soft lg:col-span-7 {{ $loop->odd ? '' : 'lg:order-2' }}">
                    <x-area-cover :area="$area" :show-code="false" :eager="$loop->first" sizes="(min-width: 1024px) 56vw, 100vw" />
                </a>

                <div class="lg:col-span-5">
                    <p class="flex items-center gap-3 text-xs font-semibold uppercase tracking-[0.16em] text-gray-600">
                        <span class="font-display text-base tracking-normal text-earth-700 tabular-nums" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span>
                        <span class="w-6 h-px bg-gray-400" aria-hidden="true"></span>{{ $id['theme'] }}
                    </p>
                    <h2 class="text-display-md font-display font-semibold text-forest-950 mt-4">
                        <a href="{{ route('areas.show', $area->slug) }}" class="hover:text-forest-700">{{ $area->name }}</a>
                    </h2>
                    @if($id['headline'])
                        <p class="font-display italic text-xl text-earth-700 mt-2">{{ $id['headline'] }}</p>
                    @endif
                    <p class="text-gray-700 leading-relaxed mt-5">{{ $area->description }}</p>

                    <dl class="mt-6 grid grid-cols-2 gap-x-6 gap-y-4 border-t border-gray-300 pt-5 text-sm">
                        <div><dt class="text-xs uppercase tracking-wider text-gray-500">Location</dt><dd class="font-medium text-gray-900 mt-0.5">{{ $area->location }}</dd></div>
                        @if($area->area_hectares)
                            <div><dt class="text-xs uppercase tracking-wider text-gray-500">Protected area</dt><dd class="font-medium text-gray-900 mt-0.5 tabular-nums">{{ number_format($area->area_hectares) }} ha</dd></div>
                        @endif
                        @if($area->best_time_to_visit)
                            <div><dt class="text-xs uppercase tracking-wider text-gray-500">Best season</dt><dd class="font-medium text-gray-900 mt-0.5">{{ $area->best_time_to_visit }}</dd></div>
                        @endif
                        @if($area->difficulty_level)
                            <div><dt class="text-xs uppercase tracking-wider text-gray-500">Difficulty</dt><dd class="font-medium text-gray-900 mt-0.5 capitalize">{{ $area->difficulty_level }}</dd></div>
                        @endif
                    </dl>

                    <div class="mt-7 flex flex-wrap gap-3">
                        <a href="{{ route('areas.show', $area->slug) }}" class="btn-primary">
                            Explore {{ $area->short_name }} <x-icon name="arrow-right" class="w-4 h-4" />
                        </a>
                        <a href="{{ route('booking.create', ['area' => $area->slug]) }}" class="btn-secondary">Book</a>
                    </div>
                </div>
            </li>
            @endforeach
        </ol>
    </div>

    {{-- Rehabilitation & restoration projects --}}
    @if($others->isNotEmpty())
    <section class="defer-render border-t border-gray-200/80 bg-paper" aria-labelledby="projects-heading">
        <div class="container-page py-14 sm:py-16 lg:py-20">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Restoration</p>
            <h2 id="projects-heading" class="section-title mt-4">Rehabilitation &amp; restoration projects</h2>
            <ul class="mt-8 grid grid-cols-1 lg:grid-cols-2 gap-5">
                @foreach($others as $area)
                <li>
                    <a href="{{ route('areas.show', $area->slug) }}" class="group card h-full flex flex-col sm:flex-row hover:shadow-lift transition-shadow duration-300">
                        <div class="relative h-44 sm:h-auto sm:w-52 shrink-0 overflow-hidden">
                            <x-area-cover :area="$area" :show-code="false" sizes="(min-width: 640px) 208px, 100vw" />
                        </div>
                        <div class="p-5 sm:p-6 flex flex-col flex-1 min-w-0">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-moss-700">{{ $area->identity['theme'] }}</p>
                            <h3 class="font-display font-semibold text-xl text-gray-900 mt-1.5 group-hover:text-forest-700 leading-snug">{{ $area->name }}</h3>
                            <p class="text-sm text-gray-600 mt-2 line-clamp-3">{{ $area->description }}</p>
                            <span class="mt-auto pt-4 text-forest-700 text-sm font-semibold inline-flex items-center gap-1">
                                View details <x-icon name="arrow-right" class="w-4 h-4 transition-transform group-hover:translate-x-0.5" />
                            </span>
                        </div>
                    </a>
                </li>
                @endforeach
            </ul>
        </div>
    </section>
    @endif
</div>

@endsection
