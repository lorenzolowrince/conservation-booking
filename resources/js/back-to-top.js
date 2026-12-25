/**
 * Public "Back to top" button (partials/back-to-top). Shows once the page has
 * been scrolled, and sits above any [data-bottom-bar] (announcement, status
 * notice, phone booking bar) that would otherwise cover it.
 */
export default () => ({
    show: false,
    lift: null,
    observer: null,

    init() {
        this.update();
        // Also fires when a bar is closed or appears.
        this.observer = new ResizeObserver(() => this.place());
        document.querySelectorAll('[data-bottom-bar]').forEach((bar) => this.observer.observe(bar));
    },

    destroy() {
        this.observer?.disconnect();
    },

    update() {
        this.show = window.scrollY > 400;
    },

    place() {
        const corner = document.documentElement.clientWidth - 80; // button width plus its margin
        const heights = [...document.querySelectorAll('[data-bottom-bar]')]
            .map((bar) => bar.getBoundingClientRect())
            .filter((box) => box.height > 0 && box.right > corner)
            .map((box) => window.innerHeight - box.top);
        this.lift = heights.length ? `${Math.max(...heights) + 12}px` : null;
    },

    go() {
        const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({ top: 0, behavior: still ? 'auto' : 'smooth' });
        document.getElementById('main')?.focus({ preventScroll: true });
    },
});
