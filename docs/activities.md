# Activities and destination pages

## Activities (Admin › Activities)

Each activity belongs to one conservation area and is shown only on that
area's public page, and only while it is **Active**.

| Field | Notes |
|---|---|
| Name, description | Enter only activities the area really offers. |
| Duration | Hours and minutes. |
| Min. / max. group | The maximum is the capacity per session. |
| Availability | Free text, e.g. "Daily, 7:30 pm. Weather permitting." |
| Price | Either **from the rate card** (pick a Visitor Rates add-on of the same area) or the activity's own Malaysian and non-Malaysian prices. Leave both empty for "no price shown" (included or free). |
| Photo | Optional, at least 640 px wide; converted to WebP sizes. |

**Price from the rate card.** A linked activity always shows the add-on's
price on the rate card in force today, so activating next year's card updates
the public page with no other change. If today's card has no add-on with that
code for the area, no price is shown and the admin list says so.

Permissions: `activities.view|create|edit|delete`, per area. Admins have all
four in their areas; Staff and Viewers can view. Every add, change and delete
is in the audit log with before and after values.

Activities are not booked on their own (no daily places or calendar yet).
Visitors ask for them with a stay or package; add-ons that the booking form
already offers are priced there.

## Public destination page (/areas/{slug})

Sections, in order; each appears only when it has content:

1. Hero with cover photo, key facts.
2. About, key highlights, wildlife.
3. **Where to stay**: active accommodation types with photo, capacity,
   facilities (amenities) and prices.
4. **Packages**: with photo, what's included and not included.
5. **Activities and attractions**.
6. Gallery.
7. **Plan your visit**: visitor information, best season, difficulty,
   contact details, address, directions and a Google Maps link.

Everything is read from the area's own records; nothing of another area and
nothing switched off is shown. Edit the visitor information, directions, map
coordinates, highlights and wildlife on Admin › Conservation Areas › Edit.
Package inclusions/exclusions and photos are on the package form; accommodation
photos on the accommodation form.

Tests: `tests/Feature/DestinationPagesTest.php`.
