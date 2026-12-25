@extends('layouts.app')

@section('title', 'About NeoGia — Borneo Refugia Adventure')
@section('meta_description', "Borneo Refugia Adventure Sdn. Bhd., also known as NeoGia, translates Yayasan Sabah’s conservation and environmental management mandate into practical, measurable and sustainable action.")

@php($company = config('site.company'))

@section('content')

<x-page-header eyebrow="{{ $company['name'] }}" title="About Us" lead="Protecting biodiversity, restoring forests and connecting people with nature through responsible experiences and sustainable conservation initiatives." />

{{-- Who we are --}}
<section class="section bg-canvas pb-0 sm:pb-0 lg:pb-0" aria-labelledby="who-heading">
    <div class="container-page grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-16 items-start">
        <div class="lg:col-span-7">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Company overview</p>
            <h2 id="who-heading" class="text-display-lg font-display font-semibold text-forest-950 mt-5">Who <em class="italic font-normal text-earth-700">We Are</em></h2>
            {{-- Company overview from the NeoGia content brief (2026-12-15). --}}
            <div class="lead mt-6 max-w-2xl space-y-4">
                <p>{{ $company['name'] }}, also known as {{ $company['short'] }}, is a Malaysian-based company established to translate Yayasan Sabah’s conservation and environmental management mandate into practical, measurable and sustainable action.</p>
                <p>Inspired by the concept of <em>refugia</em> — natural sanctuaries that provide resilience for biodiversity — {{ $company['short'] }} integrates biodiversity conservation, forest restoration, sustainable financing and responsible nature-based experiences.</p>
                <p>Through professional governance, responsible environmental stewardship and community empowerment, we strive to create lasting environmental, social and economic value while preserving Sabah’s unique rainforest landscapes for generations to come.</p>
            </div>
            <ul class="flex flex-wrap gap-2 mt-7" aria-label="Our focus areas">
                @foreach($company['focus_areas'] as [$icon, $label])
                    <li class="inline-flex items-center gap-2 rounded-full bg-forest-50 ring-1 ring-forest-100 text-forest-800 text-sm font-medium px-3.5 py-1.5"><x-icon :name="$icon" class="w-4 h-4" />{{ $label }}</li>
                @endforeach
            </ul>
            <div class="flex flex-col min-[420px]:flex-row gap-3 mt-8">
                <a href="{{ route('destinations.index') }}" class="btn-primary justify-center">Our destinations <x-icon name="arrow-right" class="w-4 h-4" /></a>
                <a href="{{ route('services') }}" class="btn-secondary justify-center">Services &amp; capabilities</a>
            </div>
        </div>
        <div class="lg:col-span-5 rounded-2xl bg-white ring-1 ring-gray-200 p-6 sm:p-7">
            <h3 class="font-sans font-semibold text-gray-900">Our offices</h3>
            <ul class="mt-4 space-y-3">
                @foreach($company['offices'] as $o)
                <li class="flex gap-3">
                    <span class="w-10 h-10 rounded-xl bg-forest-50 ring-1 ring-forest-100 text-forest-700 flex items-center justify-center shrink-0"><x-icon name="location" class="w-5 h-5" /></span>
                    <span><span class="block text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $o['label'] }}</span><span class="block font-medium text-gray-900">{{ $o['city'] }}</span></span>
                </li>
                @endforeach
            </ul>
            <a href="{{ route('contact') }}" class="btn-tertiary mt-5">Contact details <x-icon name="arrow-right" class="w-4 h-4" /></a>
        </div>
    </div>
</section>

@include('partials.brasb.glance', ['sectionClass' => 'section bg-canvas'])

