{{--
    "Explore Our Destinations". Needs $destinations (App\Support\Destinations::all()).
    That holds every active conservation area and restoration project, plus the
    destinations with no area (see App\Support\Destinations).

    Editorial layout: the first as a wide story, then the others in a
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
                <p class="lead">Ancient rainforests, conservation areas, restoration projects and local communities across Sabah. Every visit supports the people protecting them.</p>
                <a href="{{ route('enquiry.create') }}" class="btn-tertiary mt-4">
                    Not sure where to start? Tell us what you have in mind <x-icon name="arrow-right" class="w-4 h-4" />
                </a>
            </div>
        </div>

        <x-destination-story :destination="$flagship" :number="1" feature
            sizes="(min-width: 1024px) 56vw, 92vw" />

        @if($rest->isNotEmpty())
        <p class="sm:hidden mt-14 flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.16em] text-gray-600" aria-hidden="true">
            Swipe for {{ $rest->count() }} more places <x-icon name="arrow-right" class="w-4 h-4" />
        </p>
        {{-- Phones: swipeable row. Tablet and up: two columns, the right one set lower. --}}
        <ul class="mt-4 sm:mt-24 -mx-5 px-5 flex gap-5 overflow-x-auto snap-x snap-mandatory scroll-px-5 pb-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden
                   sm:mx-0 sm:px-0 sm:pb-0 sm:overflow-visible sm:grid sm:grid-cols-2 sm:gap-x-8 lg:gap-x-14 sm:gap-y-16 lg:gap-y-20">
            @foreach($rest as $d)
                <li class="w-[84%] max-w-[23rem] shrink-0 snap-start sm:w-auto sm:max-w-none {{ $loop->odd ? '' : 'sm:mt-24' }}">
                    <x-destination-story :destination="$d" :number="$loop->iteration + 1"
                        sizes="(min-width: 1024px) 42vw, (min-width: 640px) 46vw, 84vw" />
                </li>
            @endforeach
        </ul>
        @endif

        <a href="{{ route('areas.index') }}" class="btn-tertiary mt-14 sm:mt-16">
            All conservation areas &amp; projects <x-icon name="arrow-right" class="w-4 h-4" />
        </a>
    </div>
</section>
@endif
