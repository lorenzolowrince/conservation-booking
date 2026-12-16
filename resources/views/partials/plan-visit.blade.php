{{--
    Homepage "Begin Your Borneo Journey": a guided start to a booking.
      1. Destination: photo tiles of every area that takes bookings.
      2. Experience: only the booking types that area offers
         (BookingPricer::offeredTypes), with what happens next for each.
    "Start booking" opens the booking form at /booking/create?area=&type=,
    which asks for dates, guests and live availability in the way each
    booking type needs (see BookingController::create for the step it opens on).

    Needs $bookingChoices (HomeController::index). Without JavaScript both
    steps simply show one after the other and the form still submits.
--}}
@php
    $typeInfo = \App\Services\Rates\BookingPricer::TYPE_INFO;
    $nextSteps = [
        'package' => ['Choose your package, and your room type where offered', 'Pick your dates on the live availability calendar and add your guests', 'Add your contact details and send your request'],
        'accommodation_only' => ['Choose where you would like to stay', 'Pick your dates on the live availability calendar and add your guests', 'Add your contact details and send your request'],
        'day_trip' => ['Pick your visit date and the number of visitors in each age group', 'Tell us a little about your visit', 'Review and send your request'],
        'customised' => ['Pick your dates and add each guest with their MyKad or passport', 'Build your tour: stay, meals, guides and activities', 'See your estimated quotation and send your request'],
    ];
    $clientChoices = $bookingChoices->map(fn ($c) => collect($c)->only(['slug', 'name', 'types'])->all());
@endphp

