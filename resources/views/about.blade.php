@extends('layouts.app')

@section('title', 'About — Yayasan Sabah Conservation Division')
@section('meta_description', "Yayasan Sabah's Conservation Division protects some of Borneo's most ecologically significant rainforest, coastal and river habitats across seven conservation areas.")

@section('content')

<x-page-header eyebrow="Conservation Division" title="About Yayasan Sabah" lead="Protecting the Heart of Borneo — for wildlife, for communities, and for the generations who will inherit these forests." />

{{-- Mission --}}
<section class="section bg-canvas">
    <div class="container-page grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-16 items-start">
        <div class="lg:col-span-7" data-reveal x-intersect.once="$el.classList.add('is-visible')">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Our mission</p>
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

{{-- Areas --}}
<section class="pb-16 sm:pb-20 lg:pb-28 bg-canvas" aria-labelledby="about-areas">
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

{{-- CTA --}}
<section class="relative isolate overflow-hidden bg-forest-900 text-white">
    <div class="absolute inset-0 -z-10 bg-[radial-gradient(60%_90%_at_90%_10%,rgb(192_117_57/0.22),transparent_60%)]" aria-hidden="true"></div>
    <div class="container-page py-16 sm:py-20 text-center">
        <h2 class="text-display-md font-display font-semibold">Ready to explore?</h2>
        <p class="text-lead text-forest-100/80 mt-4 max-w-xl mx-auto">Book your conservation experience and contribute to protecting Borneo's natural heritage.</p>
        <a href="{{ route('booking.create') }}" class="btn-earth mt-8">Book a conservation visit <x-icon name="arrow-right" class="w-4 h-4" /></a>
    </div>
</section>

@endsection
