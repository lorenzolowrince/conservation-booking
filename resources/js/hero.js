// Homepage hero motion (decorative only — text is animated by CSS so the
// headline never waits for this file, keeping LCP fast).
//
//  - Entrance: the two far ridgelines rise out of the mist, the sun warms up.
//  - Scroll: on wide screens with a fine pointer, ridges drift at different
//    speeds (parallax) while the hero is on screen.
//
// Loaded on demand from app.js, only when a [data-hero] exists and the user
// has not asked for reduced motion.
import { gsap } from 'gsap';

export default function initHero(hero) {
    const far = hero.querySelectorAll('[data-hero-ridges] [data-ridge-layer="1"], [data-hero-ridges] [data-ridge-layer="2"]');
    const mid = hero.querySelector('[data-hero-ridges] [data-ridge-layer="3"]');
    const sun = hero.querySelector('[data-hero-sun]');

    // Entrance. Start values come from CSS (see app.css), so nothing jumps
    // while this file is loading.
    const tl = gsap.timeline({ defaults: { ease: 'power3.out' } });
    tl.to(far, { y: 0, opacity: 1, duration: 1.6, stagger: 0.18 });
    if (sun) tl.to(sun, { y: 0, opacity: 1, scale: 1, duration: 1.8 }, 0.1);

    // Parallax: desktop-class devices only, and only while the hero is visible.
    if (!window.matchMedia('(min-width: 1024px) and (pointer: fine)').matches) return;

    const layers = [
        ...[...far].map((el, i) => ({ el, speed: 0.10 - i * 0.03 })),
        ...(mid ? [{ el: mid, speed: 0.03 }] : []),
        ...(sun ? [{ el: sun, speed: 0.22 }] : []),
    ].map(({ el, speed }) => ({ speed, to: gsap.quickTo(el, 'y', { duration: 0.6, ease: 'power2.out' }) }));

    let visible = true;
    new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; }).observe(hero);

    let ticking = false;
    window.addEventListener('scroll', () => {
        if (!visible || ticking) return;
        ticking = true;
        requestAnimationFrame(() => {
            const y = window.scrollY;
            // Wait for the entrance to finish before taking over `y`.
            if (!tl.isActive()) layers.forEach(({ to, speed }) => to(y * speed));
            ticking = false;
        });
    }, { passive: true });
}
