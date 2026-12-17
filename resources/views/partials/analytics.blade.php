{{--
    Website analytics for this site (docs/analytics.md): the tracking script,
    and the notice asking whether a lasting anonymous visitor ID may be kept.
    Not shown to signed-in staff, so their own browsing is not counted.
    Visits are counted either way; the choice only decides whether return
    visits can be recognised. The notice reopens on the "analytics-consent"
    window event (the Privacy Notice has a button for it).
--}}
@if(\App\Analytics\Analytics::shouldTrackOwnSite())
<script defer src="{{ asset('a/script.js') }}?v={{ config('analytics.script_version') }}" data-site-id="{{ \App\Analytics\Analytics::ownTrackingId() }}"></script>

<div x-data="{
        open: false,
        init() {
            try {
                if (navigator.globalPrivacyControl === true || navigator.doNotTrack === '1') return;
                this.open = ! localStorage.getItem('_sa_consent');
            } catch (e) {}
        },
        choose(allow) {
            try {
                localStorage.setItem('_sa_consent', allow ? 'granted' : 'denied');
                if (! allow) localStorage.removeItem('_sa_vid');
            } catch (e) {}
            this.open = false;
        },
     }"
     x-on:analytics-consent.window="open = true"
     x-show="open" x-cloak x-transition.opacity
     role="dialog" aria-modal="false" aria-labelledby="sa-consent-title"
     class="fixed inset-x-3 bottom-3 sm:inset-x-auto sm:left-5 sm:bottom-5 z-[65] sm:max-w-sm bg-white rounded-2xl shadow-2xl ring-1 ring-gray-900/10 p-5">
    <p id="sa-consent-title" class="font-display font-semibold text-gray-900">Visitor statistics</p>
    <p class="mt-1.5 text-sm text-gray-600 leading-relaxed">
        We count visits to this site anonymously to make it better. May we keep a random ID on this device, so we can tell first visits from return visits? It holds no personal details.
        <a href="{{ route('privacy') }}" class="text-forest-700 font-medium underline underline-offset-2 hover:text-forest-800">Privacy Notice</a>
    </p>
    <div class="mt-4 flex gap-2">
        <button type="button" x-on:click="choose(true)"
                class="flex-1 rounded-xl bg-forest-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-forest-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-forest-600">Allow</button>
        <button type="button" x-on:click="choose(false)"
                class="flex-1 rounded-xl bg-gray-100 px-4 py-2.5 text-sm font-semibold text-gray-800 hover:bg-gray-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-forest-600">No thanks</button>
    </div>
</div>
@endif
