# Design audit (Stage 1), 2026-12-25

Stage 1 of the design brief, section 20: Audit → Design concept → Homepage
prototype → Review → Design system → Destinations → Booking → Admin →
Optimisation → Testing. Nothing was changed for this audit. Sections 1–19 of
the brief were not available when it was written.

## Summary

The site already has a coherent design system. The brief needs refinement, not
a rebuild. The largest gap is photography: about ten photos carry the whole
site, and none shows wildlife or accommodation.

## Keep

- Design tokens in `resources/css/app.css`: forest, earth, river and stone
  colours; Fraunces for headings, Inter for text.
- Shared components: buttons, cards, `x-page-header`, `x-area-cover`,
  `x-photo-gallery`, `x-icon`.
- Motion that respects reduced-motion settings, and scroll reveals that still
  show their content without JavaScript.
- Booking, payment, sign-in and admin pages have no decorative animation.
- Gallery, stories, parallax and mist scripts load only when needed.

## Findings

### Photography (brief A)

1. The homepage shows no wildlife photo. "Who lives in these forests" is text.
2. No area has a photo gallery yet, so the gallery sections never appear. No
   accommodation photos were seen on the pages audited.
3. The same eight area photos appear in both "Begin Your Borneo Journey" and
   "Explore Our Destinations" on the homepage.
4. Since 2026-12-25 every page header uses one Danum Valley photo. It is
   consistent, but repetitive, and it sits above pages about other places.
5. The Imbak Canyon, Taliwas River, Langom and Community-Based Tourism photos
   were uploaded without a credit. Their source needs confirming. The
   Community-Based Tourism photo in particular looks staged or generated; if it
   is not a real NeoGia visit, it should be replaced or labelled.
6. The Maliau Basin photo is only 992 px wide and the INFAPRO one 1024 px, so
   they look soft in large headers.

### Homepage

7. It is very long: 14 second-level headings, and nine large destination rows
   before the conservation story.
8. "Conserving Nature, Creating Sustainable Value" is the headline twice, in
   the hero and again in the introduction.
9. "Book Now" is prominent on every page while online booking is closed; it
   leads to "Online booking opens soon".
10. Places are named inconsistently: "Danum Valley", "Danum Valley Studies
    Centre" and "Danum Valley Conservation Area".

### Animation and weight (brief B, E)

11. The homepage mist effect downloads a 537 KB script (three.js + Vanta) on
    desktop, more than all other scripts together. The photo already shows
    mist.
12. GSAP (70 KB) is used only for the homepage hero's slow scroll effect. CSS
    can do this in current browsers.

### Speed and accessibility

Lighthouse 12, simulated mobile, live site, one run each. The test PC was short
of memory, so treat the scores as indicative.

| Page | Performance | Accessibility | Main content shown | Layout shift | Blocking time |
|---|---|---|---|---|---|
| Home | 64 | 97 | 4.0 s | 0 | 780 ms |
| Danum Valley | 69 | 97 | 3.1 s | 0 | 1,000 ms |
| Areas | 84 | 96 | 3.9 s | 0.089 | 0 ms |

Google's "good" limits: 2.5 s, 0.1 and 200 ms.

13. The photos arrive quickly; the delay is the browser preparing the page. The
    likely causes are the single 194 KB stylesheet (admin included) and the
    amount of page content (the homepage is 243 KB of HTML).
14. The "Online booking opens soon" notice causes the layout shift on Areas.
15. Contrast warnings are all on footer text. The reported ratio (about 1:1)
    does not match what is visible, so this may be a false alarm caused by the
    notice covering the footer. To be checked.

### Admin

16. Admin uses its own mix of status colours (red, amber, green, emerald, blue,
    purple) rather than named ones. A small set of status colours in the design
    system would make it consistent. Low risk, last in the rollout.

## Proposed direction for Stage 2

- Keep the palette, fonts and logo treatment.
- Shorter homepage: hero, journey picker, five main areas as large photos, the
  other projects as a compact row, conservation story, how booking works.
- Wildlife shown in photos once real ones exist; until then a labelled
  placeholder, never stock presented as a real sighting.
- Page headers use a photo of the place or subject they are about.
- Remove the mist script, and GSAP if the CSS version looks as good.
- Targets: main content within 2.5 s, layout shift under 0.1, blocking time
  under 200 ms on mobile.

No finding needs a change to the database, routes, booking, payment or
permissions.
