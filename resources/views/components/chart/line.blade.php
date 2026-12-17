{{--
    Lines over months (or any labels), one unit, one axis. series: [['name' =>, 'values' => [...], 'color' => css, 'dash' => optional]].
    format: count | rm | pct (pct runs the axis 0-100%). A null value is a gap ("—" in the table).
    A crosshair snaps to the nearest month and lists every series; arrow keys move it.
--}}
@props(['labels', 'series', 'title', 'format' => 'count', 'empty' => 'Nothing to show for this selection.', 'unit' => 'Month'])
@php
    $labels = array_values($labels);
    $n = count($labels);
    $fmt = fn ($v) => $v === null ? '—' : match ($format) { 'rm' => 'RM ' . number_format((float) $v, 0), 'pct' => number_format((float) $v, 1) . '%', default => number_format((float) $v) };
    $tick = function ($v) use ($format) {
        if ($format === 'pct') { return round($v) . '%'; }
        $prefix = $format === 'rm' ? 'RM ' : '';
        return $v >= 10000 ? $prefix . rtrim(rtrim(number_format($v / 1000, 1), '0'), '.') . 'K' : $prefix . number_format($v);
    };
    $all = collect($series)->flatMap(fn ($s) => $s['values']);
    $hasData = $n > 0 && $all->sum(fn ($v) => abs((float) $v)) > 0;
    // Nice round top of the axis.
    $raw = max(1, (float) $all->max());
    $mag = 10 ** floor(log10($raw));
    $niceMax = collect([1, 2, 2.5, 5, 10])->map(fn ($m) => $m * $mag)->first(fn ($c) => $c >= $raw) ?? 10 * $mag;
    if ($format === 'count' && $niceMax < 4) { $niceMax = 4; }
    if ($format === 'pct') { $niceMax = 100; }
    $minVal = min(0, (float) $all->min());
    [$W, $H, $pl, $pr, $pt, $pb] = [640, 220, 56, 64, 12, 28];
    $step = $n > 1 ? ($W - $pl - $pr) / ($n - 1) : 0;
    $x = fn ($i) => $pl + $i * $step;
    $y = fn ($v) => $pt + (1 - (((float) $v - $minVal) / max(1e-9, $niceMax - $minVal))) * ($H - $pt - $pb);
    $every = max(1, (int) ceil($n / 12));
    $ends = collect($series)->map(fn ($s) => $y((float) (end($s['values']) ?: 0)))->all();
    $endLabels = count($ends) < 2 || abs($ends[0] - $ends[1]) >= 14;
    $points = collect(range(0, max(0, $n - 1)))->map(fn ($i) => [
        'label' => $labels[$i] ?? '',
        'x' => round($x($i), 2),
        'rows' => collect($series)->map(fn ($s) => ['name' => $s['name'], 'color' => $s['color'], 'value' => $fmt($s['values'][$i] ?? 0)])->all(),
    ])->all();
