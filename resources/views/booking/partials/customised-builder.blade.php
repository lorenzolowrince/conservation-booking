{{--
    Customised tour components (docs/customised-tours.md), after the dates.
    Inside the booking wizard (bookingWizard). Item rates are for the admin
    team only and never reach the page: the server prices the tour
    (CustomisedTourPricer) and the guest sees the total, SST and tourism tax.
--}}
@php
    $btn = 'w-9 h-9 rounded-full border border-gray-300 flex items-center justify-center text-gray-700 hover:border-forest-600 hover:text-forest-700 disabled:opacity-30 disabled:hover:border-gray-300';
    $num = 'w-12 text-center font-semibold text-gray-900 border-0 bg-transparent p-0 focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none';
    // Guest list errors are shown under each guest (customised-group).
    $tourErrors = collect($errors->keys())->filter(fn ($k) => Str::startsWith($k, 'tour') && ! Str::startsWith($k, 'tour.guests'));
@endphp
<fieldset x-show="rateMode() === 'customised'" data-pre-hidden :disabled="rateMode() !== 'customised'" class="mt-8 flex flex-col gap-7 min-w-0">
    <legend class="sr-only">Your tour</legend>

    <div x-show="!readyGuests().length" class="rounded-xl bg-earth-50 border border-earth-200 px-4 py-3 text-sm text-earth-900">
        Enter your guests above to see what is offered to your group.
    </div>

    {{-- Accommodation --}}
    <section aria-labelledby="tour-acc-title">
        <h3 id="tour-acc-title" class="form-label">Accommodation <span class="font-normal text-gray-500">(optional)</span></h3>
        <p class="form-hint -mt-1 mb-3">Each guest chooses where they stay in the guest list above. To put everyone in the same place, choose it here.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label for="tour_accommodation" class="sr-only">Same accommodation for everyone</label>
                <select id="tour_accommodation" @change="stayEveryone($event.target.value); $event.target.value = 'keep'" class="form-input">
                    <option value="keep" selected>Same for everyone…</option>
                    <option value="">No accommodation (day tour)</option>
                    <template x-for="i in tourItems('ACCOMMODATION')" :key="i.id">
                        <option :value="String(i.id)" x-text="i.name"></option>
                    </template>
                </select>
                <p class="form-hint" x-show="stays().length && nights() < 1">Accommodation needs at least one night: choose a check-out date after your arrival date.</p>
            </div>
            <p x-show="!stays().length" class="text-sm text-gray-600 self-center">No accommodation chosen: a day tour.</p>
            <template x-for="s in stays()" :key="s.item.id">
                <div class="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 px-4 py-3">
                    <div class="min-w-0">
                        <label :for="`tour_units_${s.item.id}`" class="font-semibold text-gray-900 text-sm" x-text="s.item.name"></label>
                        <div class="text-xs text-gray-500" x-text="`${s.guests} ${s.guests === 1 ? 'guest' : 'guests'} · ` + (perUnit(s.item) ? `${unitLabel(s.item).toLowerCase()} needed each night` : 'charged per guest, per night')"></div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0" x-show="perUnit(s.item)">
                        <button type="button" @click="bumpUnits(s.item.id, -1)" :disabled="!(tour.units[s.item.id] > 1)" class="{{ $btn }}" :aria-label="`Fewer ${unitLabel(s.item).toLowerCase()}: ${s.item.name}`"><x-icon name="minus" class="w-4 h-4" /></button>
                        <input type="number" :id="`tour_units_${s.item.id}`" :name="`tour[units][${s.item.id}]`" x-model.number="tour.units[s.item.id]" min="1" max="200" inputmode="numeric" class="{{ $num }}" :disabled="!perUnit(s.item)">
                        <button type="button" @click="bumpUnits(s.item.id, 1)" class="{{ $btn }}" :aria-label="`More ${unitLabel(s.item).toLowerCase()}: ${s.item.name}`"><x-icon name="plus" class="w-4 h-4" /></button>
                    </div>
                </div>
            </template>
            <div x-show="taxRoomsShown()" class="flex items-center justify-between rounded-2xl border border-gray-200 px-4 py-3">
                <div>
                    <label for="tour_rooms" class="font-semibold text-gray-900 text-sm">Rooms for international guests</label>
                    <div class="text-xs text-gray-500">For tourism tax, charged per room per night. Leave blank for two to a room.</div>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="bumpTaxRooms(-1)" class="{{ $btn }}" aria-label="Fewer rooms"><x-icon name="minus" class="w-4 h-4" /></button>
                    <input type="number" id="tour_rooms" name="tour[rooms]" x-model="tour.rooms" :placeholder="autoTaxRooms()" min="1" :max="guestSummary().international" inputmode="numeric" class="{{ $num }}" :disabled="!taxRoomsShown()">
                    <button type="button" @click="bumpTaxRooms(1)" class="{{ $btn }}" aria-label="More rooms"><x-icon name="plus" class="w-4 h-4" /></button>
                </div>
            </div>
        </div>
        <template x-for="i in (stays().length ? tourItems('ACCOMMODATION_EXTRA') : [])" :key="i.id">
            <div class="mt-3 flex items-center justify-between rounded-2xl border border-gray-200 px-4 py-3">
                <div class="min-w-0">
                    <label :for="`tour_extra_${i.id}`" class="font-semibold text-gray-900 text-sm" x-text="i.name"></label>
                    <div class="text-xs text-gray-500" x-text="'For each night'"></div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" @click="bumpTourMap('extras', i.id, -1)" :disabled="!(tour.extras[i.id] > 0)" class="{{ $btn }}" :aria-label="`Fewer: ${i.name}`"><x-icon name="minus" class="w-4 h-4" /></button>
                    <input type="number" :id="`tour_extra_${i.id}`" :name="`tour[extras][${i.id}]`" x-model.number="tour.extras[i.id]" min="0" max="200" inputmode="numeric" class="{{ $num }}">
                    <button type="button" @click="bumpTourMap('extras', i.id, 1)" class="{{ $btn }}" :aria-label="`More: ${i.name}`"><x-icon name="plus" class="w-4 h-4" /></button>
                </div>
            </div>
        </template>
    </section>

    {{-- Meal plan, day by day --}}
    <section aria-labelledby="tour-meals-title">
        <div class="flex flex-wrap items-end justify-between gap-2 mb-2">
            <h3 id="tour-meals-title" class="form-label mb-0">Meal plan <span class="font-normal text-gray-500">(per day)</span></h3>
            <div class="flex gap-3 text-xs" x-show="checkIn">
                <button type="button" class="text-forest-700 font-medium hover:underline" @click="setAllMeals(['B', 'L', 'D'])">Full meals every day</button>
                <button type="button" class="text-gray-500 hover:underline" @click="setAllMeals([])">No meals</button>
            </div>
        </div>
        <p class="text-sm text-gray-500" x-show="!checkIn">Choose your dates to plan meals for each day.</p>
        <div class="rounded-2xl border border-gray-200 overflow-x-auto" x-show="checkIn">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500">
                    <tr>
                        <th scope="col" class="text-left font-medium px-3 py-2">Day</th>
                        <template x-for="m in mealChoices()" :key="m.code"><th scope="col" class="font-medium px-2 py-2 text-center" x-text="m.label"></th></template>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template x-for="d in tourDays()" :key="d.index">
                        <tr>
                            <th scope="row" class="text-left font-normal px-3 py-2 whitespace-nowrap"><span class="font-medium text-gray-900" x-text="`Day ${d.index + 1}`"></span> <span class="text-gray-500 text-xs" x-text="d.label"></span></th>
                            <template x-for="m in mealChoices()" :key="m.code">
                                <td class="px-2 py-2 text-center">
                                    <input type="checkbox" class="w-4 h-4 rounded text-forest-600" :name="`tour[meals][${d.index}][]`" :value="m.code"
                                           :checked="(tour.meals[d.index] || []).includes(m.code)" @change="toggleMeal(d.index, m.code, $event.target.checked)"
                                           :aria-label="`Day ${d.index + 1}: ${m.label}`">
                                </td>
                            </template>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <p class="form-hint" x-show="checkIn" x-text="mealHint()"></p>
    </section>

    {{-- Guides --}}
    <section aria-labelledby="tour-guide-title" x-show="tourItems('GUIDE').length">
        <h3 id="tour-guide-title" class="form-label">Guiding <span class="text-red-500" aria-hidden="true">*</span></h3>
        <p class="text-sm text-gray-600 mb-2">Your group needs <strong x-text="guidesNeeded()"></strong> <span x-text="guidesNeeded() === 1 ? 'guide' : 'guides'"></span> (one for every {{ $rateOptions['paxPerGuide'] }} guests), for each day of the tour.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <template x-for="i in tourItems('GUIDE')" :key="i.id">
                <label class="flex items-center gap-3 rounded-2xl border px-4 py-3 cursor-pointer" :class="String(tour.guide_item_id) === String(i.id) ? 'border-forest-600 bg-forest-50' : 'border-gray-200'">
                    <input type="radio" name="tour[guide_item_id]" :value="i.id" x-model="tour.guide_item_id" @change="onTourChange()" class="text-forest-600">
                    <span class="min-w-0"><span class="block font-semibold text-sm text-gray-900" x-text="i.name"></span><span class="block text-xs text-gray-500" x-text="'Per guide, per day'"></span></span>
                </label>
            </template>
        </div>
    </section>

    {{-- Chosen quantities: transport, activities, camera fee, services, facilities --}}
    @foreach(['TRANSPORT' => ['Transport', 'Trips for the whole group'], 'ACTIVITY' => ['Optional activities', 'Number of trips'], 'COMPULSORY' => ['Camera fee', 'Number of DSLR cameras'], 'SERVICE' => ['Services', ''], 'FACILITY' => ['Facilities', '']] as $cat => [$title, $hint])
    <section x-show="quantityItems('{{ $cat }}').length" aria-label="{{ $title }}">
        @if(in_array($cat, ['SERVICE', 'FACILITY'], true))
        <details class="group rounded-2xl border border-gray-200" {{ $tourErrors->isNotEmpty() ? 'open' : '' }}>
            <summary class="px-4 py-3 cursor-pointer font-semibold text-sm text-gray-900 flex justify-between items-center">{{ $title }} <span class="font-normal text-gray-500">(optional)</span></summary>
            <div class="px-4 pb-3 space-y-2">
        @else
        <h3 class="form-label">{{ $title }} <span class="font-normal text-gray-500">(optional)</span></h3>
        <div class="space-y-2">
        @endif
            <template x-for="i in quantityItems('{{ $cat }}')" :key="i.id">
                <div class="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 px-4 py-3">
                    <div class="min-w-0">
                        <label :for="`tour_item_${i.id}`" class="font-semibold text-gray-900 text-sm" x-text="i.name"></label>
                        <div class="text-xs text-gray-500" x-text="`${tourRateText(i)}{{ $hint ? ' · '.$hint : '' }}`"></div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button type="button" @click="bumpTourMap('items', i.id, -1)" :disabled="!(tour.items[i.id] > 0)" class="{{ $btn }}" :aria-label="`Fewer: ${i.name}`"><x-icon name="minus" class="w-4 h-4" /></button>
                        <input type="number" :id="`tour_item_${i.id}`" :name="`tour[items][${i.id}]`" x-model.number="tour.items[i.id]" min="0" max="999" inputmode="numeric" class="{{ $num }}">
                        <button type="button" @click="bumpTourMap('items', i.id, 1)" class="{{ $btn }}" :aria-label="`More: ${i.name}`"><x-icon name="plus" class="w-4 h-4" /></button>
                    </div>
                </div>
            </template>
        @if(in_array($cat, ['SERVICE', 'FACILITY'], true))
            </div>
        </details>
        @else
        </div>
        @endif
        @if($cat === 'COMPULSORY')
        <p class="mt-2 text-xs text-gray-500 leading-relaxed">Please indicate whether you will be bringing any DSLR cameras.</p>
        @endif
        @if($cat === 'ACTIVITY')
        <p class="mt-2 text-xs text-gray-500 leading-relaxed">Optional activities are weather-dependent and subject to availability. Your selection is for advance operational planning only. Charges will not be included in your final quotation. Payment will be collected at the destination upon confirmation of the activities.</p>
        @endif
    </section>
    @endforeach

    {{-- Charged automatically: what each charge is for and who it applies to (never its rate) --}}
    <section class="rounded-2xl bg-gray-50 p-4 text-sm" x-show="autoCharges().rows.length || autoCharges().skipped.length" aria-labelledby="tour-auto-title">
        <h3 id="tour-auto-title" class="font-semibold text-gray-900">Charged automatically</h3>
        <p class="text-xs text-gray-500 mt-0.5 mb-3">Compulsory for every visit. Already included in the estimated total below, and not discounted.</p>
        <ul class="space-y-3">
            <template x-for="c in autoCharges().rows" :key="c.id">
                <li class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-0.5 sm:gap-4">
                    <div class="min-w-0">
                        <div class="font-medium text-gray-900" x-text="c.name"></div>
                        <div class="text-xs text-gray-500" x-show="c.note" x-text="c.note"></div>
                    </div>
                    <div class="text-gray-700 sm:text-right sm:shrink-0 sm:max-w-[45%]" x-text="c.applies"></div>
                </li>
            </template>
        </ul>
        <ul class="mt-3 pt-3 border-t border-gray-200 space-y-1 text-xs text-gray-500" x-show="autoCharges().skipped.length">
            <template x-for="t in autoCharges().skipped" :key="t"><li x-text="t"></li></template>
        </ul>
    </section>

    @foreach($tourErrors as $k)
    <p class="form-error">{{ $errors->first($k) }}</p>
    @endforeach

    {{-- Live estimate, from the server --}}
    <section class="rounded-2xl border border-forest-200 bg-forest-50/60 p-4 sm:p-5" aria-live="polite" aria-labelledby="tour-estimate-title">
        <div class="flex items-center justify-between gap-3">
            <h3 id="tour-estimate-title" class="font-semibold text-gray-900">Estimated quotation</h3>
            <span x-show="quoteState === 'loading'" class="text-xs text-gray-500">Calculating…</span>
        </div>
        <template x-if="quoteState === 'ready' && quote">
            <div class="mt-2">
                <div class="text-2xl font-bold text-forest-800 tabular-nums" x-text="money(quote.total)"></div>
                <p class="text-xs text-gray-600">Including <span x-text="quote.tax_label"></span>. Shown again on the review step.</p>
            </div>
        </template>
        <p x-show="quoteState !== 'ready' && quoteState !== 'loading' && !quoteError" class="mt-1 text-sm text-gray-600">Choose your group, dates and tour items to see an estimate.</p>
        <p x-show="quoteError" class="mt-1 text-sm text-red-700" x-text="quoteError"></p>
    </section>
</fieldset>
