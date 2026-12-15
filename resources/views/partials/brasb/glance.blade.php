{{-- "NeoGia at a Glance": four fact cards from config/site.php `company.glance`. --}}
@php($company = config('site.company'))
<section class="{{ $sectionClass ?? 'py-14 sm:py-16 bg-canvas' }}" aria-labelledby="glance-heading">
    <div class="container-page">
        <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3 mb-7 sm:mb-8">
            <div>
                <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>{{ $company['name'] }}</p>
                <h2 id="glance-heading" class="section-title mt-4">{{ $company['short'] }} at a Glance</h2>
            </div>
            @unless(request()->routeIs('about'))
                <a href="{{ route('about') }}" class="btn-tertiary shrink-0">About {{ $company['short'] }} <x-icon name="arrow-right" class="w-4 h-4" /></a>
            @endunless
        </div>

        <ul class="grid grid-cols-1 min-[480px]:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
            @foreach($company['glance'] as $fact)
            <li class="bg-white rounded-2xl ring-1 ring-gray-900/5 shadow-soft p-6 flex flex-col">
                <span class="w-11 h-11 rounded-xl bg-forest-50 ring-1 ring-forest-100 text-forest-700 flex items-center justify-center">
                    <x-icon :name="$fact['icon']" class="w-5 h-5" />
                </span>
                <p class="mt-5 font-display font-semibold text-forest-900 text-[clamp(1.9rem,1.5rem+1.2vw,2.5rem)] leading-none tracking-tight tabular-nums">{{ $fact['value'] }}</p>
                <h3 class="mt-2 font-sans font-semibold text-earth-800 text-sm uppercase tracking-[0.12em]">{{ $fact['label'] }}</h3>
                <p class="mt-2.5 text-sm text-gray-600 leading-relaxed">{{ $fact['text'] }}</p>
            </li>
            @endforeach
        </ul>
    </div>
</section>
