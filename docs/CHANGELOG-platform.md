# Platform changelog

Changes made under the Borneo Refugia master development brief (multi-area
platform). Newest first.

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
