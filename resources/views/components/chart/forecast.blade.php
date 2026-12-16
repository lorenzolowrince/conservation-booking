{{--
    Occupancy over time, one axis (0-100% of operational rooms), three kinds of figure kept apart:
    past actual occupancy (solid forest), confirmed future occupancy (solid ochre) and the
    forecast (dashed blue) with its 10th-90th percentile band. A "Today" line separates past and future.
    points: [['date' => Y-m-d, 'actual' => ?float] (past) | ['date', 'confirmed', 'expected', 'low', 'high', 'estimated' => bool] (future)].
--}}
@props(['points', 'title', 'empty' => 'No accommodation to show for this selection.'])
@php
    $points = array_values($points);
    $n = count($points);
    $hasData = $n > 0;
    $estimated = collect($points)->contains(fn ($p) => ! empty($p['estimated']));
    [$W, $H, $pl, $pr, $pt, $pb] = [720, 240, 44, 16, 14, 30];
    $step = $n > 1 ? ($W - $pl - $pr) / ($n - 1) : 0;
    $x = fn ($i) => round($pl + $i * $step, 2);
    $y = fn ($v) => round($pt + (1 - max(0, min(100, (float) $v)) / 100) * ($H - $pt - $pb), 2);
    $path = function (string $key) use ($points, $x, $y) {
        $d = ''; $pen = 'M';
        foreach ($points as $i => $p) {
            if (! array_key_exists($key, $p) || $p[$key] === null) { $pen = 'M'; continue; }
            $d .= $pen . $x($i) . ' ' . $y($p[$key]) . ' '; $pen = 'L';
        }
        return trim($d);
    };
    $todayIdx = collect($points)->search(fn ($p) => array_key_exists('confirmed', $p));
    $band = '';
    if ($estimated) {
        $future = collect($points)->filter(fn ($p) => ! empty($p['estimated']));
        $top = $future->map(fn ($p, $i) => $x($i) . ' ' . $y($p['high']))->join(' L');
        $bottom = $future->reverse()->map(fn ($p, $i) => $x($i) . ' ' . $y($p['low']))->join(' L');
        $band = $top ? 'M' . $top . ' L' . $bottom . ' Z' : '';
    }
    $every = max(1, (int) ceil($n / 8));
    $pct = fn ($v) => $v === null ? '—' : number_format((float) $v, 1) . '%';
    $tips = collect($points)->map(fn ($p, $i) => [
        'x' => $x($i),
        'label' => \Illuminate\Support\Carbon::parse($p['date'])->format('D d M Y'),
        'rows' => array_values(array_filter([
            array_key_exists('actual', $p) ? ['name' => 'Actual', 'value' => $pct($p['actual']), 'color' => 'var(--series-1)'] : null,
            array_key_exists('confirmed', $p) ? ['name' => 'Confirmed', 'value' => $pct($p['confirmed']), 'color' => 'var(--series-2)'] : null,
            ! empty($p['estimated']) ? ['name' => 'Forecast (estimate)', 'value' => $pct($p['expected']) . ' (' . $pct($p['low']) . '–' . $pct($p['high']) . ')', 'color' => 'var(--series-3)'] : null,
        ])),
    ])->all();
