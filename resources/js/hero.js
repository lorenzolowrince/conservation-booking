// Homepage hero parallax (decorative only). The entrance is pure CSS (see
// app.css), so nothing here affects first paint.
//
// On wide screens with a fine pointer, the far ridgelines and the sun drift at
// different speeds while the hero is on screen. Both are their own compositor
// layers, so moving them never repaints the SVG.
//
// Loaded on demand from app.js, only on desktop-class devices that have not
// asked for reduced motion.
import { gsap } from 'gsap';

export default function initHero(hero) {
    const layers = [
        [hero.querySelector('[data-ridge-back]'), 0.08],
        [hero.querySelector('[data-hero-sun]'), 0.22],
    ]
        .filter(([el]) => el)
        .map(([el, speed]) => ({ el, speed, to: gsap.quickTo(el, 'y', { duration: 0.6, ease: 'power2.out' }) }));

    if (!layers.length) return;

    // Wait for the CSS entrance to finish before taking over `transform`.
    const entrance = layers.flatMap(({ el }) => el.getAnimations?.() ?? []).map((a) => a.finished.catch(() => {}));

    Promise.all(entrance).then(() => {
        let visible = true;
        new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; }).observe(hero);

        let ticking = false;
        const update = () => {
            const y = window.scrollY;
            layers.forEach(({ to, speed }) => to(y * speed));
            ticking = false;
        };
        window.addEventListener('scroll', () => {
            if (!visible || ticking) return;
            ticking = true;
            requestAnimationFrame(update);
        }, { passive: true });
        update();
    });
}
