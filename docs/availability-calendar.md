# Availability Calendar

Admin > Availability Calendar (`/admin/availability-calendar`, permission
`availability.view`, area-scoped). A dashboard of free, booked and closed
inventory, day by day, for **Accommodations** (rooms) and **Packages** (guest
places a day).

Code:

| Part | File |
|---|---|
| Controller | `app/Http/Controllers/Admin/AvailabilityCalendarController.php` |
| Figures (matrix, cards, overview, lookup) | `app/Services/AvailabilityMatrix.php` |
| Booking engine (unchanged rules, peak-night fix) | `app/Services/AvailabilityService.php` |
| Page | `resources/views/admin/availability-calendar/index.blade.php`, `_cell.blade.php` |
| Tests | `tests/Feature/AvailabilityCalendarTest.php`, `tests/Feature/AvailabilityServiceTest.php` |

## Rules (same as the booking engine)

- **Pending and confirmed** bookings take inventory; cancelled, rejected and
  other statuses release it (`Booking::ACTIVE_STATUSES`).
- A booking covers its **nights**: from check-in up to, not including,
  check-out. The check-out day is free for the next guest.
- Rooms: each booking needs `ceil(guests / room capacity)` rooms
  (`AvailabilityService::unitsRequiredFor`), so a family of 4 in rooms that
  sleep 2 takes 2 rooms.
- Packages count guests (adults + children) against `daily_capacity`. A package
  with no `daily_capacity` is **Unlimited** and never shows as full.
- `availability_blocks` close a date (start and end dates inclusive): **Blocked**.
- An accommodation type with 0 rooms shows **No inventory**.
- "Today" is today in Malaysia (`SystemStatus::DISPLAY_TIMEZONE`); the server
  clock is UTC.

## Statuses

| Status | When | Colours |
|---|---|---|
| Available | more than 25% left | #DCFCE7 / #166534 |
| Limited | 25% or less left, not full | #FEF3C7 / #92400E |
| Fully booked | nothing left | #FEE2E2 / #991B1B |
| Blocked | closed by a block | #E5E7EB / #4B5563 |
| Unlimited | package with no limit | #EDE9FE / #6D28D9 |
| No inventory | no rooms set up | #F3F4F6 / #6B7280 |

Every status also has an icon and a label. Occupancy bars: green under 75%,
amber 75% to under 100%, red at 100% or more.

## The page

- **Summary cards** for the focus day (today when it is in view, otherwise the
  first day shown) and the period. Overall Occupancy is over all open
  (not blocked, limited) capacity in the dates shown.
- **Toolbar**: Previous / Today / Next move by the period (7, 14 or 21 days,
  default 14); "Go to" jumps to a date. View, area and period are kept in the
  link; search, type and status filters are kept for the browser session.
- **Area filter** lists only the areas the person may see.
- **Matrix**: sticky first column and date header; today's column is outlined
  and labelled TODAY. Each cell shows used / total, how many are left and the
  status. Hover (or click, or keyboard) opens the details: capacity, occupied,
  available, occupancy, confirmed and pending bookings (counts only, no guest
  details), the block reason, and a link to the reservations for that date when
  the person may view bookings.
- **Mobile** (below 768 px): one card per accommodation or package for the
  chosen day, with a day selector and a strip showing the whole period.
- **Quick Availability Lookup**: area, check-in, check-out, guests, kind and an
  optional name. Each result is checked for the whole stay by
  `AvailabilityService::checkAvailability` itself (the busiest night counts).
  "Create reservation" opens Admin > New Booking filled in; the booking is still
  checked in full when it is saved.
- **Management Overview** (collapsible): occupancy by area, daily occupancy,
  high-demand room types or packages, low availability and fully booked dates.
- Loading, empty ("No accommodation or package availability records found.")
  and error ("Unable to load availability information. Please try again.", with
  Retry) states, and a last-updated time.

## Engine fix: busiest night

Before 2026-12-15, a multi-night stay was checked against the sum of **every**
booking that overlapped any part of it. Two one-night bookings on different
nights were added together, so a stay that fitted was sometimes refused (it
never allowed overbooking). The engine now checks each night of the stay and
uses the busiest one (`AvailabilityService::peakNightlyUse`), which is what the
calendar shows.
