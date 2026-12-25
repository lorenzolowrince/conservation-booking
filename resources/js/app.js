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

// Public forms: once a form really sends (not stopped by validation or a
// confirm), its submit button shows a spinner and ignores further clicks, so a
// slow connection never leads to a double booking or enquiry. The button is
// disabled only on the next tick, after the browser has read the form data, so
// its own name/value is still sent. Forms that show their own progress opt out
// with data-no-busy. Coming back with the Back button resets the button.
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || !form.closest('[data-busy-forms]') || form.hasAttribute('data-no-busy') || form.target === '_blank') return;
    const button = e.submitter && e.submitter.matches('[class*="btn-"]') ? e.submitter : null;
    setTimeout(() => {
        if (e.defaultPrevented || !button) return;
        button.setAttribute('aria-busy', 'true');
        button.disabled = true;
        // Never leave a button stuck if the page does not navigate (e.g. a download).
        setTimeout(() => { button.removeAttribute('aria-busy'); button.disabled = false; }, 15000);
    }, 0);
});
window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    document.querySelectorAll('[data-busy-forms] [aria-busy="true"]').forEach((b) => { b.removeAttribute('aria-busy'); b.disabled = false; });
});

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
