# Homepage

Stage 3 of the redesign (`docs/design-audit.md`). View:
`resources/views/home.blade.php`, data: `HomeController::index`.

## Sections

1. Hero photo and the journey panel (`partials/journey-panel`)
2. The five conservation areas, large and once, then the projects in a row
3. Wildlife
4. Why a visit matters
5. How it works
6. Closing call to action
7. Footer (layout)

## Decisions

- **Booking open or closed.** `$bookingOpen` follows pre-launch mode
  (`PreLaunch::blocksPublicBooking`). Closed: one main button, "Plan your
  journey", and the panel opens the enquiry form. Open: "Book now" returns to
  the menu and hero, and the panel opens the booking form with the area and
  booking type chosen. Nothing in the booking or enquiry workflow changed.
- **The panel asks only what those forms can preselect** (place and type), so
  it has no date or visitor fields.
- **Menu:** Destinations, Projects, Conservation (About page), Bookings & help.
  About Us and Services are in the footer.
- **Moved off the homepage:** NeoGia at a Glance, focus areas and services
  (About and Services pages); the conservation story (About page); programmes
  with prices and gallery photos (each area's page); Community-Based Tourism
  (Destinations page).
- **Removed:** the moving mist (three.js and Vanta) and the hero parallax.
  GSAP stays: the Destinations page uses it.
- **Wildlife photos** are marked "Photo to come". Fill them only with real
  photos from the areas, never stock.
