{{-- Forecasting & projection. --}}
@php
    $fk = $forecast['kpis'];
    $ready = $forecast['readiness'];
    $isEstimate = $forecast['method'] === 'pickup';
@endphp
<section id="forecast" class="scroll-mt-20 space-y-4" aria-labelledby="forecast-h">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 id="forecast-h" class="font-display font-bold text-gray-900 text-lg">Forecasting & projection</h2>
            <p class="text-xs text-gray-500">{{ $horizon['label'] }} · {{ $fk['operational'] }} operational room-nights</p>
        </div>
        <form method="GET" class="flex flex-wrap items-end gap-2 text-sm" x-data="{ custom: @js((bool) request('h_from')) }">
            @foreach(array_diff_key($q, ['horizon' => 1, 'h_from' => 1, 'h_to' => 1]) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <div>
                <label for="o-hz" class="form-label text-xs">Forecast period</label>
                <select id="o-hz" name="horizon" class="form-input py-1.5 text-sm" @change="custom = $event.target.value === 'custom'; if (! custom) $el.form.submit()">
                    @foreach(\App\Services\Occupancy\OccupancyDashboard::HORIZONS as $k => $l)<option value="{{ $k }}" @selected(! request('h_from') && $horizon['days'] === $k)>{{ $l }}</option>@endforeach
                    <option value="custom" @selected((bool) request('h_from'))>Custom dates</option>
                </select>
            </div>
            <template x-if="custom">
                <div class="flex items-end gap-2">
                    <div><label class="form-label text-xs" for="o-hf">From</label><input id="o-hf" type="date" name="h_from" value="{{ request('h_from', $today->toDateString()) }}" min="{{ $today->toDateString() }}" class="form-input py-1.5 text-sm"></div>
                    <div><label class="form-label text-xs" for="o-ht">To</label><input id="o-ht" type="date" name="h_to" value="{{ request('h_to', $today->copy()->addDays(60)->toDateString()) }}" max="{{ $today->copy()->addDays(364)->toDateString() }}" class="form-input py-1.5 text-sm"></div>
                    <button class="btn-secondary py-1.5 px-3 text-sm">Show</button>
                </div>
            </template>
        </form>
    </div>

    @unless($isEstimate)
    <div class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
        <p class="font-semibold">Forecast shows confirmed bookings only, for now</p>
        <p class="mt-1">An estimate needs booking history to learn from: at least {{ $ready['min_bookings'] }} confirmed room bookings whose stay has started
            (now {{ $ready['bookings'] }}) over at least {{ $ready['min_history_days'] }} days (now {{ $ready['history_days'] }}).
            Until then nothing is estimated: the figures below are the rooms already confirmed. Forecasts are stored every day from now, so accuracy can be measured once estimates begin.</p>
    </div>
    @endunless

    <div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-8 gap-3">
        @include('admin.dashboard._tile', ['label' => 'Occupancy tonight (actual)', 'value' => $pct($current['rate'])])
        @include('admin.dashboard._tile', ['label' => 'Confirmed occupancy', 'value' => $pct($fk['confirmed_rate']), 'note' => 'Confirmed reservations'])
        @include('admin.dashboard._tile', ['label' => 'Forecast occupancy', 'value' => $pct($fk['expected_rate']), 'note' => $isEstimate ? 'Estimate (expected)' : 'Confirmed only'])
        @include('admin.dashboard._tile', ['label' => 'Expected additional', 'value' => number_format($fk['additional_room_nights']) . ' room-nights', 'note' => $fk['additional_bookings'] !== null ? '≈ ' . $fk['additional_bookings'] . ' more bookings (estimate)' : 'Estimate'])
        @include('admin.dashboard._tile', ['label' => 'Expected available', 'value' => number_format($fk['available_room_nights']) . ' room-nights'])
        @include('admin.dashboard._tile', ['label' => 'Pending (not counted)', 'value' => number_format($fk['pending_room_nights']) . ' room-nights'])
        @include('admin.dashboard._tile', ['label' => 'Forecast peak week', 'value' => $fk['peak'] ? \Illuminate\Support\Carbon::parse($fk['peak']['from'])->format('d M') : '—', 'note' => $fk['peak'] ? $pct($fk['peak']['rate']) . ' expected' : 'Needs booking history'])
        @include('admin.dashboard._tile', ['label' => 'Forecast low week', 'value' => $fk['low'] ? \Illuminate\Support\Carbon::parse($fk['low']['from'])->format('d M') : '—', 'note' => $fk['low'] ? $pct($fk['low']['rate']) . ' expected' : 'Needs booking history'])
    </div>

    <div class="{{ $section }}">
        <h3 class="font-semibold text-gray-900 text-sm">Actual, confirmed and forecast occupancy</h3>
        <p class="text-xs text-gray-500 mb-4">Share of operational rooms. Past nights show what happened; future nights show confirmed reservations{{ $isEstimate ? ' and the estimate with its likely range (10th–90th percentile of past pickup)' : '' }}. Estimates are never shown as bookings.</p>
        <x-chart.forecast :points="$forecast['chart']" title="Actual, confirmed and forecast occupancy" />
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        @foreach($forecast['scenarios'] as $s)
        <div class="{{ $section }} {{ $s['label'] === 'Expected' ? 'ring-1 ring-forest-600' : '' }}">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $s['label'] }} scenario</p>
            <p class="text-2xl font-semibold tabular-nums mt-1">{{ $pct($s['rate']) }}</p>
            <p class="text-xs text-gray-600 tabular-nums">{{ number_format($s['room_nights']) }} room-nights @if($revenue && $s['revenue'] !== null)· ≈ {{ $rm($s['revenue']) }} room-linked revenue @endif</p>
            <p class="text-xs text-gray-500 mt-2">{{ $isEstimate ? $s['note'] : 'Same as confirmed until there is enough history to estimate.' }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">How the forecast works</h3>
            <ul class="mt-2 text-xs text-gray-600 space-y-1.5 list-disc pl-4">
                <li>It starts from the rooms <strong>already confirmed</strong> for each night; pending bookings are left out.</li>
                <li>From the last 12 months it learns <strong>booking pickup</strong>: how many more rooms were finally occupied than were confirmed the same number of days before (cancellations reduce it).</li>
                <li>That pickup, as a share of the operational rooms, is added to each future night, adjusted by the month's usual occupancy. It never goes above the operational rooms.</li>
                <li>Conservative and optimistic use the 25th and 75th percentile of past pickup; the band shows the 10th to 90th.</li>
                <li>Revenue estimates use the average room-linked revenue per room-night of past stays.</li>
            </ul>
        </div>
        <div class="{{ $section }}">
            <h3 class="font-semibold text-gray-900 text-sm">Forecast accuracy</h3>
            @php $scored = collect($accuracy['groups'])->where('scored', true); @endphp
            @if($scored->isEmpty())
                <p class="mt-2 text-sm text-gray-600">Not measured yet. Each day's forecast is stored; once enough forecast nights have passed
                    ({{ $accuracy['samples'] }} of {{ $accuracy['min_samples'] }} so far, with some occupancy) they are compared with what happened.</p>
            @else
                <table class="w-full mt-3 text-xs">
                    <thead><tr class="text-left text-gray-500"><th class="py-1">Group</th><th class="py-1 text-right">Nights</th><th class="py-1 text-right" title="Mean absolute error, rooms per accommodation-night">MAE (rooms)</th><th class="py-1 text-right" title="Weighted absolute percentage error">WAPE</th></tr></thead>
                    <tbody>
                        @foreach($accuracy['groups'] as $g)
                        <tr class="border-t border-gray-100">
                            <td class="py-1">{{ $g['by'] }}: {{ $g['label'] }}</td>
                            <td class="py-1 text-right tabular-nums">{{ $g['n'] }}</td>
                            <td class="py-1 text-right tabular-nums">{{ $g['scored'] ? $g['mae'] : '—' }}</td>
                            <td class="py-1 text-right tabular-nums">{{ $g['scored'] ? $g['wape'] . '%' : 'Too few' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="text-[11px] text-gray-500 mt-2">MAE: average miss in rooms per accommodation-night. WAPE: total miss as a share of the rooms occupied. Lower is better.</p>
            @endif
        </div>
    </div>
</section>
