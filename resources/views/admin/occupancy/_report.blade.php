{{-- Detailed occupancy report: searchable, sortable, paged; exports use the same rows. --}}
@php
    [$head, $rows] = \App\Services\Occupancy\OccupancyDashboard::reportRows(['typeRows' => $typeRows, 'money' => $money]);
    $links = $typeRows->map(fn ($r) => route('admin.occupancy.index', array_merge($q, ['area' => $r['area_id'], 'accommodation' => $r['id']])))->all();
@endphp
<section id="report" class="scroll-mt-20 space-y-3" aria-labelledby="report-h"
         x-data="{ head: @js($head), rows: @js($rows), links: @js($links), q: '', sort: 6, dir: -1, page: 0, per: 10,
            get filtered() { const q = this.q.toLowerCase(); return this.rows.map((r, i) => ({ r, i })).filter(x => ! q || x.r.slice(0, 2).join(' ').toLowerCase().includes(q)); },
            get sorted() { const k = this.sort, d = this.dir; const v = x => { const s = x.r[k]; return typeof s === 'number' ? s : (s === '—' ? -1 : String(s).toLowerCase()); };
                return [...this.filtered].sort((a, b) => (v(a) > v(b) ? 1 : v(a) < v(b) ? -1 : 0) * d); },
            get pages() { return Math.max(1, Math.ceil(this.filtered.length / this.per)); },
            get shown() { return this.sorted.slice(this.page * this.per, this.page * this.per + this.per); },
            by(k) { this.dir = this.sort === k ? -this.dir : (k < 2 ? 1 : -1); this.sort = k; this.page = 0; } }">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 id="report-h" class="font-display font-bold text-gray-900 text-lg">Detailed occupancy report</h2>
            <p class="text-xs text-gray-500">{{ $filter->periodLabel() }} · one row per accommodation type · click a row to focus the dashboard on it</p>
        </div>
        <div class="flex gap-2">
            <label class="sr-only" for="rep-q">Search</label>
            <input id="rep-q" type="search" x-model="q" @input="page = 0" placeholder="Search area or accommodation" class="form-input py-2 text-sm w-64">
        </div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-600">
                <tr>
                    <template x-for="(h, k) in head" :key="k">
                        <th scope="col" class="px-3 py-2 font-semibold whitespace-nowrap" :class="k > 1 ? 'text-right' : 'text-left'" :aria-sort="sort === k ? (dir > 0 ? 'ascending' : 'descending') : 'none'">
                            <button type="button" class="inline-flex items-center gap-1 hover:text-forest-800" @click="by(k)">
                                <span x-text="h"></span><span x-show="sort === k" x-text="dir > 0 ? '▲' : '▼'" aria-hidden="true"></span>
                            </button>
                        </th>
                    </template>
                </tr>
            </thead>
            <tbody>
                <template x-for="x in shown" :key="x.i">
                    <tr class="border-t border-gray-100 hover:bg-forest-50/40 cursor-pointer" @click="window.location = links[x.i]">
                        <template x-for="(cell, k) in x.r" :key="k">
                            <td class="px-3 py-2 whitespace-nowrap" :class="k > 1 ? 'text-right tabular-nums' : (k === 1 ? 'font-medium text-gray-900' : 'text-gray-600')">
                                <template x-if="k === 1"><a :href="links[x.i]" class="hover:underline" x-text="cell" @click.stop></a></template>
                                <template x-if="k !== 1"><span x-text="typeof cell === 'number' && (head[k].includes('%')) ? cell.toFixed(1) + '%' : (typeof cell === 'number' && head[k].includes('RM') ? 'RM ' + cell.toLocaleString('en-MY', { minimumFractionDigits: 2 }) : cell)"></span></template>
                            </td>
                        </template>
                    </tr>
                </template>
                <tr x-show="filtered.length === 0"><td :colspan="head.length" class="px-3 py-6 text-center text-gray-500">No accommodation matches.</td></tr>
            </tbody>
        </table>
    </div>
    <div class="flex items-center justify-between text-xs text-gray-600" x-show="pages > 1">
        <span x-text="`Page ${page + 1} of ${pages} · ${filtered.length} rows`"></span>
        <div class="flex gap-2">
            <button type="button" class="btn-secondary py-1 px-3 text-xs" :disabled="page === 0" @click="page--">Previous</button>
            <button type="button" class="btn-secondary py-1 px-3 text-xs" :disabled="page >= pages - 1" @click="page++">Next</button>
        </div>
    </div>
    <noscript>
        <table class="min-w-full text-sm bg-white">
            <tr>@foreach($head as $h)<th class="px-3 py-2 text-left">{{ $h }}</th>@endforeach</tr>
            @foreach($rows as $r)<tr>@foreach($r as $cell)<td class="px-3 py-2">{{ $cell }}</td>@endforeach</tr>@endforeach
        </table>
    </noscript>
</section>
