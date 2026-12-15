# Platform changelog

Changes made under the Borneo Refugia master development brief (multi-area
platform). Newest first.

## Customised Tours (2026-12-15)

See `docs/customised-tours.md`. Guests build a customised tour on the booking
form (group, visitor type, CAT A–F, accommodation, per-day meal plan with own
food for hostel and tented camp, guides at 1 per 6 guests, transport,
activities, services) and see a live estimated quotation. Each booking creates
a matching quotation; editing it updates the unpaid booking. Discounts cannot
include compulsory fees or direct costs. Customised Tour Rates gains item
settings, visitor types and copying items between areas. CAT F and merged
sheet rates filled for DVCA. Migration `2026_12_15_100001` adds
`customised_visitor_types`, item setting columns and `bookings.tour_config`.

## Availability Calendar redesign (2026-12-15)

See `docs/availability-calendar.md`. New dashboard: summary cards, colour and
label statuses (Available, Limited, Fully booked, Blocked, Unlimited, No
inventory), sticky matrix with a TODAY column, details popover, mobile layout,
filters, Quick Availability Lookup with a prefilled New Booking link, and a
Management Overview. "Today" now uses Malaysia time. Booking engine: multi-night
stays are checked against the busiest night instead of the sum of all
overlapping bookings (`AvailabilityService::peakNightlyUse`). No migrations.

## Grievance & Complaints (2026-12-14)

See `docs/grievances.md`. Public form at `/complaints` with attachments and a
GRV-<year>-<number> reference; Admin > Grievance / Complaints with summary,
filters, assignment, internal remarks, status workflow and resolution; emails
at each step. New Privacy Notice page at `/privacy`. Permissions
`grievances.view/edit/approve` (area-scoped). Tables `grievances`,
`grievance_attachments`, `grievance_updates`.

## Day Visit visitor profile (2026-12-14)

See `docs/visitor-rates.md` ("Day Visit questions"). Day Visit bookings ask for
a visitor profile and activity preferences on the Details step; staff see them
on the booking page and in the CSV export. Migration `2026_12_14_500001` adds
`bookings.visit_profile` (nullable JSON).

## System Changelog (2026-12-14)

See `docs/system-changelog.md`. Admin > System Changelog lists every commit
(synced on each deploy) and changes entered by hand, with period filters,
summary, breakdown, Excel and PDF downloads. Permissions `changelog.view` /
`changelog.edit`. Table `changelog_entries`. Commit messages now carry a
`Changelog:` trailer (`CLAUDE.md`). The deploy script now reads itself in full
before running, because the pull rewrites it.

## Manual payment: bank transfer, DuitNow QR and receipt upload (2026-12-14)

See `docs/rooms-and-payments.md` ("Paying by bank transfer or DuitNow QR").

**Added**
- Payment instructions on the booking confirmation page and in the
  "Booking received – payment pending" email: amount, bank details, DuitNow QR,
  upload link, WhatsApp.
- Public Upload Payment Receipt page (`/booking/payment`).
- Admin: receipts to check (alert, filter, tile), Payment Receipt card,
  Confirm payment, bulk Confirm, CSV export. Permission `payments.approve`.
- Migration `2026_12_14_300001`: `bookings.receipt_file`,
  `receipt_uploaded_at`, `receipt_checked_at` (nullable; nothing existing
  changed).

**Changed**
- New booking references are random: `DVCA20261214A1B2C3`.
- Confirming a booking always goes through `PaymentConfirmation`.

## BRASB website: destinations, services and enquiries (2026-12-14)

See `docs/enquiries.md`.

**Added**
- "BRASB at a Glance" on the homepage, About and Services pages.
- "Explore Our Destinations" (Kawag Danum Rainforest Lodge as the flagship;
  Danum Valley, Maliau Basin, Imbak Canyon, Community-Based Tourism), with a
  Destinations page and pages for Kawag Danum and Community-Based Tourism.
