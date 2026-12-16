// "Explore Our Destinations": scroll-triggered reveals (GSAP + ScrollTrigger).
//
// - Each photo opens from a slightly inset frame as it scrolls into view.
// - The story text beside it rises in, line group by line group.
// - Desktop only: the photo drifts a little slower than the page (parallax).
//
// Loaded on demand from app.js when the section is near, only for visitors
// who have not asked for reduced motion. Nothing is hidden until this runs,
// so without it (or if it fails) every destination simply shows.
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

export default function initStories(section) {
    const desktop = window.matchMedia('(min-width: 1024px) and (pointer: fine)').matches;

    section.querySelectorAll('[data-story-text]').forEach((text) => {
        gsap.from(text.children, {
            y: 26,
            autoAlpha: 0,
            duration: 0.9,
            ease: 'power3.out',
            stagger: 0.08,
            scrollTrigger: { trigger: text, start: 'top 88%', once: true },
        });
    });

    section.querySelectorAll('[data-story-media]').forEach((media) => {
        gsap.fromTo(media,
            { clipPath: 'inset(9% 7% 9% 7% round 1.4rem)', autoAlpha: 0.35 },
            {
                clipPath: 'inset(0% 0% 0% 0% round 1.4rem)',
                autoAlpha: 1,
                duration: 1.3,
                ease: 'power3.out',
                clearProps: 'clipPath',
                scrollTrigger: { trigger: media, start: 'top 90%', once: true },
            });

        const photo = media.querySelector('[data-story-photo]');
        if (desktop && photo) {
            gsap.fromTo(photo,
                { yPercent: -5, scale: 1.1 },
                { yPercent: 5, scale: 1.1, ease: 'none', scrollTrigger: { trigger: media, start: 'top bottom', end: 'bottom top', scrub: 0.6 } });
        }
    });

    // Lazy photos change the page height as they load: keep trigger points right.
    let refresh;
    section.querySelectorAll('img[loading="lazy"]').forEach((img) => {
        if (!img.complete) img.addEventListener('load', () => {
            clearTimeout(refresh);
            refresh = setTimeout(() => ScrollTrigger.refresh(), 150);
        }, { once: true });
    });
}
