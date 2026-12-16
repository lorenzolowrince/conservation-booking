// Homepage hero: slow morning mist drifting over the rainforest photo
// (Vanta.js FOG, WebGL). Decorative only.
//
// Loaded on demand from app.js, on desktop-class devices that allow motion,
// after the page is idle, so it never delays the hero photo (the LCP).
//
// Only the handful of three.js classes the fog shader uses are passed to
// Vanta, so the bundler leaves the rest of three.js out of this chunk.
//
// The canvas is blended with `mix-blend-mode: screen` (see home.blade.php):
// the black base adds nothing, the pale highlights add mist. It fades in once
// the first frame is drawn, and is destroyed and rebuilt as the hero leaves
// and re-enters the screen so it costs nothing while you read the page.
import { Camera, Color, Mesh, PlaneGeometry, Scene, ShaderMaterial, Vector2, Vector3, WebGLRenderer } from 'three';
import FOG from 'vanta/src/vanta.fog.js';

const THREE = { Camera, Color, Mesh, PlaneGeometry, Scene, ShaderMaterial, Vector2, Vector3, WebGLRenderer };

function webglAvailable() {
    try {
        const canvas = document.createElement('canvas');
        return !!(window.WebGLRenderingContext && (canvas.getContext('webgl2') || canvas.getContext('webgl')));
    } catch {
        return false;
    }
}

export default function initFog(layer) {
    if (!layer || !webglAvailable()) return;

    let effect = null;

    const start = () => {
        if (effect) return;
        try {
            effect = FOG({
                el: layer,
                THREE,
                mouseControls: false,
                touchControls: false,
                gyroControls: false,
                // Mist is soft: render well below screen resolution.
                scale: Math.max(2, (window.devicePixelRatio || 1) * 2),
                scaleMobile: 4,
                baseColor: 0x000000,
                lowlightColor: 0x0c1a12,
                midtoneColor: 0x33473a,
                highlightColor: 0xd9dfd2,
                blurFactor: 0.72,
                speed: 0.55,
                zoom: 0.7,
            });
        } catch {
            effect = null;
            return;
        }
        requestAnimationFrame(() => requestAnimationFrame(() => layer.classList.add('is-ready')));
    };

    const stop = () => {
        if (!effect) return;
        layer.classList.remove('is-ready');
        effect.destroy();
        effect = null;
    };

    new IntersectionObserver(([entry]) => (entry.isIntersecting ? start() : stop()), { rootMargin: '100px 0px' })
        .observe(layer.closest('[data-hero]') || layer);
}
