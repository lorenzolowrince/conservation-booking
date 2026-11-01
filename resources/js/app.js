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