{{-- Yayasan Sabah, the parent organisation --}}
<section class="section bg-paper border-t border-gray-200/70">
    <div class="container-page grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-16 items-start">
        <div class="lg:col-span-7" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Yayasan Sabah · Conservation Division</p>
            <h2 class="text-display-lg font-display font-semibold text-forest-950 mt-5">Guardians of <em class="italic font-normal text-earth-700">Sabah's forests</em></h2>
            <p class="lead mt-6 max-w-2xl">
                Yayasan Sabah's Conservation Division is entrusted with the management and protection of some of the most ecologically significant forested areas in Borneo. Established to balance conservation with sustainable development, we oversee seven unique conservation areas covering over 200,000 hectares of pristine rainforest, coastal ecosystems, and river corridors.
            </p>
        </div>

        <dl class="lg:col-span-5 grid grid-cols-2 gap-px bg-gray-300 rounded-2xl overflow-hidden ring-1 ring-gray-300" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            @foreach([['200K+', 'Hectares protected'], ['7', 'Conservation areas'], ['500+', 'Wildlife species'], ['30+', 'Years of conservation']] as [$n, $l])
                <div class="bg-paper p-6 sm:p-7 flex flex-col-reverse gap-2">
                    <dt class="text-sm text-gray-600">{{ $l }}</dt>
                    <dd class="font-display font-semibold text-forest-900 text-[clamp(2rem,1.5rem+1.6vw,2.75rem)] leading-none tracking-tight">{{ $n }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>

@include('partials.conservation-story')

{{-- Areas --}}
<section class="pb-16 sm:pb-20 lg:pb-28 bg-paper" aria-labelledby="about-areas">
    <div class="container-page">
        <div class="flex items-end justify-between gap-6 border-b border-gray-300 pb-6">
            <h2 id="about-areas" class="section-title">Our conservation areas</h2>
            <a href="{{ route('areas.index') }}" class="btn-tertiary shrink-0 hidden sm:inline-flex">Explore all <x-icon name="arrow-right" class="w-4 h-4" /></a>
        </div>
        <ul class="divide-y divide-gray-300">
            @foreach([
                ['DVCA', 'danum-valley', 'Danum Valley Conservation Area', 'The crown jewel — 43,800 ha of ancient lowland dipterocarp forest.'],
                ['MBCA', 'maliau-basin', 'Maliau Basin Conservation Area', 'Sabah\'s Lost World — 58,840 ha of virtually untouched wilderness.'],
                ['ICCA', 'imbak-canyon', 'Imbak Canyon Conservation Area', '30,000 ha of spectacular canyon and forest ecosystems.'],
                ['SCCA', 'silam-coast', 'Silam Coast Conservation Area', 'Coastal and marine habitats along the iconic Darvel Bay.'],
                ['TRCA', 'taliwas-river', 'Taliwas River Conservation Area', 'Pristine riverine forest corridor in the Kinabatangan region.'],
                ['INFAPRO', 'infapro', 'Innoprise-FACE Foundation Project', '25,000 ha forest rehabilitation with native species.'],
                ['INIKEA', 'inikea', 'Innoprise-IKEA Forest Project', 'Corporate sustainability partnership restoring tropical forest.'],
            ] as [$code, $slug, $name, $desc])
            <li>
                <a href="{{ route('areas.show', $slug) }}" class="group grid grid-cols-[5.5rem_1fr_auto] sm:grid-cols-[7rem_1fr_auto] gap-4 items-center py-5 sm:py-6">
                    <span class="font-display font-semibold text-earth-700 tracking-[0.12em] text-sm">{{ $code }}</span>
                    <span class="min-w-0">
                        <span class="block font-display font-semibold text-lg sm:text-xl text-gray-900 group-hover:text-forest-700 transition-colors">{{ $name }}</span>
                        <span class="block text-gray-600 text-sm mt-1">{{ $desc }}</span>
                    </span>
                    <x-icon name="arrow-right" class="w-5 h-5 text-gray-400 group-hover:text-forest-700 group-hover:translate-x-1 transition" />
                </a>
            </li>
            @endforeach
        </ul>
    </div>
</section>

@include('partials.brasb.enquiry-cta', ['ctaTitle' => 'Ready to explore?', 'ctaText' => 'Plan a journey with us, or contact our team about a collaboration.'])

@endsection
