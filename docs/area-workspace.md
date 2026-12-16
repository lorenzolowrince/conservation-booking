# Area workspace

Each conservation area has a workspace: one page with everything needed to run
that area, at **Admin > My Area Workspace** (`/admin/areas/{area}/dashboard`).
Access rules are unchanged; see `docs/access-control.md`.

Code: `App\Support\Workspace` (which area someone is working in),
`App\Services\Workspace\AreaWorkspace` (to-do, links, gaps),
`Admin\AreaDashboardController`, `resources/views/admin/areas/dashboard.blade.php`.
Tests: `tests/Feature/AreaWorkspaceTest.php`.

## Who lands where

| Person | After signing in | "My Area Workspace" |
|---|---|---|
| One area assigned | That area's workspace | That area |
| Several areas | Dashboard overview of their areas, with an "Open the … workspace" button per area | The area they opened last, or the list of their areas |
| "All areas" or Super Administrator | Dashboard overview of every area | The area they opened last, or the list of areas |
| No area assigned | Dashboard with "You have not been given a conservation area yet" | The same message; no data is shown |

The last area opened is remembered for the session. The admin header shows the
current area, with a switcher for people with more than one area. The logo
goes back to the workspace for people limited to their own areas.

## What the workspace shows

1. **The area**: cover photo, open or not taking bookings, contact and address.
   Quick actions: New booking, Block dates, Edit details, Photos, Public page.
2. **Today and coming up**: guests arriving and leaving today, guests checked
   in, bookings waiting for confirmation, payment receipts to check, bookings
   not fully paid, open complaints, and nights in the next 30 days at or above
   the "near full" threshold (or overbooked). Counts that need action are
   highlighted; each opens the list behind it.
3. **Needs attention**: gaps in the area's set-up, each with "Fix this": not
   taking bookings, no cover photo, description, contact or visitor
   information, accommodation with no rooms, package room types not linked to
   an accommodation type, nothing to book.
4. **Manage [area]**: a link to every screen that updates the area, already
   limited to it: area details, cover photo and gallery, accommodation, rooms,
   packages, activities, bookings, availability calendar, blocked dates,
   payments, quotations, complaints, enquiries (shared by all areas),
   occupancy and forecasting, reports, visitor rates (shared by all areas) and
   the audit log. Each link is marked **Update** or **View** from the person's
   permissions; links they cannot open are not shown.
5. Below: bookings and money for a chosen period, accommodation tonight,
   check-ins and check-outs for the next 7 days, packages, activities and
   charts, as before.

Lists opened from the workspace (`?area=`) show "Showing [area] only" with a
link back to the workspace and one to show all the person's areas. Asking for
an area the person does not have gives 403.

People limited to their own areas do not see **Destination Photos** in the menu
(destinations outside any area need "All areas" to change).

## For Super Administrators

* **Give someone one area**: Admin > Users > edit the person, untick "All
  areas", tick the area (or use Area Access for several people at once). They
  land on that area's workspace from their next sign-in.
* **Make someone view-only**: give them the Management / Viewer role, or remove
  the create, edit and delete permissions with overrides. Their workspace shows
  View links only, and no New booking, Block dates or Edit buttons.
* **Remove access**: untick the area, or deactivate the account.