@endphp
<figure class="viz-root" x-data="{ i: null, pts: @js($points), W: {{ $W }},
        at(e) { const r = this.$refs.svg.getBoundingClientRect(); const sx = (e.clientX - r.left) * this.W / r.width;
                this.i = Math.max(0, Math.min(this.pts.length - 1, Math.round((sx - {{ $pl }}) / {{ $step ?: 1 }}))); },
        left() { const r = this.$refs.svg.getBoundingClientRect(); return this.i === null ? 0 : this.pts[this.i].x * r.width / this.W; } }">
    <figcaption class="sr-only">{{ $title }}</figcaption>
    @if(! $hasData)
        <p class="text-sm text-gray-500 py-6 text-center">{{ $empty }}</p>
    @else
    @if(count($series) > 1)
    <div class="flex gap-4 text-xs mb-2" style="color: var(--viz-text)">
        @foreach($series as $s)<span><span class="viz-key mr-1" style="{{ ! empty($s['dash']) ? 'background: repeating-linear-gradient(90deg, ' . $s['color'] . ' 0 4px, transparent 4px 6px)' : 'background: ' . $s['color'] }}"></span>{{ $s['name'] }}</span>@endforeach
    </div>
    @endif
    <svg x-ref="svg" viewBox="0 0 {{ $W }} {{ $H }}" class="w-full h-auto" role="img" aria-label="{{ $title }}">
        @foreach([0, 0.25, 0.5, 0.75, 1] as $t)
        @php $v = $minVal + $t * ($niceMax - $minVal); $yy = round($y($v), 2); @endphp
        <line x1="{{ $pl }}" x2="{{ $W - $pr }}" y1="{{ $yy }}" y2="{{ $yy }}" stroke="var(--viz-grid)" stroke-width="1" />
        <text x="{{ $pl - 8 }}" y="{{ $yy + 4 }}" text-anchor="end" font-size="11" fill="var(--viz-muted)" style="font-variant-numeric: tabular-nums">{{ $tick($v) }}</text>
        @endforeach
        @foreach($labels as $i => $label)
            @if(($i % $every === 0 && $n - 1 - $i >= $every) || $i === $n - 1)
            <text x="{{ round($x($i), 2) }}" y="{{ $H - 8 }}" text-anchor="middle" font-size="11" fill="var(--viz-muted)">{{ $label }}</text>
            @endif
        @endforeach
        @foreach($series as $si => $s)
            @php
                $d = ''; $pen = 'M';
                foreach (array_values($s['values']) as $i => $v) {
                    if ($v === null) { $pen = 'M'; continue; }
                    $d .= $pen . round($x($i), 2) . ' ' . round($y($v), 2) . ' '; $pen = 'L';
                }
                $last = collect($s['values'])->filter(fn ($v) => $v !== null)->keys()->last();
            @endphp
            <path d="{{ trim($d) }}" fill="none" stroke="{{ $s['color'] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" @if(! empty($s['dash'])) stroke-dasharray="6 4" @endif />
            @if($last !== null)
            <circle cx="{{ round($x($last), 2) }}" cy="{{ round($y($s['values'][$last]), 2) }}" r="4" fill="{{ $s['color'] }}" stroke="var(--viz-surface)" stroke-width="2" />
            @if($endLabels)
            <text x="{{ round($x($last), 2) + 8 }}" y="{{ round($y($s['values'][$last]), 2) + 4 }}" font-size="11" fill="var(--viz-text)" style="font-variant-numeric: tabular-nums">{{ $tick($s['values'][$last]) }}</text>
            @endif
            @endif
        @endforeach
        {{-- Crosshair --}}
        <g x-show="i !== null" x-cloak>
            <line :x1="i !== null ? pts[i].x : 0" :x2="i !== null ? pts[i].x : 0" y1="{{ $pt }}" y2="{{ $H - $pb }}" stroke="var(--viz-muted)" stroke-width="1" />
        </g>
        <rect x="{{ $pl - $step / 2 }}" y="0" width="{{ $W - $pl - $pr + $step }}" height="{{ $H - $pb }}" fill="transparent" tabindex="0"
              aria-label="{{ $title }}: use the arrow keys to read each {{ strtolower($unit) }}"
              @pointermove="at($event)" @pointerleave="i = null" @focus="i = i ?? pts.length - 1" @blur="i = null"
              @keydown.arrow-right.prevent="i = Math.min(pts.length - 1, (i ?? -1) + 1)" @keydown.arrow-left.prevent="i = Math.max(0, (i ?? 1) - 1)"
              style="outline: none" />
    </svg>
    <div class="viz-tip" x-show="i !== null" x-cloak :style="`left: ${left() + 10}px; top: 8px`" aria-live="polite">
        <div style="color: var(--viz-muted)" x-text="i !== null ? pts[i].label : ''"></div>
        <template x-for="row in (i !== null ? pts[i].rows : [])">
            <div class="flex items-center gap-2"><span class="viz-key" :style="`background: ${row.color}`"></span><span class="font-semibold" x-text="row.value"></span><span style="color: var(--viz-muted)" x-text="row.name"></span></div>
        </template>
    </div>
    <details class="mt-2 text-xs" style="color: var(--viz-muted)">
        <summary class="cursor-pointer select-none">Show as table</summary>
        <table class="w-full mt-2">
            <thead><tr class="text-left"><th class="py-1 pr-2 font-semibold">{{ $unit }}</th>@foreach($series as $s)<th class="py-1 text-right font-semibold">{{ $s['name'] }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach($labels as $i => $label)
                <tr class="border-t" style="border-color: var(--viz-grid); color: var(--viz-text)">
                    <td class="py-1 pr-2">{{ $label }}</td>
                    @foreach($series as $s)<td class="py-1 text-right" style="font-variant-numeric: tabular-nums">{{ $fmt($s['values'][$i] ?? 0) }}</td>@endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
    </details>
    @endif
</figure>
