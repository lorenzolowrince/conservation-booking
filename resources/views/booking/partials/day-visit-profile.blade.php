{{--
    Day Visit: visitor profile and activity preferences (App\Support\DayVisitProfile).
    Disabled unless the booking is a day visit, so it is neither validated nor sent otherwise.
    Needs: $isDayVisit (bool, the type on first render).
--}}
@php
    $profileSections = [
        'profile' => ['Visitor profile', 'Helps us plan your visit and understand who visits the area.'],
        'activity' => ['Activity preferences', 'Optional. Tell us what you would like to do, and we will plan around it.'],
    ];
@endphp
<fieldset class="mt-8 space-y-8 min-w-0" x-show="isDayVisit()" :disabled="!isDayVisit()"
          @if(! $isDayVisit) disabled data-pre-hidden @endif>
    @foreach($profileSections as $section => [$heading, $intro])
    <div class="pt-6 border-t border-gray-100" data-profile-section="{{ $section }}">
        <h3 class="text-lg font-display font-bold text-gray-900">{{ $heading }}</h3>
        <p class="text-sm text-gray-500 mt-1 mb-5">{{ $intro }}</p>

        @if($section === 'profile')
        <p class="mb-5 text-sm rounded-xl bg-gray-50 px-4 py-3 text-gray-700">
            <span class="font-medium text-gray-900">Group size:</span>
            <span x-text="`${adults + children} (${adults} ${adults === 1 ? 'adult' : 'adults'}, ${children} ${children === 1 ? 'child' : 'children'})`"></span>
            <button type="button" class="ml-1 text-forest-700 font-medium hover:underline" @click="goTo(3)">Change</button>
        </p>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            @foreach(\App\Support\DayVisitProfile::fields($section) as $key => [$label, $type, $options, $required])
            @php
                $name = "visit_profile[$key]";
                $id = "vp_$key";
                $value = old("visit_profile.$key");
                $hint = \App\Support\DayVisitProfile::HINTS[$key] ?? null;
                $wide = $key === 'primary_purpose' || ($type === 'choice' && count($options) > 2 && $section === 'profile');
            @endphp
            <div class="{{ $wide ? 'md:col-span-2' : '' }} min-w-0" data-profile-field data-label="{{ $label }}">
                @if($type === 'choice')
                <fieldset>
                    <legend class="form-label">{{ $label }}
                        @if($required)<span class="text-red-500" aria-hidden="true">*</span>@else<span class="font-normal text-gray-500">(optional)</span>@endif
                    </legend>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ $label }}">
                        @foreach($options as $optValue => $optLabel)
                        <label class="cursor-pointer">
                            <input type="radio" name="{{ $name }}" value="{{ $optValue }}" class="peer sr-only" data-text="{{ $optLabel }}"
                                   @if($required) required @endif @checked($value === $optValue) @change="validate($event.target)">
                            <span class="inline-flex items-center rounded-full border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition
                                         hover:border-forest-400 peer-checked:border-forest-700 peer-checked:bg-forest-700 peer-checked:text-white
                                         peer-focus-visible:ring-4 peer-focus-visible:ring-forest-100">{{ $optLabel }}</span>
                        </label>
                        @endforeach
                    </div>
                </fieldset>
                @else
                <label for="{{ $id }}" class="form-label">{{ $label }}
                    @if($required)<span class="text-red-500" aria-hidden="true">*</span>@else<span class="font-normal text-gray-500">(optional)</span>@endif
                </label>
                @if($type === 'select')
                <select id="{{ $id }}" name="{{ $name }}" class="form-input" @if($required) required @endif
                        @change="validate($event.target)" @error("visit_profile.$key") aria-invalid="true" @enderror>
                    <option value="">Select</option>
                    @foreach($options as $optValue => $optLabel)
                    <option value="{{ $optValue }}" @selected($value === $optValue)>{{ $optLabel }}</option>
                    @endforeach
                </select>
                @else
                <input type="text" id="{{ $id }}" name="{{ $name }}" class="form-input" value="{{ $value }}"
                       maxlength="{{ $key === 'primary_purpose' ? 255 : 100 }}" @if($required) required @endif
                       @if($key === 'country') autocomplete="country-name" @elseif($key === 'state_region') autocomplete="address-level1" @endif
                       @blur="validate($event.target)" @input="revalidate($event.target)" @error("visit_profile.$key") aria-invalid="true" @enderror>
                @endif
                @endif
                @if($hint)<p class="form-hint">{{ $hint }}</p>@endif
                <p class="form-error" x-show="fieldErrors[@js($name)]" x-text="fieldErrors[@js($name)]" x-cloak></p>
                @error("visit_profile.$key")<p class="form-error">{{ $message }}</p>@enderror
            </div>
            @endforeach
        </div>
    </div>
    @endforeach
</fieldset>