- "Our Services & Capabilities" on the homepage and a Services page.
- "Plan Your Journey" / "Make an Enquiry" form at `/enquiry`. Enquiries are
  saved, acknowledged to the visitor by email and sent to the team.
- Admin > Enquiries (permissions `enquiries.view/edit/delete`), with status,
  team note, history and a count of new enquiries in the menu.

**Changed**
- Navigation: Destinations and Services added, plus a Plan Your Journey
  button; the full desktop bar now shows from 1280px wide.
- About, Contact and the footer describe BRASB and list both offices; Contact
  leads with the enquiry form.

## Booking emails (2026-12-13)

**Added**
- The guest is emailed when a booking request is received (website or admin
  panel), confirmed, cancelled or changed. Each email has the booking
  details, the price and a link that opens the booking without signing in.
- Admins of the booking's area, and Super Administrators, are emailed about
  each new booking from the website.
- Staff can untick "Email the guest" when creating a booking, changing its
  status or changing its dates.
- Every email sent, or not sent, is recorded on the booking's timeline. If the
  mail server cannot be reached, the email is retried automatically (5 tries
  over about 2 hours).

**Changed**
- Pending requests are no longer cancelled after 60 minutes. They stay
  pending until staff confirm or cancel them.

## Phase 6: system-wide testing (2026-12-14)

**Added**
- `tests/Feature/SystemWideTest.php`: every admin route refuses visitors and
  customers; every admin page works or is refused cleanly for each role;
  dashboard money checked against hand-computed values; booking privacy;
  booking references.
- `php artisan data:check`: read-only integrity check of bookings, payments,
  rooms and user access.
- `docs/testing.md`: what is tested, mapped to the brief.

**Fixed**
- Booking confirmation pages could be opened by anyone with the reference.
  Track Booking now asks for the email address too, and both are rate limited.
- Refunds and money kept on cancelled bookings now count in Collected and
  Refunds (dashboard, area dashboard, reports).
- A booking reference could repeat after a booking was deleted.
- Security updates: Laravel 13.46, Guzzle 8, CommonMark 2.10, PhpSpreadsheet
  5.12, Symfony 7.4 LTS components (pinned to PHP 8.4 for the server), Swiper
  12, Vite and PostCSS.

## Phase 5: destination pages and activities (2026-12-14)

**Added**
- Activities Management: activities and attractions per area, with duration,
  group size, availability, photo and price. A price can come from a rate-card
  add-on of the same area, so it follows the rate card in force. Changes are
  audited. Shown on the area dashboard and counted on the overview.
- Destination pages gain "Where to stay" (accommodation with photo,
  facilities and prices), packages with what is and is not included,
  "Activities and attractions", and "Plan your visit" (visitor information,
  contact, address, directions and a map link), plus an in-page menu.
- Areas: visitor information, directions and map coordinates; highlights and
  wildlife are now editable.
- Packages: inclusions, exclusions and a photo on the form. Accommodation: a
  photo.
- Maintenance notice shows the estimated completion time (Part 14).
- `docs/activities.md`; `tests/Feature/DestinationPagesTest.php` (Checkpoint 5).

**Changed**
- Package, accommodation and area changes are now in the audit log with
  before and after values.

**Data**
- New table `activities` (empty). New nullable columns:
  `conservation_areas.visitor_info`, `directions`, `latitude`, `longitude`;
  `system_updates.expected_end_at`. No existing values change.

## Phase 4: dashboards, reports and administration (2026-12-13)

**Added**
- Management overview as the admin landing page: reservation counts by status,
  upcoming arrivals, facility counts, and money (booking value, collected,
  outstanding, refunds) for users with the finance permission. Period and area
  filters. Every figure is calculated from the records.
- A card per conservation area: cover photo, status, facilities, rooms,
  packages, bookings, upcoming and tonight's availability, with shortcuts.
