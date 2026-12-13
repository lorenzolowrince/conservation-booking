{{--
    "Our Services & Capabilities" (config/site.php `services`), for corporate
    and institutional visitors. $servicesPage = true on /services (no link to itself).
--}}
<section id="services" class="section bg-paper border-y border-gray-200/70 scroll-mt-20" aria-labelledby="services-heading">
    <div class="container-page">
        <div class="grid lg:grid-cols-12 gap-6 lg:gap-16 items-end">
            <div class="lg:col-span-7">
                <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>For organisations &amp; partners</p>
                <h2 id="services-heading" class="section-title mt-4">Our Services &amp; Capabilities</h2>
            </div>
            <p class="lg:col-span-5 text-gray-600 leading-relaxed">
                As a wholly-owned company of Yayasan Sabah, {{ config('site.company.short') }} works with corporate organisations, educational and research institutions, tourism partners and local communities.
            </p>
        </div>

        <ul class="mt-10 grid sm:grid-cols-2 lg:grid-cols-3 border-t border-l border-gray-200 bg-white rounded-2xl overflow-hidden ring-1 ring-gray-200">
            @foreach(config('site.services') as $s)
            <li class="border-r border-b border-gray-200 p-6 sm:p-7 flex flex-col">
                <span class="w-11 h-11 rounded-xl bg-forest-900 text-sand-200 flex items-center justify-center">
                    <x-icon :name="$s['icon']" class="w-5 h-5" />
                </span>
                <h3 class="mt-5 font-sans font-semibold text-gray-900 text-lg">{{ $s['title'] }}</h3>
                <p class="mt-2 text-sm text-gray-600 leading-relaxed">{{ $s['text'] }}</p>
                @if(! empty($s['routes']))
                    <ul class="mt-4 flex flex-wrap gap-1.5" aria-label="Destinations served from Lahad Datu">
                        @foreach($s['routes'] as $r)
                            <li class="rounded-full bg-forest-50 ring-1 ring-forest-100 px-2.5 py-0.5 text-xs text-forest-800">{{ $r }}</li>
                        @endforeach
                    </ul>
                @endif
                <a href="{{ route('enquiry.create', ['type' => $s['enquiry']]) }}" class="mt-auto pt-5 inline-flex items-center gap-1.5 text-sm font-semibold text-forest-700 hover:text-forest-900">
                    Make an Enquiry<span class="sr-only"> about {{ $s['title'] }}</span> <x-icon name="arrow-right" class="w-4 h-4" />
                </a>
            </li>
            @endforeach
        </ul>

        <div class="mt-10 flex flex-col min-[420px]:flex-row gap-3">
            <a href="{{ route('enquiry.create', ['type' => 'collaboration']) }}" class="btn-primary justify-center">
                <x-icon name="users" class="w-5 h-5" /> Contact Our Team
            </a>
            @empty($servicesPage)
                <a href="{{ route('services') }}" class="btn-secondary justify-center">Explore Our Capabilities <x-icon name="arrow-right" class="w-4 h-4" /></a>
            @endempty
        </div>
    </div>
</section>