<form action="{{ route('booking.create') }}" method="GET"
      class="journey-panel relative bg-[#fbf9f4] rounded-[1.75rem] shadow-lift ring-1 ring-forest-950/8 overflow-hidden"
      x-data="planVisit(@js($clientChoices), @js(collect($typeInfo)->map(fn ($t) => $t['label'])))">

    {{-- Header + progress --}}
    <div class="px-5 pt-6 sm:px-8 sm:pt-8 flex flex-col lg:flex-row lg:items-end lg:justify-between gap-5">
        <div class="max-w-xl">
            <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Plan your visit</p>
            <h2 id="plan-visit" class="font-display font-semibold text-forest-950 text-[clamp(1.6rem,1.3rem+1.2vw,2.25rem)] leading-tight mt-3">Begin Your Borneo Journey</h2>
            <p class="text-gray-600 mt-2">Discover extraordinary places, immersive experiences and meaningful connections with nature.</p>
        </div>

        <ol class="flex items-center gap-2 text-xs font-semibold shrink-0" aria-label="Booking progress">
            @foreach([1 => 'Destination', 2 => 'Experience', 3 => 'Dates & details'] as $n => $label)
                <li class="flex items-center gap-2" :aria-current="step === {{ $n }} ? 'step' : null">
                    <span class="journey-dot" :class="step > {{ $n }} ? 'is-done' : (step === {{ $n }} ? 'is-current' : '')">
                        <span x-show="step <= {{ $n }}">{{ $n }}</span>
                        <x-icon name="check" class="w-3.5 h-3.5" x-show="step > {{ $n }}" x-cloak />
                    </span>
                    <span :class="step === {{ $n }} ? 'text-forest-900' : 'text-gray-500'">{{ $label }}</span>
                    @unless($loop->last)<span class="hidden sm:block w-8 h-px bg-gray-300" aria-hidden="true"></span>@endunless
                </li>
            @endforeach
        </ol>
    </div>

    <p class="sr-only" aria-live="polite" x-text="announce"></p>

    {{-- Step 1: destination --}}
    <fieldset class="px-5 sm:px-8 pt-6" x-show="step === 1"
              x-transition:enter="transition duration-500 ease-out" x-transition:enter-start="opacity-0 translate-y-2">
        <legend class="sr-only">Choose a destination</legend>
        <p class="text-sm font-semibold text-gray-900 mb-3" aria-hidden="true">1. Where would you like to go?</p>
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-[repeat(auto-fill,minmax(12.5rem,1fr))] gap-3 sm:gap-4">
            @foreach($bookingChoices as $choice)
                <label class="journey-tile group" @pointerdown="pointer = true"
                       style="--i: {{ $loop->index }}">
                    <input type="radio" name="area" value="{{ $choice['slug'] }}" class="sr-only" x-model="area" @change="pickArea()" required>
                    <x-area-cover :area="$choice['area']" :show-code="false" sizes="(min-width: 1280px) 16vw, (min-width: 768px) 30vw, 46vw" />
                    <span class="absolute inset-0 bg-gradient-to-t from-forest-950/85 via-forest-950/25 to-transparent" aria-hidden="true"></span>
                    <span class="journey-check" aria-hidden="true"><x-icon name="check" class="w-3.5 h-3.5" /></span>
                    <span class="absolute inset-x-0 bottom-0 p-3 sm:p-4 text-white">
                        <span class="block font-display font-semibold text-[15px] sm:text-lg leading-snug">{{ $choice['name'] }}</span>
                        @if($choice['location'])
                            <span class="mt-0.5 flex items-center gap-1 text-xs text-white/80"><x-icon name="location" class="w-3.5 h-3.5 shrink-0" />{{ $choice['location'] }}</span>
                        @endif
                    </span>
                </label>
            @endforeach
        </div>
    </fieldset>

    {{-- Step 2: experience --}}
    <div class="px-5 sm:px-8 pt-6" x-show="step === 2" x-cloak
         x-transition:enter="transition duration-500 ease-out" x-transition:enter-start="opacity-0 translate-y-2">
        {{-- The chosen destination --}}
        @foreach($bookingChoices as $choice)
            <template x-if="area === @js($choice['slug'])">
                <div class="flex gap-4 sm:gap-5 items-start rounded-2xl bg-white ring-1 ring-gray-900/5 p-3 pr-4 sm:pr-5">
                    <div class="relative w-16 h-16 sm:w-28 sm:h-24 shrink-0 rounded-xl overflow-hidden">
                        <x-area-cover :area="$choice['area']" :show-code="false" sizes="112px" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-moss-700">{{ $choice['theme'] ?? 'Destination' }}</p>
                        <p class="font-display font-semibold text-lg sm:text-xl text-forest-950 leading-snug">{{ $choice['name'] }}</p>
                        @if($choice['location'])<p class="text-xs text-gray-500 flex items-center gap-1 mt-0.5"><x-icon name="location" class="w-3.5 h-3.5" />{{ $choice['location'] }}</p>@endif
                        <p class="hidden sm:block text-sm text-gray-600 mt-1.5 line-clamp-2">{{ $choice['summary'] }}</p>
                    </div>
                    <button type="button" class="btn-tertiary text-sm shrink-0 self-start sm:self-center min-h-11 px-1" @click="go(1)">Change</button>
                </div>
            </template>
        @endforeach

        <fieldset class="mt-6">
            <legend class="text-sm font-semibold text-gray-900 mb-3">2. How would you like to visit?</legend>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3"
                 :class="{ 'lg:grid-cols-3': types.length === 3, 'lg:grid-cols-4': types.length >= 4 }">
                @foreach($typeInfo as $value => $meta)
                    <label class="journey-type group flex items-start gap-4 sm:block" x-show="types.includes('{{ $value }}')">
                        <input type="radio" name="type" value="{{ $value }}" class="sr-only" x-model="type"
                               :disabled="!types.includes('{{ $value }}')" required>
                        <span class="journey-check" aria-hidden="true"><x-icon name="check" class="w-3.5 h-3.5" /></span>
                        <span class="journey-type-icon shrink-0"><x-icon :name="$meta['icon']" class="w-5 h-5" /></span>
                        <span class="block min-w-0 pr-6 sm:pr-0">
                            <span class="block font-semibold text-gray-900 sm:mt-3">{{ $meta['label'] }}</span>
                            <span class="block text-sm text-gray-600 mt-1">{{ $meta['desc'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        {{-- What happens next, for the chosen type --}}
        @foreach($nextSteps as $value => $steps)
            <div class="mt-5 rounded-2xl border border-dashed border-forest-200 bg-forest-50/50 px-4 py-4 sm:px-5" x-show="type === '{{ $value }}'" x-cloak
                 x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="opacity-0">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-forest-800">What happens next</p>
                <ol class="mt-3 grid gap-2.5 sm:grid-cols-3 sm:gap-4">
                    @foreach($steps as $i => $text)
                        <li class="flex gap-2.5 text-sm text-gray-700">
                            <span class="w-6 h-6 shrink-0 rounded-full bg-white ring-1 ring-forest-200 text-forest-800 text-xs font-semibold flex items-center justify-center">{{ $i + 1 }}</span>
                            <span>{{ $text }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endforeach
    </div>

    {{-- Footer --}}
    <div class="mt-6 px-5 sm:px-8 py-5 border-t border-forest-950/8 bg-white/60 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3">
        <p class="text-xs text-gray-600 flex items-start gap-2 text-left">
            <x-icon name="shield" class="w-4 h-4 text-forest-700 shrink-0 mt-px" />
            <span>No payment required at this stage. Our team will review and confirm your booking request.</span>
        </p>
        <div class="flex gap-2 shrink-0">
            {{-- Without JavaScript: send the destination; the booking form asks the rest. --}}
            <noscript><button type="submit" class="btn-primary justify-center py-3.5 px-8">Start booking</button></noscript>
            <button type="button" class="btn-secondary justify-center py-3.5" x-show="step === 2" x-cloak @click="go(1)">
                <x-icon name="arrow-left" class="w-4 h-4" /> Back
            </button>
            <button type="button" class="btn-primary flex-1 sm:flex-none justify-center py-3.5 sm:px-8" x-show="step === 1" x-cloak
                    @click="area ? go(2) : (announce = 'Choose a destination first.')" :aria-disabled="!area" :class="!area && 'opacity-50'">
                Continue <x-icon name="arrow-right" class="w-4 h-4" />
            </button>
            <button type="submit" class="btn-primary flex-1 sm:flex-none justify-center py-3.5 sm:px-8 whitespace-nowrap" x-show="step === 2"
                    :disabled="!type" :class="!type && 'opacity-50 cursor-not-allowed'">
                Start booking <x-icon name="arrow-right" class="w-4 h-4" />
            </button>
        </div>
    </div>
</form>

@push('scripts')
<script>
function planVisit(choices, labels) {
    return {
        choices, labels,
        step: 1,
        area: '',
        type: '',
        pointer: false,
        announce: '',
        get choice() { return this.choices.find((c) => c.slug === this.area) || null; },
        get types() { return this.choice ? this.choice.types : []; },
        pickArea() {
            if (!this.types.includes(this.type)) this.type = this.types.length === 1 ? this.types[0] : '';
            // A tap or click moves straight on; keyboard users press Continue.
            if (this.pointer) setTimeout(() => this.go(2), 260);
            this.pointer = false;
        },
        go(n) {
            if (n === 2 && !this.area) return;
            this.step = n;
            this.announce = n === 2
                ? `${this.choice.name}. Ways to visit: ${this.types.map((t) => this.labels[t]).join(', ')}.`
                : 'Choose a destination.';
            this.$nextTick(() => {
                const top = this.$root.getBoundingClientRect().top;
                if (top < 72) window.scrollBy({ top: top - 88, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
                this.$root.querySelector(n === 2 ? '[name=type]:not([disabled])' : '[name=area]:checked, [name=area]')?.focus({ preventScroll: true });
            });
        },
    };
}
</script>
@endpush
