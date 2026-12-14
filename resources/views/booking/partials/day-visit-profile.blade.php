{{--
    Day Visit: visitor profile and activity preferences (App\Support\DayVisitProfile).
    Disabled unless the booking is a day visit, so it is neither validated nor sent otherwise.
    Needs: $isDayVisit (bool, the type on first render).
--}}
@php
    $profileSections = [
        'profile' => ['About your visit', 'Helps us plan your visit and understand who visits the area.'],
        'activity' => ['Activity preferences', 'Optional. Tell us what you would like to do, and we will plan around it.'],
    ];
@endphp
<fieldset class="mt-8 space-y-8 min-w-0" x-show="isDayVisit()" :disabled="!isDayVisit()"
          @if(! $isDayVisit) disabled data-pre-hidden @endif
          x-data="{ purpose: @js(old('visit_profile.visit_purpose', '')) }">
    @foreach($profileSections as $section => [$heading, $intro])
    <div class="pt-6 border-t border-gray-100" data-profile-section="{{ $section }}">
        <h3 class="text-lg font-display font-bold text-gray-900">{{ $heading }}</h3>
        <p class="text-sm text-gray-500 mt-1 mb-5">{{ $intro }}</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            @foreach(\App\Support\DayVisitProfile::asked($section) as $key => $field)
                @include('booking.partials.day-visit-field')
            @endforeach
        </div>
    </div>
    @endforeach
</fieldset>
