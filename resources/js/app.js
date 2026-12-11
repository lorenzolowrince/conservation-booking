import Alpine from 'alpinejs';
import focus from '@alpinejs/focus';
import collapse from '@alpinejs/collapse';
import intersect from '@alpinejs/intersect';

Alpine.plugin(focus);
Alpine.plugin(collapse);
Alpine.plugin(intersect);

// Flatpickr is only needed on the booking page — load it on demand so
// every other page stays light. Vite splits it (and its CSS) into its own chunk.
window.loadFlatpickr = async () => {
    const [{ default: flatpickr }] = await Promise.all([
        import('flatpickr'),
        import('flatpickr/dist/flatpickr.css'),
    ]);
    return flatpickr;
};

window.Alpine = Alpine;

Alpine.start();

// Homepage hero motion (GSAP). Its own chunk, fetched only when the page has
// a hero and the visitor hasn't asked for reduced motion, after the page is idle.
const hero = document.querySelector('[data-hero]');
if (hero && window.matchMedia('(prefers-reduced-motion: no-preference)').matches) {
    const run = () => import('./hero').then(({ default: initHero }) => initHero(hero));
    'requestIdleCallback' in window ? requestIdleCallback(run, { timeout: 1200 }) : setTimeout(run, 300);
}
