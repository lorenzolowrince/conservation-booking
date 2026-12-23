# Bookings and System Status

How bookings from the public website and the admin panel share one system,
and how the site tells visitors when it is being updated.

## 1. One booking system, two ways in

| | Public website | Admin panel |
|---|---|---|
| Where | /booking/create | Admin › Bookings › + New Booking |
| Who | Anyone | Staff, Admin, Super Admin |
| Source recorded | Public website | Admin (manual), with the channel: walk-in, telephone, email or other |
| Created by | The guest | The staff member who saved it |

Both use the same code to create a booking (`BookingCreationService`), the
same availability rules (`AvailabilityService`) and the same prices
(`BookingPricer`). Bookings go into the same table and appear in one list.

**Availability.** A booking holds its places while it is *pending* or
*confirmed*. Cancelling or completing it frees them. Bringing a cancelled
booking back is checked again first. Each booking is checked twice: once when
the form is sent, and again inside a database transaction that locks the
package or accommodation. Two people therefore cannot take the last room at
the same moment.

**Pending requests are kept.** A pending booking stays pending, and keeps its
places, until staff confirm or cancel it. There is no automatic time limit
(`BOOKING_PENDING_HOLD_MINUTES=0`). If a limit is ever set, unconfirmed
requests older than it are cancelled and the guest is emailed (see
`docs/booking-emails.md`).

**Duplicates.** A second active booking with the same email address, area,
type, package or accommodation, and dates is refused. On the public site the
guest is told to check their email or use Track Booking, and the existing
reference is not shown. In the admin panel the message names the existing
booking. An Admin can still save it with **Override** and a reason, for
example a second room for the same family.

**Override.** Only Admin and Super Admin can override, and they must give a
reason. The override and the reason go into the audit log. Staff cannot
override.

**Before saving a manual booking,** the New Booking form shows:
- whether the dates are available (units or places left);
- other active bookings on the same package or accommodation and dates;
- a possible duplicate;
- the price.

**Guest accounts.** A manual booking is linked to the guest's own account if
one exists with the same email, so it shows under their My Bookings. It is
never linked to the staff member's account.

**Editing.** On a booking's page:
- *Edit guest details* changes the name, email, phone, nationality, special
  requests and channel (any staff).
- *Reschedule* changes the dates, guests or accommodation, and is rechecked
  for availability.
- Status, payment and assignment can be changed by Admin and above.

Every change is recorded in the booking's timeline and in Admin › Audit Log
with the person who made it.

**Excel import** records bookings with the source *Admin (import)*. Pending
and confirmed rows get the availability check, and a row that would overbook
is refused. Completed and cancelled (historical) rows are imported as given.

**Bookings list** (Admin › Bookings):
- **Filters:** search (reference, name, email, phone), status, source, area,
  accommodation or package, type, and stay period. *Staying from/to* finds
  stays that overlap the period.
- **Summary cards** use the same filters: total, pending, confirmed and
  cancelled, plus free rooms/units and package places for the night of the
  *from* date (today if none is set).

**Time slots.** The system books by night (packages and accommodation) or
by visit date (day visits). It has no time slots.

## 2. System status

Admin › System Status shows one of four states:

| State | Set by | Public booking | Admin booking changes |
|---|---|---|---|
| Normal Operation | — | Open | Open |
| System Update in Progress | the deploy script | Paused | Paused |
| System Maintenance | a Super Admin | Paused | **Open** (staff can take phone and walk-in bookings) |
| Update Failed / Requires Attention | the deploy script, on failure | Paused | Paused |

**Where the status is kept.** It is stored in the database (table
`system_updates`). The public site, the admin panel and the deploy script all
read that one record.

**What "paused" means.** The pause is applied on the server. The booking
endpoints (form, availability, calendar, price, submit and the admin booking
actions) answer *503 Service Unavailable*, so a request sent straight to them
is refused too. Nothing is written.

**What visitors see:**
- The booking form is replaced by the "SYSTEM UPDATE IN PROGRESS" page, with
  a loading animation.
- Other public pages stay up and show the same notice in a panel at the
  bottom.
- Both check `/system-status` (every 30 seconds, or every 10 while paused)
  and clear by themselves when the system is back to normal.
- After a failure, visitors only see a general "System maintenance" message.
  No technical detail is shown.

**Estimated completion time.** When one is known, the notice adds "Expected
to be completed by about 10:30 am (Malaysia time)." Deployments use 10 minutes
(set `DEPLOY_ETA_MINUTES` before running the deploy script to change it); a
Super Admin starting maintenance picks the expected length, or "Not known" to
show no time. Once the time has passed, the notice says the work is taking a
little longer than expected instead. After a failure no time is shown.

### Deployments (automatic)

`deploy/hostinger.sh` manages this itself. The steps:

1. **Code-only change** (no database migrations, no PHP package changes): the
   code is pulled and goes live without maintenance mode. Add `--maintenance`
   to force it anyway.
