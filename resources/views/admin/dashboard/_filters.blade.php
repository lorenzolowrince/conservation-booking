{{--
    One row of filters above everything they scope. Expects $filter, $areasForFilter, $years;
    optional $reportFilters (with $packagesForFilter, $accommodationsForFilter) and $action.
--}}
@php
    $period = request('period', $filter->period === 'all' ? '' : $filter->period);
    $custom = $period === 'custom' || (! request('period') && (request('from') || request('to')));
@endphp
<form method="GET" action="{{ $action ?? url()->current() }}" class="flex flex-wrap items-end gap-3 mb-6" x-data="{ period: @js($custom ? 'custom' : $period) }">
    <div>
        <label class="form-label text-xs" for="f-period">Stay dates</label>
        <select id="f-period" name="period" class="form-input py-2 text-sm" x-model="period">
            <option value="">All dates</option>
            <option value="month">This month</option>
            <option value="next30">Next 30 days</option>
            <option value="year">This year</option>
            <option value="12m">Last 12 months</option>
            @foreach($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach
            <option value="custom">Choose dates…</option>
        </select>
    </div>
    <template x-if="period === 'custom'">
        <div class="flex items-end gap-2">
            <div><label class="form-label text-xs" for="f-from">From</label><input id="f-from" type="date" name="from" value="{{ request('from') }}" class="form-input py-2 text-sm"></div>
            <div><label class="form-label text-xs" for="f-to">To</label><input id="f-to" type="date" name="to" value="{{ request('to') }}" class="form-input py-2 text-sm"></div>
        </div>
    </template>
    @if($areasForFilter->count() > 1)
    <div>
        <label class="form-label text-xs" for="f-area">Conservation area</label>
        <select id="f-area" name="area" class="form-input py-2 text-sm">
            <option value="">All my areas</option>
            @foreach($areasForFilter as $a)
            <option value="{{ $a->id }}" @selected((string) request('area') === (string) $a->id)>{{ $a->short_name }}</option>
            @endforeach
        </select>
    </div>
    @endif
    @if(! empty($reportFilters))
    <div>
        <label class="form-label text-xs" for="f-status">Status</label>
        <select id="f-status" name="status" class="form-input py-2 text-sm">
            <option value="">Any status</option>
            @foreach(['pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $k => $l)
            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="f-package">Package</label>
        <select id="f-package" name="package" class="form-input py-2 text-sm max-w-[14rem]">
            <option value="">Any package</option>
            @foreach($packagesForFilter as $p)
            <option value="{{ $p->id }}" @selected((string) request('package') === (string) $p->id)>{{ $p->name }} ({{ $p->conservationArea?->short_name }})</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="form-label text-xs" for="f-acc">Accommodation</label>
        <select id="f-acc" name="accommodation" class="form-input py-2 text-sm max-w-[14rem]">
            <option value="">Any accommodation</option>
            @foreach($accommodationsForFilter as $a)
            <option value="{{ $a->id }}" @selected((string) request('accommodation') === (string) $a->id)>{{ $a->name }} ({{ $a->conservationArea?->short_name }})</option>
            @endforeach
        </select>
    </div>
    @endif
    <button type="submit" class="btn-primary py-2 px-4 text-sm">Apply</button>
    @if(request()->hasAny(['period', 'from', 'to', 'area', 'status', 'package', 'accommodation']))
    <a href="{{ $action ?? url()->current() }}" class="btn-secondary py-2 px-4 text-sm">Clear</a>
    @endif
</form>
