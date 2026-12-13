@extends('layouts.admin')

@php $editing = $activity->exists; @endphp
@section('title', $editing ? 'Edit activity' : 'Add activity')
@section('page_title', $editing ? 'Edit activity' : 'Add activity')

@section('content')
@php
    $mins = (int) $activity->duration_minutes;
    $addOnJson = $addOns->map(fn ($a) => ['area' => $a->conservation_area_id, 'code' => $a->code, 'name' => $a->name,
        'label' => $a->name . ' — RM ' . number_format((float) $a->malaysian_rate, 2) . ' / RM ' . number_format((float) $a->non_malaysian_rate, 2) . ' (' . $a->unit . ')'])->values();
@endphp
<div class="max-w-3xl" x-data="{
        area: @js((string) old('conservation_area_id', $activity->conservation_area_id)),
        code: @js((string) old('add_on_code', $activity->add_on_code)),
        addOns: @js($addOnJson),
        get options() { return this.addOns.filter(a => String(a.area) === String(this.area)) },
        pick() { const a = this.addOns.find(x => x.code === this.code && String(x.area) === String(this.area)); if (a && !this.$refs.name.value) this.$refs.name.value = a.name; }
    }">
    <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('admin.activities.update', $activity) : route('admin.activities.store') }}" class="space-y-5">
        @csrf
        @if($editing) @method('PUT') @endif

        @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700" role="alert">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
        @endif

        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            @if($editing)
                <div class="bg-gray-50 rounded-lg p-3 text-sm text-gray-600">Area: <strong>{{ $activity->conservationArea->name }}</strong></div>
            @else
            <div>
                <label class="form-label" for="f-area">Conservation area <span class="text-red-500">*</span></label>
                <select id="f-area" name="conservation_area_id" class="form-input" x-model="area" required>
                    <option value="">Choose…</option>
                    @foreach($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                </select>
            </div>
            @endif

            <div>
                <label class="form-label" for="f-name">Name <span class="text-red-500">*</span></label>
                <input id="f-name" x-ref="name" type="text" name="name" class="form-input" maxlength="255" required value="{{ old('name', $activity->name) }}">
            </div>
            <div>
                <label class="form-label" for="f-desc">Description</label>
                <textarea id="f-desc" name="description" rows="4" class="form-input" maxlength="5000">{{ old('description', $activity->description) }}</textarea>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div>
                    <label class="form-label" for="f-dh">Duration: hours</label>
                    <input id="f-dh" type="number" name="duration_hours" min="0" max="240" class="form-input" value="{{ old('duration_hours', $mins ? intdiv($mins, 60) : '') }}">
                </div>
                <div>
                    <label class="form-label" for="f-dm">Minutes</label>
                    <input id="f-dm" type="number" name="duration_mins" min="0" max="59" step="5" class="form-input" value="{{ old('duration_mins', $mins ? $mins % 60 : '') }}">
                </div>
                <div>
                    <label class="form-label" for="f-min">Min. group</label>
                    <input id="f-min" type="number" name="min_pax" min="1" class="form-input" value="{{ old('min_pax', $activity->min_pax) }}">
                </div>
                <div>
                    <label class="form-label" for="f-max">Max. group (capacity)</label>
                    <input id="f-max" type="number" name="max_pax" min="1" class="form-input" value="{{ old('max_pax', $activity->max_pax) }}">
                </div>
            </div>
            <div>
                <label class="form-label" for="f-sched">Availability</label>
                <input id="f-sched" type="text" name="schedule" maxlength="255" class="form-input" value="{{ old('schedule', $activity->schedule) }}" placeholder="For example: Daily, 7:30 pm. Weather permitting.">
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <h2 class="font-display font-bold text-gray-900">Price</h2>
            <div>
                <label class="form-label" for="f-addon">Price from the rate card</label>
                <select id="f-addon" name="add_on_code" class="form-input" x-model="code" @change="pick()">
                    <option value="">No: use the price below</option>
                    <template x-for="a in options" :key="a.code"><option :value="a.code" x-text="a.label" :selected="a.code === code"></option></template>
                </select>
                <p class="text-xs text-gray-500 mt-1">Linked to a rate-card add-on, the activity always shows that add-on's price on the card in force, so a new year's card updates it by itself. Add-ons are set under Visitor Rates › Add-ons.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4" x-show="!code">
                <div>
                    <label class="form-label" for="f-pm">Malaysian (RM)</label>
                    <input id="f-pm" type="number" step="0.01" min="0" name="price_malaysian" class="form-input" value="{{ old('price_malaysian', $activity->price_malaysian) }}">
                </div>
                <div>
                    <label class="form-label" for="f-pn">Non-Malaysian (RM)</label>
                    <input id="f-pn" type="number" step="0.01" min="0" name="price_non_malaysian" class="form-input" value="{{ old('price_non_malaysian', $activity->price_non_malaysian) }}">
                </div>
                <div>
                    <label class="form-label" for="f-pu">Charged</label>
                    <select id="f-pu" name="price_unit" class="form-input">
                        <option value="">—</option>
                        @foreach(\App\Models\Activity::UNITS as $k => $l)<option value="{{ $k }}" @selected(old('price_unit', $activity->price_unit) === $k)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <p class="sm:col-span-3 text-xs text-gray-500">Leave both prices empty if it is included in packages or free; no price is shown then.</p>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <h2 class="font-display font-bold text-gray-900">Photo</h2>
            @if($activity->image)
            <div class="flex items-start gap-4">
                <img src="{{ $activity->imageUrl(640) }}" alt="" class="w-40 h-28 object-cover rounded-lg border border-gray-200">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="remove_photo" value="1" class="rounded border-gray-300"> Remove this photo</label>
            </div>
            @endif
            <div>
                <label class="form-label" for="f-photo">{{ $activity->image ? 'Replace photo' : 'Photo' }}</label>
                <input id="f-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="block text-sm">
                <p class="text-xs text-gray-500 mt-1">JPEG, PNG or WebP, at least 640 pixels wide, up to 20 MB. Use only photos you have the right to publish.</p>
            </div>
            <div>
                <label class="form-label" for="f-alt">Describe the photo (for screen readers)</label>
                <input id="f-alt" type="text" name="image_alt" maxlength="200" class="form-input" value="{{ old('image_alt', $activity->image_alt) }}">
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-6 grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
            <label class="inline-flex items-center gap-2 text-sm text-gray-800 font-medium">
                <input type="checkbox" name="is_active" value="1" class="rounded border-gray-300 text-forest-600" @checked(old('is_active', $activity->is_active))>
                Active: show on the public area page
            </label>
            <div>
                <label class="form-label" for="f-sort">Order on the page</label>
                <input id="f-sort" type="number" name="sort_order" min="0" class="form-input" value="{{ old('sort_order', $activity->sort_order ?? 0) }}">
            </div>
        </div>

        <div class="flex gap-3">
            <button type="submit" class="btn-primary">{{ $editing ? 'Save changes' : 'Add activity' }}</button>
            <a href="{{ route('admin.activities.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection
