# Platform changelog

Changes made under the Borneo Refugia master development brief (multi-area
platform). Newest first.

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
