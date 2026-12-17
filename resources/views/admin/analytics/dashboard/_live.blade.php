{{--
    Who is on the website now. Polls live.json every 15 seconds while this
    tab is visible (no WebSockets or background workers needed).
--}}
<div x-data="{
        d: null, failed: false, timer: null,
        async load() {
            if (document.hidden) return;
            try {
                const res = await fetch(@js(route('admin.websites.live', $website)), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (! res.ok) throw new Error(res.status);
                this.d = await res.json(); this.failed = false;
            } catch (e) { this.failed = true; }
        },
        init() {
            this.load();
            this.timer = setInterval(() => this.load(), 15000);
            document.addEventListener('visibilitychange', () => { if (! document.hidden) this.load(); });
        },
        destroy() { clearInterval(this.timer); },
        peak() { return Math.max(1, ...(this.d?.minutes || []).map(m => m.value)); },
        ago(s) { return s < 60 ? `${s} s ago` : `${Math.floor(s / 60)} min ago`; },
     }">

    <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
        <section class="bg-white rounded-xl border border-gray-200 p-5" aria-labelledby="l-now-h">
            <h3 id="l-now-h" class="text-xs text-gray-500">On the website now</h3>
            <div class="mt-1 flex items-center gap-3">
                <span class="w-3 h-3 rounded-full" :class="d && d.active ? 'bg-forest-600 animate-pulse' : 'bg-gray-300'" aria-hidden="true"></span>
                <span class="text-4xl font-display font-bold text-gray-900 tabular-nums" x-text="d ? d.active.toLocaleString() : '…'" aria-live="polite"></span>
            </div>
            <p class="mt-2 text-xs text-gray-500">
                Visitors active in the last {{ \App\Analytics\Reports\Report::LIVE_MINUTES }} minutes. Updates every 15 seconds while this page is open.
            </p>
            <p class="mt-1 text-xs text-gray-500" x-show="d && ! failed">Last updated <span x-text="d?.updated"></span> ({{ $tz }})</p>
            <p class="mt-1 text-xs text-red-700" x-show="failed" x-cloak role="alert">Could not refresh. Trying again in a few seconds.</p>
        </section>

        <section class="xl:col-span-2 bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="l-min-h">
            <h3 id="l-min-h" class="font-semibold text-gray-900 text-sm">Page views per minute, last 30 minutes</h3>
            <div class="mt-3 viz-root" x-data="{ tip: null }">
                <div class="flex items-end gap-[2px] h-28" role="img" :aria-label="d ? `Page views per minute: ${d.minutes.map(m => m.value).reduce((a, b) => a + b, 0)} in the last 30 minutes` : 'Loading'">
                    <template x-for="(m, i) in (d?.minutes || [])" :key="i">
                        <div class="flex-1 h-full flex items-end" @mouseenter="tip = { i, m }" @mouseleave="tip = null">
                            <div class="w-full rounded-t-[3px]" :style="`height: ${m.value ? Math.max(4, m.value / peak() * 100) : 0}%; background: var(--series-1)`"></div>
                        </div>
                    </template>
                </div>
                <div class="h-px w-full" style="background: var(--viz-grid)"></div>
                <div class="mt-1 flex justify-between text-[11px]" style="color: var(--viz-muted)">
                    <span x-text="d?.minutes[0]?.label"></span><span x-show="d" x-text="`highest: ${peak()} a minute`"></span><span>now</span>
                </div>
                <div class="viz-tip" x-show="tip" x-cloak :style="tip && `left: ${Math.min(tip.i / 30 * 100, 80)}%; top: 0`">
                    <span class="font-semibold" x-text="tip?.m.value"></span> <span style="color: var(--viz-muted)" x-text="`page views at ${tip?.m.label}`"></span>
                </div>
            </div>
        </section>
        <section class="bg-white rounded-xl border border-gray-200 p-5 min-w-0" aria-labelledby="l-pages-h">
            <h3 id="l-pages-h" class="font-semibold text-gray-900 text-sm mb-3">Pages open now</h3>
            <ul class="space-y-2 text-sm">
                <template x-for="p in (d?.pages || [])" :key="p.path">
                    <li class="flex items-center justify-between gap-3">
                        <span class="font-mono text-xs text-gray-900 truncate" :title="p.path" x-text="p.path"></span>
                        <span class="tabular-nums text-gray-600" x-text="p.visits"></span>
                    </li>
                </template>
                <li x-show="d && ! d.pages.length" class="text-gray-500">None right now.</li>
            </ul>
        </section>
    </div>

    <div>
        <section class="bg-white rounded-xl border border-gray-200 overflow-hidden min-w-0" aria-labelledby="l-visits-h">
            <div class="px-5 pt-5 pb-3">
                <h3 id="l-visits-h" class="font-semibold text-gray-900 text-sm">Visits in progress</h3>
                <p class="text-xs text-gray-500">Most recent activity first, up to 50. No visitor is identified: only the country and the kind of device are known.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500">
                        <tr>
                            <th class="px-4 py-2 font-medium">Country</th>
                            <th class="px-4 py-2 font-medium">Current page</th>
                            <th class="px-4 py-2 font-medium">Device and browser</th>
                            <th class="px-4 py-2 font-medium">Came from</th>
                            <th class="px-4 py-2 font-medium text-right">Pages</th>
                            <th class="px-4 py-2 font-medium text-right">Visit so far</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="(v, i) in (d?.visits || [])" :key="i">
                            <tr>
                                <td class="px-4 py-2 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-2">
                                        <template x-if="v.flag"><img :src="v.flag" alt="" width="20" height="15" class="w-5 h-[15px] rounded-[2px] ring-1 ring-black/10 object-cover"></template>
                                        <span x-text="v.country"></span>
                                    </span>
                                </td>
                                <td class="px-4 py-2 font-mono text-xs text-gray-900 max-w-[14rem] truncate" :title="v.page" x-text="v.page"></td>
                                <td class="px-4 py-2 text-gray-600 whitespace-nowrap" x-text="`${v.device} · ${v.browser} on ${v.os}`"></td>
                                <td class="px-4 py-2 text-gray-600 whitespace-nowrap" x-text="v.referrer ? `${v.source} (${v.referrer})` : v.source"></td>
                                <td class="px-4 py-2 text-right tabular-nums" x-text="v.pages"></td>
                                <td class="px-4 py-2 text-right text-gray-600 whitespace-nowrap tabular-nums" :title="`Started ${v.started}, last activity ${ago(v.last)}`" x-text="`${v.minutes} min · ${ago(v.last)}`"></td>
                            </tr>
                        </template>
                        <tr x-show="d && ! d.visits.length"><td colspan="6" class="px-4 py-8 text-center text-gray-500">Nobody is on the website at the moment.</td></tr>
                        <tr x-show="! d"><td colspan="6" class="px-4 py-8 text-center text-gray-500">Loading…</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

    </div>
</div>
