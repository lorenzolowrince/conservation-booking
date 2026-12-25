{{--
    Homepage journey panel, overlapping the hero. A plain GET form, so it works
    without JavaScript:
      booking open    /booking/create?area=&type=  (dates and guests are asked
                      there, against live availability)
      booking closed  /enquiry?destination=&type=  (pre-launch mode)
    It only asks for what those pages can preselect.
    Needs $bookingOpen, $bookingChoices, $enquiryPlaces (HomeController::index).
--}}
@php($field = 'form-input w-full min-h-12')

@if($bookingOpen && $bookingChoices->isNotEmpty())
<form action="{{ route('booking.create') }}" method="GET" aria-label="Start a booking"
      class="grid md:grid-cols-[1fr_1fr_auto] gap-4 items-end rounded-3xl bg-white shadow-lift ring-1 ring-forest-950/8 p-5 sm:p-6"
      x-data="{ area: '', type: '', offered: @js($bookingChoices->pluck('types', 'slug')) }">
    <div>
        <label for="journey-area" class="block text-sm font-semibold text-gray-900 mb-1.5">Where to</label>
        <select id="journey-area" name="area" required class="{{ $field }}" x-model="area"
                @change="if (type && !offered[area]?.includes(type)) type = ''">
            <option value="">Choose an area</option>
            @foreach($bookingChoices as $choice)
                <option value="{{ $choice['slug'] }}">{{ $choice['name'] }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="journey-type" class="block text-sm font-semibold text-gray-900 mb-1.5">How would you like to visit?</label>
        <select id="journey-type" name="type" class="{{ $field }}" x-model="type">
            <option value="">Not sure yet</option>
            @foreach(\App\Services\Rates\BookingPricer::TYPE_INFO as $value => $meta)
                {{-- Only the ways to visit that the chosen area offers --}}
                <option value="{{ $value }}" :hidden="area && !offered[area].includes('{{ $value }}')" :disabled="area && !offered[area].includes('{{ $value }}')">{{ $meta['label'] }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn-primary justify-center min-h-12 px-7">Start booking</button>
</form>
@else
<form action="{{ route('enquiry.create') }}" method="GET" aria-label="Start an enquiry"
      class="grid md:grid-cols-[1fr_1fr_auto] gap-4 items-end rounded-3xl bg-white shadow-lift ring-1 ring-forest-950/8 p-5 sm:p-6">
    <div>
        <label for="journey-area" class="block text-sm font-semibold text-gray-900 mb-1.5">Where to</label>
        <select id="journey-area" name="destination" class="{{ $field }}">
            <option value="">Not sure yet</option>
            @foreach($enquiryPlaces as $key => $name)
                <option value="{{ $key }}">{{ $name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="journey-type" class="block text-sm font-semibold text-gray-900 mb-1.5">What would you like to do?</label>
        <select id="journey-type" name="type" class="{{ $field }}">
            <option value="">Not sure yet</option>
            @foreach(config('site.enquiry_types') as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn-primary justify-center min-h-12 px-7">Send an enquiry</button>
</form>
@endif
