@php
    // Shading for the map: up to 5 steps of one green, light (few visits) to dark (most).
    $ramp = ['#d4ebdc', '#a3d1b4', '#69b087', '#3a8a5b', '#1d5637'];
    $known = $countries->filter(fn ($r) => $r['key'] !== null);
    $max = (int) $known->max('visits');
    $steps = min(5, max(1, $max));
    $shade = fn (int $i) => $ramp[$steps === 1 ? 3 : (int) round(($i - 1) * 4 / ($steps - 1))];
    $classOf = fn (int $v) => max(1, (int) ceil($v / max(1, $max) * $steps));
    $legend = [];
    for ($i = 1; $i <= $steps; $i++) {
        $lo = (int) floor(($i - 1) * $max / $steps) + 1;
        $hi = (int) floor($i * $max / $steps);
        $legend[] = ['color' => $shade($i), 'label' => $lo === $hi ? number_format($lo) : number_format($lo).'–'.number_format($hi)];
    }
    $map = $known->mapWithKeys(fn ($r) => [strtolower($r['key']) => ['name' => $r['label'], 'visits' => $r['visits'], 'visitors' => $r['visitors'], 'color' => $shade($classOf($r['visits']))]]);
    $unknown = $countries->firstWhere('key', null);
    $unitLabel = $trend ? ['hour' => 'Hour', 'day' => 'Day', 'month' => 'Month'][$trend['unit']] : null;
@endphp

@if($trend)
<section class="bg-white rounded-xl border border-gray-200 p-5 mb-6" aria-labelledby="c-trend-h">
    <h3 id="c-trend-h" class="font-semibold text-gray-900 text-sm mb-3">Visitors from {{ $report->filterLabel('country', $report->filters['country']) }}, this period and the one before</h3>
    <x-chart.line :labels="$trend['labels']" :unit="$unitLabel" title="Visitors per {{ strtolower($unitLabel) }}"
        :series="[
            ['name' => 'This period', 'values' => $trend['visitors'], 'color' => 'var(--series-1)'],
            ['name' => 'Period before', 'values' => $trend['previous_visitors'], 'color' => 'var(--viz-muted)', 'dash' => true],
        ]"
        empty="No visits from this country in this period." />
</section>
@endif

<section class="bg-white rounded-xl border border-gray-200 p-5 mb-6" aria-labelledby="c-map-h">
    <h3 id="c-map-h" class="font-semibold text-gray-900 text-sm">Visits by country</h3>
    <p class="text-xs text-gray-500 mb-3">Darker means more visits. Hover over a country for its figures; the full list is below the map.</p>
    @if($known->isEmpty())
        <p class="text-sm text-gray-500 py-6 text-center">No visits with a known country in this period.</p>
    @else
    <figure class="viz-root" x-ref="fig" x-data="{
            data: @js($map), tip: null,
            async init() {
                const res = await fetch(@js(asset('analytics/world-map.svg')), { cache: 'force-cache' });
                if (! res.ok) return;
                this.$refs.map.innerHTML = await res.text();
                const svg = this.$refs.map.querySelector('svg');
                svg.setAttribute('class', 'w-full h-auto');
                svg.setAttribute('aria-hidden', 'true');
                svg.querySelectorAll('path').forEach(p => {
                    const code = p.id.replace(/^c-/, '');
                    p.dataset.name = p.querySelector('title')?.textContent || code.toUpperCase();
                    p.querySelector('title')?.remove();
                    p.setAttribute('fill', this.data[code]?.color || '#ebe8e1');
                    p.setAttribute('stroke', '#ffffff');
                    p.setAttribute('stroke-width', '0.5');
                });
            },
            hover(e) {
                const p = e.target.closest('path');
                if (! p) { this.tip = null; return; }
                const r = this.$refs.fig.getBoundingClientRect();
                const d = this.data[p.id.replace(/^c-/, '')];
                this.tip = { x: e.clientX - r.left, y: e.clientY - r.top, name: p.dataset.name,
                             line: d ? `${d.visitors.toLocaleString()} visitors · ${d.visits.toLocaleString()} visits` : 'No visits' };
            } }">
        <figcaption class="sr-only">World map of visits by country. The same figures are in the table below.</figcaption>
        <div x-ref="map" class="relative aspect-[1010/666] w-full max-w-4xl mx-auto" @mousemove="hover($event)" @mouseleave="tip = null"></div>
        <div class="viz-tip" x-show="tip" x-cloak :style="tip && `left: ${Math.min(tip.x + 12, $refs.fig.offsetWidth - 180)}px; top: ${tip.y + 12}px`">
            <div class="font-semibold" x-text="tip?.name"></div>
            <div style="color: var(--viz-muted)" x-text="tip?.line"></div>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs" style="color: var(--viz-muted)">
            <span>Visits:</span>
            @foreach($legend as $l)
                <span class="inline-flex items-center gap-1"><span class="viz-swatch" style="background: {{ $l['color'] }}"></span>{{ $l['label'] }}</span>
            @endforeach
            <span class="inline-flex items-center gap-1"><span class="viz-swatch" style="background: #ebe8e1"></span>None</span>
        </div>
    </figure>
    @endif
</section>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 mb-6">
    <section class="xl:col-span-2 bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="c-list-h">
        <h3 id="c-list-h" class="font-semibold text-gray-900 text-sm">All countries</h3>
        <p class="text-xs text-gray-500 mb-3">Select a country to see only its visits across the dashboard, including its trend over time.</p>
        @include('admin.analytics.dashboard._countries-table', ['rows' => $countries])
        @if($unknown)
            <p class="mt-2 text-xs text-gray-500">"Unknown" are visits whose country could not be found from the connection (for example some company networks and VPNs).</p>
        @endif
    </section>
    <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="c-cont-h">
        <h3 id="c-cont-h" class="font-semibold text-gray-900 text-sm mb-3">By continent</h3>
        <x-chart.bars format="pct" title="Share of visits by continent" empty="No visits in this period."
            :rows="$continents->map(fn ($r) => ['label' => $r['label'], 'value' => $r['share'], 'tip' => number_format($r['visits']).' visits · '.number_format($r['visitors']).' visitors'])" />
    </section>
</div>

<p class="text-xs text-gray-500">
    Countries come from the visitor's connection, looked up when the visit arrives; the address itself is not stored.
    <a href="https://db-ip.com" target="_blank" rel="noopener" class="hover:underline">IP data by DB-IP</a> (CC BY 4.0).
    Map based on <a href="https://github.com/VictorCazanave/svg-maps" target="_blank" rel="noopener" class="hover:underline">SVG Maps: World</a> by Victor Cazanave (CC BY 4.0), simplified.
    Flags from <a href="https://github.com/lipis/flag-icons" target="_blank" rel="noopener" class="hover:underline">flag-icons</a> (MIT).
</p>
