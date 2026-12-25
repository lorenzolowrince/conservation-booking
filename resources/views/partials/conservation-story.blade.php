{{--
    "Protecting Borneo's natural heritage": the conservation story in chapters
    ($chapters from HomeController::conservationChapters, figures from live data).

    Desktop: a sticky photo on the left changes as each chapter on the right
    reaches the middle of the screen (Alpine x-intersect; CSS cross-fade, so
    no extra script). Phones and tablets: each chapter shows its own photo.
    Closes with the protected-land figure (needs $areas, $others, $stats, $maxHectares).
    Shown on the About page.
--}}
@php $total = count($chapters); @endphp
<section class="defer-render section bg-canvas" aria-labelledby="impact-heading" x-data="{ active: 0 }">
    <div class="container-page">
        <div class="grid lg:grid-cols-12 gap-6 lg:gap-14 items-end" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <div class="lg:col-span-7">
                <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Conservation</p>
                <h2 id="impact-heading" class="section-title mt-4">Protecting Borneo's natural heritage</h2>
            </div>
            <p class="lg:col-span-5 lead">
                Yayasan Sabah's Conservation Division manages some of the most biodiverse habitats on Earth. Your visit directly supports conservation, local communities and the long-term protection of these places.
            </p>
        </div>

        <div class="mt-12 lg:mt-16 grid lg:grid-cols-12 gap-x-16">
            {{-- Sticky photo (desktop) --}}
            <div class="hidden lg:block lg:col-span-6" aria-hidden="true">
                <div class="sticky top-24 h-[calc(100svh-8rem)] max-h-[46rem] rounded-[1.6rem] overflow-hidden bg-forest-950 shadow-lift">
                    @foreach($chapters as $i => $c)
                        <div class="absolute inset-0 transition-[opacity,scale] duration-[900ms] ease-out"
                             :class="active === {{ $i }} ? 'opacity-100 scale-100' : 'opacity-0 scale-[1.03]'">
                            @if($c['area'])
                                <x-area-cover :area="$c['area']" :show-code="false" sizes="46vw" />
                            @else
                                <div class="absolute inset-0 bg-gradient-to-br from-forest-800 to-forest-950"><x-contours class="text-white/[0.12]" /></div>
                            @endif
                            <div class="absolute inset-0 bg-gradient-to-t from-forest-950/80 via-forest-950/10 to-forest-950/55"></div>
                            <div class="absolute inset-x-0 bottom-0 p-7 text-white">
                                <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-sand-300">{{ $c['eyebrow'] }}</p>
                                @if($c['area'])<p class="font-display italic text-xl mt-1 text-white/90">{{ $c['area']->short_name }}</p>@endif
                            </div>
                        </div>
                    @endforeach

                    {{-- Chapter progress --}}
                    <div class="absolute top-6 left-7 right-7 flex items-center gap-4 text-white">
                        <span class="font-display text-lg tabular-nums"><span x-text="String(active + 1).padStart(2, '0')">01</span><span class="text-white/55"> / {{ str_pad($total, 2, '0', STR_PAD_LEFT) }}</span></span>
                        <span class="flex-1 flex gap-1.5">
                            @foreach($chapters as $i => $c)
                                <span class="h-0.5 flex-1 rounded-full transition-colors duration-500" :class="active >= {{ $i }} ? 'bg-sand-300' : 'bg-white/25'"></span>
                            @endforeach
                        </span>
                    </div>
                </div>
            </div>

            {{-- Chapters --}}
            <ol class="lg:col-span-6 xl:col-span-5 xl:col-start-8">
                @foreach($chapters as $i => $c)
                    <li class="py-10 first:pt-0 lg:py-0 lg:min-h-[78svh] lg:first:min-h-[60svh] flex flex-col justify-center border-b border-gray-300/70 last:border-b-0 lg:border-0
                               lg:transition-opacity lg:duration-500"
                        :class="active === {{ $i }} ? '' : 'lg:opacity-40'"
                        x-intersect.margin.-45%.0px.-45%.0px="active = {{ $i }}">
                        {{-- Phones and tablets: the chapter's own photo --}}
                        <div class="lg:hidden relative aspect-[16/10] rounded-2xl overflow-hidden bg-forest-950 mb-7" aria-hidden="true">
                            @if($c['area'])
                                <x-area-cover :area="$c['area']" :show-code="false" sizes="(min-width: 640px) 80vw, 92vw" />
                            @else
                                <div class="absolute inset-0 bg-gradient-to-br from-forest-800 to-forest-950"><x-contours class="text-white/[0.12]" /></div>
                            @endif
                        </div>

                        <div class="flex items-baseline gap-4">
                            <span class="font-display text-[2.4rem] leading-none text-earth-600/80 tabular-nums" aria-hidden="true">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                            <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-moss-700">{{ $c['eyebrow'] }}</p>
                        </div>
                        <h3 class="font-display font-semibold text-forest-950 text-[clamp(1.7rem,1.4rem+1.1vw,2.4rem)] leading-[1.08] mt-4">{{ $c['title'] }}</h3>
                        <p class="text-gray-700 text-lg leading-relaxed mt-4">{{ $c['text'] }}</p>

                        @if($c['stat'])
                            <p class="mt-7 flex items-baseline gap-3 border-t border-gray-300 pt-5">
                                <span class="font-display font-semibold text-forest-900 text-[clamp(2.2rem,1.8rem+1.4vw,3rem)] leading-none tracking-tight tabular-nums">{{ $c['stat']['value'] }}</span>
                                <span class="text-sm text-gray-600 leading-snug">{{ $c['stat']['label'] }}</span>
                            </p>
                        @endif

                        @if($c['link'])
                            <a href="{{ $c['link']['href'] }}" class="btn-tertiary mt-6 self-start">{{ $c['link']['label'] }} <x-icon name="arrow-right" class="w-4 h-4" /></a>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>

        {{-- Area sizes, from live data --}}
        <figure class="mt-16 lg:mt-24 panel p-6 sm:p-8 max-w-4xl mx-auto" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <figcaption class="flex flex-wrap items-baseline justify-between gap-2 mb-7">
                <span class="font-display font-semibold text-xl text-gray-900">Protected land by area</span>
                <span class="text-sm text-gray-500 tabular-nums">{{ number_format($stats['hectares']) }} ha in total</span>
            </figcaption>
            <ul class="space-y-4">
                @foreach($areas->sortByDesc('area_hectares') as $area)
                    @continue(! $area->area_hectares)
                    <li>
                        <div class="flex justify-between gap-3 text-sm mb-1.5">
                            <a href="{{ route('areas.show', $area->slug) }}" class="font-medium text-gray-800 hover:text-forest-700 truncate">{{ $area->short_name }}</a>
                            <span class="text-gray-500 tabular-nums shrink-0">{{ number_format($area->area_hectares) }} ha</span>
                        </div>
                        <div class="h-2 rounded-full bg-gray-100 overflow-hidden">
                            <div class="h-full rounded-full {{ $area->is_featured ? 'bg-forest-600' : 'bg-moss-500' }}" style="width: {{ round($area->area_hectares / $maxHectares * 100, 1) }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if($others->isNotEmpty())
            <p class="mt-6 flex items-center gap-4 text-xs text-gray-600">
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-2 rounded-full bg-forest-600" aria-hidden="true"></span>Conservation area</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-2 rounded-full bg-moss-500" aria-hidden="true"></span>Rehabilitation project</span>
            </p>
            @endif
        </figure>
    </div>
</section>
