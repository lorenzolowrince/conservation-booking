# System-wide testing (Phase 6)

Run everything with `php artisan test` (SQLite in memory; nothing touches
real data). On the server, `php artisan data:check` checks the live records
read-only.

## What is covered, by the brief's list

| Area | Tests |
|---|---|
| Authentication | `Auth/*` (Breeze), deactivated accounts and refused sign-ins in `AccessControlTest` |
| Role-based access, area assignment, module permissions | `AccessControlTest` (role × route × assigned/unassigned area matrix, overrides, self-escalation, revocation on the next request), `DashboardTest` |
| Direct URL / API authorization | `SystemWideTest`: every one of the admin routes (all methods) sends visitors to sign-in and refuses customers; every admin page opens or is refused cleanly for Super Admin, Admin, Staff and Viewer (no errors). Public JSON endpoints reveal no guest details. |
| Public booking, admin manual booking | `BookingChannelsTest`, `AdminBookingCreationTest`, `BookingWizardEndpointsTest`, `VisitorRates/BookingRatesTest` |
| Double-booking prevention | `BookingConcurrencyTest` (two database connections racing for the last unit), `AvailabilityServiceTest`, `AvailabilityServiceDailyTest`, `BookingStoreAvailabilityTest`, named-room overlaps in `RoomsAndPaymentsTest` |
| Pricing | `VisitorRates/*`, quote equals stored price in `BookingWizardEndpointsTest` |
| Availability | `AvailabilityServiceTest`, `AvailabilityCalendarTest`, `BookingRescheduleTest`, `BookingReactivationTest` |
| Payments | `RoomsAndPaymentsTest` (ledger, refunds, voiding, status rule) |
| Dashboard calculations | `SystemWideTest::test_dashboard_figures_equal_hand_computed_values` (every status, part payment, kept deposit, refund, voided payment), `DashboardTest`, `ReportControllerTest` (occupancy) |
| Reports and exports | `DashboardTest` (CSV, Excel, PDF; scope; Viewer cannot export; audited) |
| Audit logs | `AccessControlTest`, `ActivityLogTest`, `DestinationPagesTest`, `SystemStatusTest` |
| Destination pages | `DestinationPagesTest` (each area shows only its own, active records) |
| Mobile | 18 public and admin pages checked in a browser at 375 px wide: nothing wider than the screen (tables scroll inside their box). |
| Historical data integrity | `php artisan data:check` (tested in `SystemWideTest`), run on production before and after the release |

## Found and fixed in Phase 6

1. **Booking details visible to anyone with a reference.** References are
   predictable (DVCA-20261213-0001), and the confirmation page showed the
   guest's name, email and requests. It now opens only in the browser that
   made the booking, for the guest's own account, or for staff of that area.
   Track Booking needs the reference **and** the email address. Track is
   limited to 30 searches a minute and booking submission to 20.
2. **Refunds missing from the money figures.** Payments and refunds on
   cancelled bookings were left out, so "Refunds" showed 0 and kept deposits
   disappeared from "Collected". Value and outstanding still ignore cancelled
   bookings.
3. **Repeated booking reference after a deletion.** The number was "today's
   count + 1"; it is now one more than the highest number used for that area
   and day.
4. **Known security issues in third-party packages** (1 critical and several
   high in Laravel, Guzzle, CommonMark, PhpSpreadsheet, Symfony; critical in
   the Swiper gallery script). Updated within their supported versions;
   `composer audit` reports none. Two moderate issues remain in a build-time
   CSS tool (not shipped to the site).
