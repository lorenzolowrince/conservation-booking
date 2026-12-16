{{--
    Customised tour: the group and its guest list (docs/customised-tours.md).
    Inside the booking wizard (bookingWizard). Each guest gives a full name,
    Local (MyKad / MyKid) or International (passport), a visitor type and a copy
    of the document. Age, gender and the visitor category are read from the
    MyKad; passport holders give their date of birth and gender. The server
    reads everything again (TourGuests) and prices the tour from the list.
--}}
@php
    $countryNames = array_values(array_diff(\App\Support\Countries::all(), ['Malaysia']));
    $field = 'form-input';
@endphp
<fieldset x-show="rateMode() === 'customised'" data-pre-hidden :disabled="rateMode() !== 'customised'" class="mb-7 space-y-5 min-w-0">
    <legend class="sr-only">Your group</legend>
    <div>
        <label for="tour_group_name" class="form-label">Client / group name <span class="font-normal text-gray-500">(optional)</span></label>
        <input type="text" id="tour_group_name" name="tour[group_name]" x-model="tour.group_name" maxlength="120" class="form-input"
               placeholder="e.g. SMK Bandaraya Year 4 field trip">
    </div>

    <section aria-labelledby="tour-guests-title">
        <div class="flex flex-wrap items-end justify-between gap-2 mb-1">
            <h3 id="tour-guests-title" class="form-label mb-0">Guests <span class="text-red-500" aria-hidden="true">*</span></h3>
            <span class="text-xs text-gray-500" x-text="`${tour.guests.length} of ${rates.maxGuests}`"></span>
        </div>
        <p class="form-hint mt-0 mb-3">Add everyone in the group, including teachers and leaders. Malaysians enter their MyKad or MyKid number: age and gender are read from it. Visitors from other countries enter their passport details. Each guest needs a photo or scan of their MyKad or passport (JPG, PNG or PDF).</p>
        @error('tour.guests')<p class="form-error mb-3">{{ $message }}</p>@enderror

        <datalist id="guest-countries">@foreach($countryNames as $c)<option value="{{ $c }}">@endforeach</datalist>

        <ol class="space-y-3">
            <template x-for="(g, i) in tour.guests" :key="g.key">
                <li class="rounded-2xl border p-4" :class="g.touched && guestProblem(g, i) ? 'border-amber-300' : 'border-gray-200'">
                    <div class="flex items-start justify-between gap-3 mb-3">
                        <div class="min-w-0">
                            <div class="font-semibold text-gray-900 text-sm" x-text="`Guest ${i + 1}`"></div>
                            <div class="text-xs mt-0.5" :class="guestInfo(g) ? 'text-forest-700' : 'text-gray-500'" x-text="guestInfo(g) || 'Age and category appear once the ID details are entered.'"></div>
                        </div>
                        <button type="button" @click="removeGuest(i)" class="text-xs text-red-600 hover:underline shrink-0" :aria-label="`Remove guest ${i + 1}`">Remove</button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="sm:col-span-2">
                            <label :for="`g${g.key}_name`" class="form-label text-xs">Full name (as on MyKad / passport)</label>
                            <input type="text" :id="`g${g.key}_name`" :name="`tour[guests][${i}][name]`" x-model="g.name" @blur="g.touched = true" maxlength="120" class="{{ $field }}" autocomplete="off">
                            <p class="form-error" x-show="guestError(g, i, 'name')" x-text="guestError(g, i, 'name')"></p>
                        </div>

                        <div class="sm:col-span-2">
                            <span class="form-label text-xs" :id="`g${g.key}_origin_label`">Local or International</span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2" role="radiogroup" :aria-labelledby="`g${g.key}_origin_label`">
                                <template x-for="o in [['LOCAL', 'Local (Malaysian, MyKad / MyKid)'], ['INTL', 'International (passport)']]" :key="o[0]">
                                    <label class="flex items-center gap-2 rounded-xl border px-3 py-2 text-sm cursor-pointer" :class="g.origin === o[0] ? 'border-forest-600 bg-forest-50 text-forest-900' : 'border-gray-200 text-gray-700'">
                                        <input type="radio" :name="`tour[guests][${i}][origin]`" :value="o[0]" x-model="g.origin" @change="onGuestChange(g)" class="text-forest-600">
                                        <span x-text="o[1]"></span>
                                    </label>
                                </template>
                            </div>
                        </div>

                        <div>
                            <label :for="`g${g.key}_id`" class="form-label text-xs" x-text="g.origin === 'LOCAL' ? 'MyKad / MyKid number' : 'Passport number'"></label>
                            <input type="text" :id="`g${g.key}_id`" :name="`tour[guests][${i}][id_no]`" x-model="g.id_no" @input="onGuestChange(g)" @blur="g.touched = true"
                                   maxlength="20" class="{{ $field }}" autocomplete="off" :inputmode="g.origin === 'LOCAL' ? 'numeric' : 'text'"
                                   :placeholder="g.origin === 'LOCAL' ? 'e.g. 080312-12-1234' : ''">
                            <p class="form-error" x-show="guestError(g, i, 'id_no')" x-text="guestError(g, i, 'id_no')"></p>
                        </div>

                        <div>
                            <label :for="`g${g.key}_type`" class="form-label text-xs">Visitor type</label>
                            <select :id="`g${g.key}_type`" :name="`tour[guests][${i}][type]`" x-model="g.type" @change="onGuestChange(g)" class="{{ $field }}">
                                <option value="">Select visitor type</option>
                                @foreach($rateOptions['visitorTypes'] as $t)
                                <option value="{{ $t['id'] }}">{{ $t['name'] }}</option>
                                @endforeach
                            </select>
                            <p class="form-error" x-show="guestError(g, i, 'type')" x-text="guestError(g, i, 'type')"></p>
                        </div>

                        <div class="sm:col-span-2" x-show="hasLodging()">
                            <label :for="`g${g.key}_stay`" class="form-label text-xs">Accommodation</label>
                            <select :id="`g${g.key}_stay`" :name="`tour[guests][${i}][stay]`" x-model="g.stay" @change="onGuestChange(g)" class="{{ $field }}" :disabled="!hasLodging()">
                                <option value="">No accommodation (day visit)</option>
                                <template x-for="s in guestStays(g)" :key="s.id">
                                    <option :value="String(s.id)" x-text="s.name" :selected="String(s.id) === String(g.stay)"></option>
                                </template>
                            </select>
                            <p class="form-error" x-show="guestError(g, i, 'stay')" x-text="guestError(g, i, 'stay')"></p>
                        </div>

                        <template x-if="g.origin === 'INTL'">
                            <div class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label :for="`g${g.key}_nat`" class="form-label text-xs">Nationality</label>
                                    <input type="text" :id="`g${g.key}_nat`" :name="`tour[guests][${i}][nationality]`" x-model="g.nationality" @change="onGuestChange(g)"
                                           list="guest-countries" maxlength="60" class="{{ $field }}" autocomplete="off" placeholder="Type to search">
                                    <p class="form-error" x-show="guestError(g, i, 'nationality')" x-text="guestError(g, i, 'nationality')"></p>
                                </div>
                                <div>
                                    <label :for="`g${g.key}_dob`" class="form-label text-xs">Date of birth</label>
                                    <input type="date" :id="`g${g.key}_dob`" :name="`tour[guests][${i}][dob]`" x-model="g.dob" @change="onGuestChange(g)" :max="todayYmd()" class="{{ $field }}">
                                    <p class="form-error" x-show="guestError(g, i, 'dob')" x-text="guestError(g, i, 'dob')"></p>
                                </div>
                                <div>
                                    <label :for="`g${g.key}_gender`" class="form-label text-xs">Gender</label>
                                    <select :id="`g${g.key}_gender`" :name="`tour[guests][${i}][gender]`" x-model="g.gender" @change="onGuestChange(g)" class="{{ $field }}">
                                        <option value="">Select</option><option value="M">Male</option><option value="F">Female</option>
                                    </select>
                                    <p class="form-error" x-show="guestError(g, i, 'gender')" x-text="guestError(g, i, 'gender')"></p>
                                </div>
                            </div>
                        </template>

                        <div class="sm:col-span-2">
                            <span class="form-label text-xs" x-text="g.origin === 'LOCAL' ? 'Copy of MyKad / MyKid' : 'Copy of passport (photo page)'"></span>
                            <input type="hidden" :name="`tour[guests][${i}][document]`" :value="g.document">
                            <input type="hidden" :name="`tour[guests][${i}][doc_name]`" :value="g.doc_name">
                            <div class="flex flex-wrap items-center gap-3">
                                <label class="btn-secondary text-sm py-2 px-4 cursor-pointer" :class="g.uploading ? 'opacity-50 pointer-events-none' : ''">
                                    <span x-text="g.document ? 'Replace file' : 'Upload file'"></span>
                                    <input type="file" class="sr-only" accept="image/jpeg,image/png,application/pdf" @change="uploadGuestDocument(g, $event)" :aria-label="`Copy of ID for guest ${i + 1}`">
                                </label>
                                <span x-show="g.uploading" class="text-sm text-gray-500" role="status">Uploading…</span>
                                <span x-show="g.document && !g.uploading" class="flex items-center gap-1.5 text-sm text-forest-800 min-w-0">
                                    <x-icon name="check-circle" class="w-4 h-4 text-forest-600 shrink-0" /><span class="truncate" x-text="g.doc_name || 'Uploaded'"></span>
                                </span>
                            </div>
                            <p class="form-error" x-show="g.uploadError || guestError(g, i, 'document')" x-text="g.uploadError || guestError(g, i, 'document')"></p>
                        </div>
                    </div>
                </li>
            </template>
        </ol>

        <div class="mt-3 flex flex-wrap items-center gap-3">
            <button type="button" @click="addGuest()" :disabled="tour.guests.length >= rates.maxGuests" class="btn-secondary text-sm py-2 px-4">+ Add guest</button>
            <span class="text-xs text-gray-500" x-show="tour.guests.length">A new guest starts with the previous guest's visitor type and Local / International.</span>
        </div>
    </section>

    {{-- Group summary, from the guest list --}}
    <section x-show="guestSummary().total" aria-labelledby="tour-summary-title" class="rounded-2xl bg-gray-50 p-4 text-sm">
        <h3 id="tour-summary-title" class="font-semibold text-gray-900 mb-2">Your group</h3>
        <dl class="grid grid-cols-3 sm:grid-cols-6 gap-2 text-center">
            <template x-for="c in [['Guests', 'total'], ['Adults 18+', 'adults'], ['Children', 'children'], ['Male', 'male'], ['Female', 'female'], ['International', 'international']]" :key="c[1]">
                <div class="rounded-xl bg-white border border-gray-200 px-2 py-2">
                    <dt class="text-xs text-gray-500" x-text="c[0]"></dt>
                    <dd class="text-lg font-semibold text-gray-900 tabular-nums" x-text="guestSummary()[c[1]]"></dd>
                </div>
            </template>
        </dl>
        <div class="mt-3 grid sm:grid-cols-2 gap-3 text-gray-700">
            <div><div class="text-xs text-gray-500 mb-0.5">Visitor categories</div>
                <template x-for="row in guestSummary().categories" :key="row[0]"><div class="flex justify-between gap-3"><span x-text="row[0]"></span><span class="tabular-nums font-medium" x-text="row[1]"></span></div></template></div>
            <div><div class="text-xs text-gray-500 mb-0.5">Visitor types</div>
                <template x-for="row in guestSummary().types" :key="row[0]"><div class="flex justify-between gap-3"><span x-text="row[0]"></span><span class="tabular-nums font-medium" x-text="row[1]"></span></div></template></div>
        </div>
        <p class="text-xs text-gray-500 mt-3">Guests under 6 pay the 6–12 rate. Fees, meals and beds are charged at each guest's category rate; rooms, guides, transport and activities at the group's highest category rate.</p>
    </section>
</fieldset>
