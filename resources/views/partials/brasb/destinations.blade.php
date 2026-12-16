{{--
    "Explore Our Destinations". Needs $destinations (App\Support\Destinations::all()).
    Optional: $moreAreas (other active conservation areas, shown as a compact list),
    $headingTag (h1 on the Destinations page would come from the page header, so h2 here).

    Editorial layout: the flagship as a wide story, then the others in a
    staggered two-column spread (a swipeable row on phones). Scroll reveals
    and the slow photo drift: resources/js/stories.js (data-story-*).
--}}
@if($destinations->isNotEmpty())
@php [$flagship, $rest] = [$destinations->first(), $destinations->slice(1)->values()]; @endphp
<section id="destinations" class="section bg-canvas scroll-mt-20 overflow-x-clip" aria-labelledby="destinations-heading" data-story-section>
    <div class="container-page">
        <div class="grid lg:grid-cols-12 gap-6 lg:gap-14 items-end mb-12 sm:mb-16" data-story-text>
            <div class="lg:col-span-7">
                <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>For travellers</p>
                <h2 id="destinations-heading" class="section-title mt-4">Explore Our Destinations</h2>
            </div>
            <div class="lg:col-span-5">
                <p class="lead">Rainforest lodges, conservation areas and local communities across Sabah. Every visit supports the people protecting them.</p>
                <a href="{{ route('enquiry.create') }}" class="btn-tertiary mt-4">
                    Not sure where to start? Tell us what you have in mind <x-icon name="arrow-right" class="w-4 h-4" />
                </a>
            </div>
        </div>

        <x-destination-story :destination="$flagship" :number="1" feature
            sizes="(min-width: 1024px) 56vw, 92vw" />

        @if($rest->isNotEmpty())
        {{-- Phones: swipeable row. Tablet and up: two columns, the right one set lower. --}}
        <ul class="mt-16 sm:mt-24 -mx-5 px-5 flex gap-5 overflow-x-auto snap-x snap-mandatory scroll-px-5 pb-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden
                   sm:mx-0 sm:px-0 sm:pb-0 sm:overflow-visible sm:grid sm:grid-cols-2 sm:gap-x-8 lg:gap-x-14 sm:gap-y-16 lg:gap-y-20">
            @foreach($rest as $d)
                <li class="w-[84%] max-w-[23rem] shrink-0 snap-start sm:w-auto sm:max-w-none {{ $loop->odd ? '' : 'sm:mt-24' }}">
                    <x-destination-story :destination="$d" :number="$loop->iteration + 1"
                        sizes="(min-width: 1024px) 42vw, (min-width: 640px) 46vw, 84vw" />
                </li>
            @endforeach
        </ul>
        @endif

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
