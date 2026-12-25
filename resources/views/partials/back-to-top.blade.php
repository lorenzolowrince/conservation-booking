{{-- Back to top, on every public page (resources/js/back-to-top.js). The admin layout has its own. --}}
<button type="button" x-data="backToTop" x-show="show" x-cloak x-transition.opacity
        @scroll.window.passive="update()" @resize.window.passive="place()" @click="go()"
        :style="{ bottom: lift }"
        aria-label="Back to top" title="Back to top"
        class="fixed bottom-5 right-5 sm:bottom-6 sm:right-6 z-40 w-12 h-12 rounded-full bg-forest-700 text-white shadow-lg ring-1 ring-white/50 flex items-center justify-center hover:bg-forest-800 print:hidden">
    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m-7 7l7-7 7 7"/></svg>
</button>