@endphp
<figure class="viz-root" style="--series-3: #3b6ea8" x-data="{ i: null, pts: @js($tips), W: {{ $W }},
        at(e) { const r = this.$refs.svg.getBoundingClientRect(); const sx = (e.clientX - r.left) * this.W / r.width;
                this.i = Math.max(0, Math.min(this.pts.length - 1, Math.round((sx - {{ $pl }}) / {{ $step ?: 1 }}))); },
        left() { const r = this.$refs.svg.getBoundingClientRect(); const px = this.i === null ? 0 : this.pts[this.i].x * r.width / this.W; return Math.min(px + 10, r.width - 220); } }">
    <figcaption class="sr-only">{{ $title }}</figcaption>
    @if(! $hasData)
        <p class="text-sm text-gray-500 py-6 text-center">{{ $empty }}</p>
    @else
    <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs mb-2" style="color: var(--viz-text)">
        <span><span class="viz-key mr-1" style="background: var(--series-1)"></span>Actual (past nights)</span>
        <span><span class="viz-key mr-1" style="background: var(--series-2)"></span>Confirmed reservations</span>
        @if($estimated)
        <span><span class="viz-key mr-1" style="background: repeating-linear-gradient(90deg, var(--series-3) 0 4px, transparent 4px 6px)"></span>Forecast (estimate)</span>
        <span><span class="viz-swatch mr-1" style="background: color-mix(in oklab, var(--series-3) 18%, transparent)"></span>Likely range</span>
        @endif
    </div>
    <svg x-ref="svg" viewBox="0 0 {{ $W }} {{ $H }}" class="w-full h-auto" role="img" aria-label="{{ $title }}">
        @foreach([0, 25, 50, 75, 100] as $t)
        <line x1="{{ $pl }}" x2="{{ $W - $pr }}" y1="{{ $y($t) }}" y2="{{ $y($t) }}" stroke="var(--viz-grid)" stroke-width="1" />
        <text x="{{ $pl - 8 }}" y="{{ $y($t) + 4 }}" text-anchor="end" font-size="11" fill="var(--viz-muted)">{{ $t }}%</text>
        @endforeach
        @foreach($points as $i => $p)
            @if($i % $every === 0)
            <text x="{{ $x($i) }}" y="{{ $H - 10 }}" text-anchor="middle" font-size="11" fill="var(--viz-muted)">{{ \Illuminate\Support\Carbon::parse($p['date'])->format('d M') }}</text>
            @endif
        @endforeach
        @if($band)<path d="{{ $band }}" fill="var(--series-3)" fill-opacity="0.16" stroke="none" />@endif
        @if($todayIdx !== false)
            <line x1="{{ $x($todayIdx) }}" x2="{{ $x($todayIdx) }}" y1="{{ $pt }}" y2="{{ $H - $pb }}" stroke="var(--viz-muted)" stroke-width="1" stroke-dasharray="2 3" />
            <text x="{{ $x($todayIdx) + 4 }}" y="{{ $pt + 10 }}" font-size="11" fill="var(--viz-muted)">Today</text>
        @endif
        <path d="{{ $path('actual') }}" fill="none" stroke="var(--series-1)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
        <path d="{{ $path('confirmed') }}" fill="none" stroke="var(--series-2)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
        @if($estimated)
        <path d="{{ $path('expected') }}" fill="none" stroke="var(--series-3)" stroke-width="2" stroke-dasharray="6 4" stroke-linejoin="round" stroke-linecap="round" />
        @endif
        <g x-show="i !== null" x-cloak>
            <line :x1="i !== null ? pts[i].x : 0" :x2="i !== null ? pts[i].x : 0" y1="{{ $pt }}" y2="{{ $H - $pb }}" stroke="var(--viz-muted)" stroke-width="1" />
        </g>
        <rect x="{{ $pl - $step / 2 }}" y="0" width="{{ $W - $pl - $pr + $step }}" height="{{ $H - $pb }}" fill="transparent" tabindex="0"
              aria-label="{{ $title }}: use the arrow keys to read each night"
              @pointermove="at($event)" @pointerleave="i = null" @focus="i = i ?? {{ $todayIdx !== false ? $todayIdx : 0 }}" @blur="i = null"
              @keydown.arrow-right.prevent="i = Math.min(pts.length - 1, (i ?? -1) + 1)" @keydown.arrow-left.prevent="i = Math.max(0, (i ?? 1) - 1)"
              style="outline: none" />
    </svg>
    <div class="viz-tip" x-show="i !== null" x-cloak :style="`left: ${left()}px; top: 28px`" aria-live="polite">
        <div style="color: var(--viz-muted)" x-text="i !== null ? pts[i].label : ''"></div>
        <template x-for="row in (i !== null ? pts[i].rows : [])">
            <div class="flex items-center gap-2"><span class="viz-key" :style="`background: ${row.color}`"></span><span class="font-semibold" x-text="row.value"></span><span style="color: var(--viz-muted)" x-text="row.name"></span></div>
        </template>
    </div>
    <details class="mt-2 text-xs" style="color: var(--viz-muted)">
        <summary class="cursor-pointer select-none">Show as table</summary>
        <div class="max-h-72 overflow-y-auto mt-2">
        <table class="w-full">
            <thead><tr class="text-left"><th class="py-1 pr-2 font-semibold">Night</th><th class="py-1 text-right font-semibold">Actual</th><th class="py-1 text-right font-semibold">Confirmed</th><th class="py-1 text-right font-semibold">Forecast (range)</th></tr></thead>
            <tbody>
                @foreach($points as $p)
                <tr class="border-t" style="border-color: var(--viz-grid); color: var(--viz-text)">
                    <td class="py-1 pr-2">{{ \Illuminate\Support\Carbon::parse($p['date'])->format('D d M Y') }}</td>
                    <td class="py-1 text-right tabular-nums">{{ array_key_exists('actual', $p) ? $pct($p['actual']) : '' }}</td>
                    <td class="py-1 text-right tabular-nums">{{ array_key_exists('confirmed', $p) ? $pct($p['confirmed']) : '' }}</td>
                    <td class="py-1 text-right tabular-nums">{{ ! empty($p['estimated']) ? $pct($p['expected']) . ' (' . $pct($p['low']) . '–' . $pct($p['high']) . ')' : '' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </details>
    @endif
</figure>
