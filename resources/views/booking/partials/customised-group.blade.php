{{-- Customised tour: who the group is (docs/customised-tours.md). Inside the booking wizard (bookingWizard). --}}
<fieldset x-show="rateMode() === 'customised'" data-pre-hidden :disabled="rateMode() !== 'customised'" class="mb-7 space-y-4">
    <legend class="sr-only">Your group</legend>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="sm:col-span-2">
            <label for="tour_group_name" class="form-label">Client / group name <span class="font-normal text-gray-500">(optional)</span></label>
            <input type="text" id="tour_group_name" name="tour[group_name]" x-model="tour.group_name" maxlength="120" class="form-input"
                   placeholder="e.g. SMK Bandaraya Year 4 field trip">
        </div>
        <div>
            <label for="tour_visitor_type" class="form-label">Visitor type <span class="text-red-500" aria-hidden="true">*</span></label>
            <select id="tour_visitor_type" name="tour[visitor_type_id]" x-model="tour.visitor_type_id" @change="onTourChange()" class="form-input"
                    @error('tour.visitor_type_id') aria-invalid="true" @enderror>
                <option value="">Select visitor type</option>
                @foreach($rateOptions['visitorTypes'] as $t)
                <option value="{{ $t['id'] }}">{{ $t['name'] }}</option>
                @endforeach
            </select>
            @error('tour.visitor_type_id')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="tour_category" class="form-label">Visitor category <span class="text-red-500" aria-hidden="true">*</span></label>
            <select id="tour_category" name="tour[visitor_category_id]" x-model="tour.visitor_category_id" @change="onTourChange()" class="form-input"
                    aria-describedby="tour_category_hint" @error('tour.visitor_category_id') aria-invalid="true" @enderror>
                <option value="">Select category</option>
                @foreach($rateOptions['customisedCategories'] as $c)
                <option value="{{ $c['id'] }}">{{ $c['name'] }}</option>
                @endforeach
            </select>
            <p id="tour_category_hint" class="form-hint">Rates depend on the category. Cat D–F are for groups from outside Malaysia.</p>
            @error('tour.visitor_category_id')<p class="form-error">{{ $message }}</p>@enderror
        </div>
    </div>
</fieldset>
