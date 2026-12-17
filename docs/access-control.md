# Access control

Who can see and change what in the admin panel. Every check is made on the
server; hiding a button is only a convenience.

## The parts

| Part | Where | What it decides |
|---|---|---|
| Permissions | `app/Support/Access/Catalogue.php` | The list of `module.action` permissions, e.g. `bookings.approve`. |
| Roles | `roles`, `permission_role` tables | The starting permissions of each role. Seeded from `Catalogue::ROLE_DEFAULTS`. |
| Area assignment | `conservation_area_user`, `users.all_areas` | Which conservation areas a person works in. "All areas" includes areas added later. |
| Overrides | `permission_user` | Allow or deny one permission for one person, in all their areas or in one area. |
| Status | `users.is_active` | A deactivated account is signed out on its next request and cannot sign in. |

`App\Services\AccessControl::allows($user, $permission, $area)` combines them:

1. Inactive account or unknown permission: refused.
2. Super Administrator: allowed, always.
3. Customer (or any role without admin panel access): refused.
4. Global module (rates, users, settings): override for the person, else the role.
5. Area module with a record or area: the area must be assigned, then the
   area override, else the all-areas override, else the role.
6. Area module with no record (a list page): allowed if allowed in at least one
   assigned area. The list is then filtered to those areas with
   `AccessControl::scope()`.

Permissions are read once per request, so a change applies from the person's
next page load.

## Roles

| Role | Default |
|---|---|
| Super Administrator | Everything, in every area. Manages users, roles, permissions and settings. |
| Administrator | Manages their areas: bookings (including status, payments and confirming payments, override), packages, accommodation, availability, galleries, quotations, finance, reports, audit log. Area details: view and edit (not create or delete). Visitor rates: view and edit draft cards, and activate them. System status: view only. Enquiries: view and edit. Grievances: view, edit and approve (assign, resolve, close). System Changelog: view. Website analytics: view, edit and export the websites assigned to them. |
| Staff | Their areas: view everything operational; create and edit bookings (not status, payments or override). Enquiries: view and edit. Grievances: view and edit (remarks, review statuses). |
| Management / Viewer | Their areas: view only, including reports, enquiries and grievances. No finance figures. Website analytics: view the websites assigned to them. |
| Customer | No admin panel. |

The live values are on **Admin > Access Matrix**.

Website analytics is not tied to conservation areas: access is per website (Admin › Websites › Who can see this website), on top of the role's "Website analytics" permissions. "Create" makes a person a central administrator who sees every website. See `docs/analytics.md`.

## How it is enforced

* **Routes** (`routes/web.php`) name the permission: `can:bookings.edit,booking`.
  When the route has a record (`{booking}`, `{area}`, `{package}`...), the check
  is against that record's area, so editing the ID in the URL gives 403.
* **Controllers** check area IDs sent in forms (`authorizeArea()`), that a
  package or accommodation belongs to the booking's area, that a booking is
  assigned only to someone who can see its area, and that imported rows are in
  the importer's areas.
* **Lists, counts, calendars, reports and the dashboard** are filtered with
  `AccessControl::scope()`. Revenue needs `finance.view`.
* **Views** use `@can` only to hide what would be refused anyway.
* **List filters** (`?area=`) go through `Controller::areaFilter()`, which gives
  403 for an area outside the person's areas. The quotations list is limited to
  the person's areas like every other area module.
* **Area workspace**: people with one area land on it after signing in; see
  `docs/area-workspace.md`.

## Managing users (Admin > Users)

* Role, active status, areas ("All areas" or a list) and permission overrides.
* Nobody can change their own role, areas, permissions or status.
* Only a Super Administrator can grant the Super Administrator role or change
  a Super Administrator's account. The last active Super Administrator cannot
  be demoted or deactivated.
* Deactivating deletes the person's sessions and replaces their "remember me"
  token. Their records and history are kept. Prefer this to deleting.

## Roles & Access Control and Area Access (Admin menu)

* Roles & Access Control (`/admin/access-matrix`) shows each role's default
  permissions. A Super Administrator can tick or clear them and save; the
  change applies to everyone with that role from their next page, and is
  audited as `role.permissions_changed` with what was added and removed. The
  Super Administrator role always has everything and is not editable.
* Conservation Area Access Assignment (`/admin/area-access`) is one grid of
  people and areas. Saving needs `users.edit`; your own row and Super
  Administrators are read only. Each change is audited as
  `user.areas_changed` with before and after.

## Audit trail

`activity_logs` entries cannot be changed or deleted through the application
(the model refuses). Each entry has the person, action, record, area, IP
address and, for changes, the values before and after.

Recorded: sign-in, sign-out, failed sign-in (email only, never the password),
sign-in refused for a deactivated account, every refused request (403), user
creation, deletion, role, area, permission and status changes, plus the
existing booking, availability, rate and system events.

The audit log page shows entries for the viewer's areas; entries with no area
(sign-ins, user changes) need access to all areas.

## Adding a permission or role

1. Add it to `Catalogue::MODULES` (and `ROLE_DEFAULTS` for the roles that should
   start with it).
2. Run `php artisan db:seed --class=AccessControlSeeder`. It adds missing
   permissions and roles and grants new permissions to the roles listed, without
   undoing changes a Super Administrator has made.
3. Protect the route with `can:module.action[,record]` and filter lists with
   `AccessControl::scope()`.
4. Add a case to `tests/Feature/AccessControlTest.php`.
