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

// Photo galleries (Swiper + full-size viewer). Own chunk, fetched only on pages
// that have one, once it is close to the viewport.
const galleries = document.querySelectorAll('[data-gallery]');
if (galleries.length) {
    const load = () => import('./gallery').then(({ default: initGalleries }) => initGalleries(galleries));
    if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver((entries) => {
            if (entries.some((e) => e.isIntersecting)) { io.disconnect(); load(); }
        }, { rootMargin: '400px 0px' });
        galleries.forEach((g) => io.observe(g));
    } else {
        load();
    }
}

// "Explore Our Destinations" scroll reveals (GSAP + ScrollTrigger). Own chunk,
// fetched when the section is getting close, never with reduced motion.
const stories = document.querySelector('[data-story-section]');
if (stories && window.matchMedia('(prefers-reduced-motion: no-preference)').matches) {
    const load = () => import('./stories').then(({ default: initStories }) => initStories(stories));
    if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver((entries) => {
            if (entries.some((e) => e.isIntersecting)) { io.disconnect(); load(); }
        }, { rootMargin: '600px 0px' });
        io.observe(stories);
    } else {
        load();
    }
}

// Homepage hero parallax (GSAP). Its own chunk, fetched only when the page has
// a hero, on desktop-class devices that allow motion, after the page is idle.
// Phones and tablets never download it; the entrance animation is CSS.
const hero = document.querySelector('[data-hero]');
if (hero && window.matchMedia('(prefers-reduced-motion: no-preference) and (min-width: 1024px) and (pointer: fine)').matches) {
    const run = () => import('./hero').then(({ default: initHero }) => initHero(hero));
    'requestIdleCallback' in window ? requestIdleCallback(run, { timeout: 1200 }) : setTimeout(run, 300);

    // Morning mist over the hero photo (Vanta FOG + a trimmed three.js). Same
    // devices as the parallax, and skipped when the visitor saves data.
    const fog = hero.querySelector('[data-hero-fog]');
    if (fog && !navigator.connection?.saveData) {
        const runFog = () => import('./fog').then(({ default: initFog }) => initFog(fog));
        const later = () => setTimeout(() => {
            'requestIdleCallback' in window ? requestIdleCallback(runFog, { timeout: 2000 }) : runFog();
        }, 400);
        document.readyState === 'complete' ? later() : window.addEventListener('load', later, { once: true });
    }
}
