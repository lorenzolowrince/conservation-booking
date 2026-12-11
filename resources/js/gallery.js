// Photo galleries (components/photo-gallery). Loaded on demand from app.js,
// only when a [data-gallery] is on the page.
//
//  - The row becomes a Swiper carousel (touch, keyboard, prev/next).
//  - Clicking a photo opens it full size in a native <dialog>: focus is
//    trapped and Escape closes it for free; arrow keys move between photos.
import Swiper from 'swiper';
import { A11y, Keyboard, Navigation } from 'swiper/modules';
import 'swiper/css';

export default function initGalleries(roots) {
    roots.forEach(initGallery);
}

function initGallery(root) {
    const photos = JSON.parse(root.querySelector('[data-gallery-photos]')?.textContent || '[]');
    const controls = root.querySelector('[data-gallery-controls]');
    const count = root.querySelector('[data-gallery-count]');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const swiper = new Swiper(root.querySelector('.gallery-swiper'), {
        modules: [A11y, Keyboard, Navigation],
        slidesPerView: 'auto',
        spaceBetween: 16,
        speed: reduceMotion ? 0 : 600,
        grabCursor: true,
        watchSlidesProgress: true,
        keyboard: { enabled: true, onlyInViewport: true },
        a11y: { enabled: true, slideRole: 'listitem', containerRoleDescriptionMessage: null, itemRoleDescriptionMessage: null },
        navigation: {
            prevEl: root.querySelector('[data-gallery-prev]'),
            nextEl: root.querySelector('[data-gallery-next]'),
            disabledClass: 'is-disabled',
        },
        breakpoints: { 1024: { spaceBetween: 24 } },
        on: {
            init(s) { updateCount(s); },
            slideChange(s) { updateCount(s); },
        },
    });

    function updateCount(s) {
        if (count) count.textContent = `${s.activeIndex + 1} / ${photos.length}`;
    }

    if (controls && swiper.isLocked === false) controls.hidden = false;
    swiper.on('lock', () => controls && (controls.hidden = true));
    swiper.on('unlock', () => controls && (controls.hidden = false));

    // ---------------- Full-size viewer ----------------
    const dialog = root.querySelector('dialog');
    const full = dialog.querySelector('[data-gallery-full]');
    const caption = dialog.querySelector('[data-gallery-caption]');
    const position = dialog.querySelector('[data-gallery-position]');
    let current = 0;
    let opener = null;

    const show = (i) => {
        current = (i + photos.length) % photos.length;
        const photo = photos[current];
        full.src = photo.src;
        full.alt = photo.alt || '';
        caption.textContent = [photo.alt, photo.caption].filter(Boolean).join(' — ');
        position.textContent = photos.length > 1 ? `${current + 1} / ${photos.length}` : '';
    };

    root.querySelectorAll('[data-gallery-open]').forEach((button) => {
        button.addEventListener('click', () => {
            opener = button;
            show(Number(button.dataset.galleryOpen));
            dialog.showModal();
        });
    });

    const step = (d) => show(current + d);
    dialog.querySelector('[data-gallery-full-prev]').addEventListener('click', () => step(-1));
    dialog.querySelector('[data-gallery-full-next]').addEventListener('click', () => step(1));
    dialog.querySelector('[data-gallery-close]').addEventListener('click', () => dialog.close());
    dialog.querySelectorAll('[data-gallery-full-prev], [data-gallery-full-next]').forEach((b) => (b.hidden = photos.length < 2));

    dialog.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft') { e.preventDefault(); step(-1); }
        if (e.key === 'ArrowRight') { e.preventDefault(); step(1); }
    });
    // Click on the dark backdrop (outside the photo and controls) closes.
    dialog.addEventListener('click', (e) => {
        if (e.target === dialog || e.target.parentElement === dialog.querySelector('figure')) dialog.close();
    });
    dialog.addEventListener('close', () => {
        swiper.slideTo(current);
        opener?.focus();
    });
}
