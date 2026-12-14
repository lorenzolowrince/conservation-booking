{{--
    One Day Visit question (App\Support\DayVisitProfile::FIELDS).
    Needs: $key, $field ([label, type, options, required, section]).
    Country / state use Alpine state `country` and `state` from day-visit-contact;
    the purpose pair uses `purpose` from day-visit-profile.
--}}
@php
    [$label, $type, $options, $required] = $field;
    $name = "visit_profile[$key]";
    $id = "vp_$key";
    $value = old("visit_profile.$key");
    $hint = \App\Support\DayVisitProfile::HINTS[$key] ?? null;
    $wide = $key === 'purpose_other';
@endphp
<div class="{{ $wide ? 'md:col-span-2' : '' }} min-w-0" data-profile-field data-label="{{ $label }}"
     @if($key === 'purpose_other') x-show="purpose === 'other'" @endif>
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
    <label @if($type === 'state') :for="country === 'MY' ? 'vp_state_region' : 'vp_state_region_text'" @endif for="{{ $id }}" class="form-label">
        {{ $key === 'purpose_other' ? 'Please describe your purpose' : $label }}
        @if($required || $key === 'purpose_other')<span class="text-red-500" aria-hidden="true">*</span>@else<span class="font-normal text-gray-500">(optional)</span>@endif
    </label>

    @if($type === 'country')
    <select id="{{ $id }}" name="{{ $name }}" class="form-input" required x-model="country"
            @change="touched = true; validate($event.target)" @error("visit_profile.$key") aria-invalid="true" @enderror>
        <option value="">Select country</option>
        @foreach(\App\Support\Countries::all() as $code => $countryName)
        <option value="{{ $code }}" @selected($value === $code)>{{ $countryName }}</option>
        @if($loop->first)<option disabled>──────────</option>@endif
        @endforeach
    </select>

    @elseif($type === 'state')
    <select id="{{ $id }}" name="{{ $name }}" class="form-input" required x-model="state"
            x-show="country === 'MY'" :disabled="country !== 'MY'" @change="validate($event.target)">
        <option value="">Select state</option>
        @foreach(\App\Support\Countries::MALAYSIAN_STATES as $st)
        <option value="{{ $st }}" @selected($value === $st)>{{ $st }}</option>
        @endforeach
    </select>
    <input type="text" id="{{ $id }}_text" name="{{ $name }}" class="form-input" required maxlength="100" x-model="state"
           x-show="country !== 'MY'" :disabled="country === 'MY'" autocomplete="address-level1"
           @blur="validate($event.target)" @input="revalidate($event.target)">
    <p class="form-hint" x-show="residency()" x-cloak>Residency: <span class="font-medium text-gray-700" x-text="residency()"></span></p>

    @elseif($type === 'select')
    <select id="{{ $id }}" name="{{ $name }}" class="form-input" @if($required) required @endif
            @if($key === 'visit_purpose') x-model="purpose" @endif
            @change="validate($event.target)" @error("visit_profile.$key") aria-invalid="true" @enderror>
        <option value="">Select</option>
        @foreach($options as $optValue => $optLabel)
        <option value="{{ $optValue }}" @selected($value === $optValue)>{{ $optLabel }}</option>
        @endforeach
    </select>

    @else
    <input type="text" id="{{ $id }}" name="{{ $name }}" class="form-input" value="{{ $value }}" maxlength="255"
           @if($key === 'purpose_other') required :disabled="purpose !== 'other'" placeholder="e.g. A school field trip"
           @elseif($required) required @endif
           @blur="validate($event.target)" @input="revalidate($event.target)" @error("visit_profile.$key") aria-invalid="true" @enderror>
    @endif
    @endif

    @if($hint)<p class="form-hint">{{ $hint }}</p>@endif
    <p class="form-error" x-show="fieldErrors[@js($name)]" x-text="fieldErrors[@js($name)]" x-cloak></p>
    @error("visit_profile.$key")<p class="form-error">{{ $message }}</p>@enderror
</div>
