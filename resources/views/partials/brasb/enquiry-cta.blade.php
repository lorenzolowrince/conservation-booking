{{--
    "Plan Your Journey" band near the bottom of tourism pages.
    Optional: $ctaDestination (destination key or area slug) and $ctaType (enquiry type) preselect the form;
    $ctaTitle, $ctaText.
--}}
@php
    $q = array_filter(['destination' => $ctaDestination ?? null, 'type' => $ctaType ?? null]);
@endphp
<section class="defer-render relative isolate overflow-hidden bg-forest-900 text-white" aria-labelledby="journey-cta-heading">
    <div class="absolute inset-0 -z-10 bg-[radial-gradient(60%_90%_at_90%_10%,rgb(192_117_57/0.22),transparent_60%)]" aria-hidden="true"></div>
    <div class="container-page py-16 sm:py-20 grid lg:grid-cols-12 gap-8 lg:gap-16 items-center">
        <div class="lg:col-span-7">
            <h2 id="journey-cta-heading" class="text-display-md font-display font-semibold">{{ $ctaTitle ?? 'Ready to plan your journey?' }}</h2>
            <p class="text-lead text-forest-100/80 mt-4 max-w-xl">{{ $ctaText ?? 'Tell us where you would like to go, when, and with how many people. Our team in Sabah will reply with options and prices.' }}</p>
        </div>
        <div class="lg:col-span-5 flex flex-col min-[420px]:flex-row lg:flex-col xl:flex-row gap-3 lg:justify-self-end">
            <a href="{{ route('enquiry.create', $q) }}" class="btn-earth justify-center px-7 py-3.5">
                <x-icon name="calendar" class="w-5 h-5" /> Plan Your Journey
            </a>
            <a href="{{ route('enquiry.create', array_merge($q, ['type' => $q['type'] ?? 'general'])) }}" class="btn-on-dark justify-center px-7 py-3.5">
                <x-icon name="mail" class="w-5 h-5" /> Make an Enquiry
            </a>
        </div>
    </div>
</section>