- A dashboard for each area: contact details, accommodation with tonight's
  available, occupied and closed units, check-ins and check-outs for the next
  7 days, packages, bookings, occupancy and money.
- Charts with values printed on them and a table view under each one.
- Reports & Analytics with filters for period, year, area, status, package and
  accommodation, and export to Excel, PDF and CSV. Every export is audited.
- Room / Unit Management page listing every accommodation's rooms.
- Payment Management page: payment records with filters and totals, and
  bookings with a balance due.
- Roles & Access Control: a Super Administrator can change each role's default
  permissions; every change is audited.
- Conservation Area Access Assignment: one grid of people and areas. Your own
  access cannot be changed there.
- Contact phone, email and address on each conservation area.
- `tests/Feature/DashboardTest.php` (Checkpoint 4).

**Changed**
- The admin menu follows the brief's order (Part 13). Activities arrives in
  Phase 5.
- Signing in takes admin-panel users straight to the overview.
- The dashboard separates booking value (what bookings are worth) from money
  collected (payments less refunds).

**Data**
- New nullable columns on `conservation_areas`: `contact_phone`,
  `contact_email`, `address`. They start empty.

## Phase 3: booking engine (2026-12-13)

**Added**
- Named rooms for each accommodation type: add one or a numbered series,
  rename, mark out of use, delete if never used. The page warns when the
  rooms in use differ from the unit count, and can match them.
- Room assignment on each booking, with the first free rooms suggested. A room
  cannot be given to two bookings with overlapping nights, the check is made
  under a database lock, and every change is audited.
- Payments and refunds recorded per booking (method, date, reference,
  recorded by). The payment status is now worked out from these records; a
  part payment shows a balance due. Mistakes are voided with a reason and
  never deleted.
- `docs/rooms-and-payments.md`; `tests/Feature/RoomsAndPaymentsTest.php`.

**Changed**
- The payment status drop-down on a booking is replaced by the payment records.
- Rescheduling, cancelling or completing a booking takes off rooms that no
  longer fit, and says which.
- Excel imports marked paid or refunded create the matching payment records.

**Unchanged**
- Availability is still decided by each accommodation's unit count. Booking
  is limited to the user's own areas (since Phase 2).

**Data**
- Bookings already marked paid got one payment record for their total; those
  marked refunded got that payment and a matching refund. They are labelled
  "Recorded automatically". No existing value was changed.

## Phase 2: database and security foundation (2026-12-13)

**Added**
- Permissions by module and action (`module.action`), stored roles with
  editable default permissions, and per-user overrides, optionally per area.
- Area assignment for each user, or "All areas".
- New role: Management / Viewer (read only, no finance).
- Account status: deactivate and reactivate. A deactivated account is signed
  out on its next request and cannot sign in.
- Audit entries for sign-in, sign-out, failed sign-in, refused sign-in, every
  refused request (403), and all user, role, area and permission changes, with
  values before and after. Audit entries now record the area and IP address and
  cannot be changed or deleted.
- User list: area and status filters, area, status and last sign-in columns,
  activate and deactivate buttons. User form: role, status, areas and overrides.
- Access matrix generated from the live role permissions.
- `docs/access-control.md`; `tests/Feature/AccessControlTest.php` (142 cases).

**Changed**
- Every admin route checks a named permission instead of a role. Records are
  checked against their area, so another area's IDs give 403.
- Lists, counts, calendars, reports, the dashboard and the audit log show only
  the user's areas. Dashboard revenue needs the finance permission.
- Admins can no longer create or delete conservation areas, use backups, or
  start maintenance (Super Administrator only). They keep viewing system status,
  editing and activating draft rate cards, and everything else they had.

**Data**
- Existing Admin and Staff accounts were given "All areas", so their access is
  unchanged. Super Administrators are unchanged. No data was removed.
- Existing booking audit entries were linked to their booking's area.
