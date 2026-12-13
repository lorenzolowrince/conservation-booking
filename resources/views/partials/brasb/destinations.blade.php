{{--
    "Explore Our Destinations". Needs $destinations (App\Support\Destinations::all()).
    Optional: $moreAreas (other active conservation areas, shown as a compact list),
    $headingTag (h1 on the Destinations page would come from the page header, so h2 here).
--}}
@if($destinations->isNotEmpty())
<section id="destinations" class="section bg-canvas scroll-mt-20" aria-labelledby="destinations-heading">
    <div class="container-page">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8 sm:mb-10">
            <div class="max-w-2xl">
                <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>For travellers</p>
                <h2 id="destinations-heading" class="section-title mt-4">Explore Our Destinations</h2>
                <p class="lead mt-4">Rainforest lodges, conservation areas and local communities across Sabah. Pick a place to see more, or tell us what you have in mind.</p>
            </div>
            <a href="{{ route('enquiry.create') }}" class="btn-earth shrink-0 self-start sm:self-auto">
                <x-icon name="calendar" class="w-5 h-5" /> Plan Your Journey
            </a>
        </div>

        {{-- Phones: swipeable row. Tablet: 2 columns. Desktop: the flagship large. --}}
        <ul class="-mx-5 px-5 flex gap-4 overflow-x-auto snap-x snap-mandatory scroll-px-5 pb-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden
                   sm:mx-0 sm:px-0 sm:pb-0 sm:overflow-visible sm:grid sm:grid-cols-2 sm:gap-5
                   lg:grid-cols-12 lg:auto-rows-[18.5rem] lg:gap-6">
            @foreach($destinations as $d)
                @php
                    $span = match ($loop->index) {
                        0 => 'sm:col-span-2 lg:col-span-7 lg:row-span-2',
                        1, 2 => 'lg:col-span-5',
                        default => $loop->count === 5 ? 'lg:col-span-6' : 'lg:col-span-4',
                    };
                @endphp
                <li class="w-[85%] max-w-[22rem] shrink-0 snap-start sm:w-auto sm:max-w-none {{ $span }}">
                    <x-destination-card :destination="$d" :large="$loop->first"
                        :sizes="$loop->first ? '(min-width: 1024px) 58vw, (min-width: 640px) 92vw, 85vw' : '(min-width: 1024px) 42vw, (min-width: 640px) 46vw, 85vw'"
                        class="h-full aspect-[4/5] sm:aspect-[4/3] {{ $loop->first ? 'sm:aspect-[16/9]' : '' }} lg:aspect-auto" />
                </li>
            @endforeach
        </ul>

        @if(isset($moreAreas) && $moreAreas->isNotEmpty())
        <div class="mt-14 sm:mt-16">
            <h3 class="font-sans text-xs font-semibold uppercase tracking-[0.16em] text-gray-600">More conservation areas &amp; restoration projects</h3>
            <ul class="mt-5 grid sm:grid-cols-2 gap-4 sm:gap-5">
                @foreach($moreAreas as $area)
                <li>
                    <a href="{{ route('areas.show', $area->slug) }}" class="group panel flex gap-4 sm:gap-5 p-3 pr-5 hover:shadow-lift transition-shadow duration-300">
                        <div class="relative w-24 sm:w-32 shrink-0 aspect-square rounded-xl overflow-hidden">
                            <x-area-cover :area="$area" :show-code="false" sizes="128px" />
                        </div>
                        <div class="min-w-0 self-center">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-moss-700">{{ $area->identity['theme'] }}</p>
                            <p class="font-display font-semibold text-lg text-gray-900 mt-1 group-hover:text-forest-700">{{ $area->short_name }}</p>
                            <p class="text-sm text-gray-600 mt-1 line-clamp-2">{{ $area->description }}</p>
                        </div>
                    </a>
                </li>
                @endforeach
            </ul>
        </div>
        @endif

        <a href="{{ route('areas.index') }}" class="btn-tertiary mt-8">
            All conservation areas <x-icon name="arrow-right" class="w-4 h-4" />
        </a>
    </div>
</section>
@endif
