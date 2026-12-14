{{--
    Day Visit: where the lead booker lives and how to reach them, shown with the
    other lead booker details. Residency is worked out from country and state.
    Disabled unless the booking is a day visit. Needs: $isDayVisit.
--}}
<fieldset class="md:col-span-2 min-w-0" x-show="isDayVisit()" :disabled="!isDayVisit()" data-profile-section="contact"
          @if(! $isDayVisit) disabled data-pre-hidden @endif
          x-data="{
              country: @js(old('visit_profile.country', '')),
              state: @js(old('visit_profile.state_region', '')),
              touched: @js(filled(old('visit_profile.country'))),
              byNationality: @js(\App\Support\Countries::NATIONALITY_COUNTRY),
              residency() {
                  if (!this.country) return '';
                  if (this.country !== 'MY') return 'International';
                  return this.state.trim().toLowerCase() === 'sabah' ? 'Local' : (this.state ? 'Domestic' : '');
              },
          }"
          x-effect="if (!touched && byNationality[nationality]) country = byNationality[nationality]">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        @foreach(\App\Support\DayVisitProfile::asked('contact') as $key => $field)
            @include('booking.partials.day-visit-field')
        @endforeach
    </div>
</fieldset>