2. **Otherwise:**
   1. `php artisan system:update start` records the update, which pauses
      booking.
   2. `php artisan down --render=system.maintenance` takes the whole site
      down for the update. The notice page is pre-rendered, so it is served
      even while the application cannot start.
   3. Pull, `composer install`, migrations, cache.
   4. `artisan up`, then health checks: the site's `/up` address, plus
      `system:update finish`, which checks the database, migrations, booking
      records and storage.
   5. If everything passes, the update is marked completed and normal
      operation returns by itself.
3. **If any step fails:**
   - The update is recorded as failed and Admins and Super Admins are
     emailed.
   - If the application still passes its health checks, the site comes back
     up with booking paused.
   - If not, it stays fully down showing the notice.
   - Normal operation returns when a Super Admin verifies the system, or when
     a later deployment succeeds. A successful deployment passes the same
     health checks, so it counts as verification.

> **Email:** production currently has `MAIL_MAILER=log`, so failure emails
> are written to `storage/logs/laravel.log` instead of being sent. Set up the
> mail settings in `.env` for them to be delivered. The red banner in the
> admin panel and the System Status page show the failure either way.

Server commands:

```
php artisan system:update status   # current state
php artisan system:update health   # run the health checks
```

### Manual maintenance (Super Admin)

Admin › System Status:

- **Start maintenance** (a reason is required) pauses public booking. Staff
  can still create and manage bookings.
- **End maintenance** runs the health checks first.
- **Verify and restore normal operation** appears after a failed update, or
  one running more than 30 minutes. It needs a note and a confirmation tick,
  and the health checks must pass.

Admins can view the page, but only Super Admins see the controls. Every start,
end, failure and restore is recorded:
- in the history table on the System Status page (who, when, how long,
  outcome);
- in Admin › Audit Log.

Don't use maintenance mode for small changes that don't affect bookings.

### Pre-launch mode (Super Admin)

Use this before the website opens for online booking. Unlike maintenance, it
is not an outage: it can stay on for weeks, and the rest of the site works.
It is controlled from the **Pre-launch mode** card on Admin › System Status.

**While it is on:**
- **The booking form is closed to the public.** The form and its endpoints
  (form, availability, calendar, price, document upload and submit) answer
  *503* with an "Online booking opens soon" page. That page shows the
  reservations team's phone, WhatsApp and email, the reservation lines for
  each area, and a link to the enquiry form. It is not indexed by search
  engines. The block is applied on the server, so a request sent straight to
  an endpoint is refused too.
- **Every public page shows an "Online booking opens soon" notice** with the
  Super Admin's message and links to Contact and Enquiry. Visitors can close
  it for the rest of their visit. It is hidden while the system update or
  maintenance notice is showing.
- **These stay open:** enquiries, complaints, Track Booking and Upload
  Receipt, so people who applied earlier can still be looked after.
- **Staff can still take bookings.** Admin › Bookings works as usual.
  Anyone who can sign in to the admin panel can also open the public form to
  test it, with a reminder that bookings sent from it are real. Signed-in
  guests are blocked like everyone else.
- **The admin panel shows a reminder bar** on every page.

**Launch:** press *Launch: open online booking*. The form opens and the notice
disappears straight away, with no deployment needed.

Turning it on, changing the message and launching are recorded in
Admin › Audit Log (`system.prelaunch_on`, `system.prelaunch_updated`,
`system.prelaunch_off`). The setting is stored in `app_settings` under
`site.prelaunch`.

## 3. For developers

| Piece | File |
|---|---|
| Status and health checks | `app/Services/SystemStatus.php` |
| Server-side pause | `app/Http/Middleware/EnsureSystemAvailable.php` (`system.available:public` / `:admin`) |
| Deploy hook | `app/Console/Commands/SystemUpdateCommand.php` (`system:update`) |
| Notice page (also pre-rendered) | `resources/views/system/maintenance.blade.php` |
| Banner and polling | `resources/views/partials/system-status-banner.blade.php` |
| Pre-launch mode | `app/Services/PreLaunch.php`, `app/Http/Middleware/EnsureBookingOpen.php` (`booking.open`), `resources/views/booking/coming-soon.blade.php`, `resources/views/partials/prelaunch-banner.blade.php` |
| Admin page | `app/Http/Controllers/Admin/SystemStatusController.php` |
| Polling endpoint | `GET /system-status` → `{state, blocked, title, message}` |
| Booking source | `bookings.source` (public/admin/import), `bookings.channel`, `bookings.created_by` |

**Database changes:**
- **`bookings`** gains three new columns: `source`, `channel` and
  `created_by`. For existing bookings, these are filled in from the audit
  log. No other data changes.
- **`system_updates`** is a new table.

**Scheduled task:** `bookings:expire-stale` skips its run while the system is
not normal.

**Tests:** `tests/Feature/BookingChannelsTest.php`,
`tests/Feature/SystemStatusTest.php` and `tests/Feature/PreLaunchTest.php`.
