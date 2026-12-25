# Grievance & Complaints (Phase 1)

Added 2026-12-14. A formal channel for visitors to complain about bookings,
accommodation, facilities, packages, payments, staff, safety or the
conservation areas, and a place for staff to handle each complaint to the end.

## Public pages

| Page | URL | What it shows |
|---|---|---|
| Complaint form | `/complaints` | The form. `?booking=REF` fills in the booking reference. Linked from the main menu (Grievance / Complaints, on wide screens and in the mobile menu) and the footer. |
| Confirmation | `/complaints/submitted` | Shown once after submitting, with the GRV reference. |
| Privacy Notice | `/privacy` | Linked from the form's declaration and the footer. **Have it reviewed** against the organisation's PDPA policy. |

Form fields: full name, email, contact number (required); category, conservation
area or "Not specific to a conservation area", subject, description (required);
booking reference, visit date, expected resolution (optional); up to 5 JPG, PNG
or PDF files of 5 MB each; the accuracy declaration (required).

- The **booking reference** must match an existing booking (case and spaces are
  ignored); the complaint is then linked to that booking.
- **Attachments**: the type is read from the file's content, not its name. Files
  are stored on the private disk, `storage/app/private/grievances/<reference>/`,
  under random names, and can only be opened through the admin panel.
- Spam: 5 submissions a minute per visitor, plus a hidden honeypot field.

## Reference numbers

`GRV-<year>-<6 digits>`, numbered from 000001 each year (Malaysia time). The
column is unique; if two complaints take the same number at once, the second
takes the next one.

## Statuses

| Status | Who can set it |
|---|---|
| Submitted | Automatic, on submission |
| Under Review, In Progress, Awaiting Information | `grievances.edit` |
| Resolved | `grievances.approve`, only through **Resolve complaint**, which requires the resolution summary, action taken and final response |
| Closed | `grievances.approve` |
| Reopening a Resolved or Closed complaint | `grievances.approve` |

Each change records who and when (the complaint's history and the audit log).
Staff may add a message to the complainant with a status change and choose
whether to email them. **Complaints cannot be deleted**: the model refuses, and
there is no delete action. Closed complaints stay on record.

## Admin > Grievance / Complaints

- Summary cards: Total, New (Submitted), Pending (Under Review + Awaiting
  Information), In Progress, Resolved, Closed.
- List: search by reference or name; filter by category, area, status,
  submission dates and "Assigned to me" / "Not assigned"; sort any column; 25 a page.
- Complaint page: complainant details, linked booking (opens the booking for
  those who can see it), description, expected resolution, attachments (view or
  download, each opening logged), resolution, history, email log.
- **Assignment** (`grievances.approve`): officer, responsible department,
  conservation area, priority and an optional note. Only staff who can work on
  complaints in that area are offered. The officer is emailed.
- **Internal remarks** (`grievances.edit`): investigation, action taken,
  findings and recommendations, proposed resolution, or a general note. Never
  shown or sent to the complainant. Items sent to the complainant are marked
  "Sent to complainant" in the history.

## Permissions

`grievances.view`, `grievances.edit`, `grievances.approve`. Area-scoped: people
see and handle complaints of their assigned areas only. Complaints with no area
need "All areas" (or Super Admin).

| Role | Default |
|---|---|
| Super Administrator | Everything |
| Administrator | View, edit, approve (assign, resolve, close) in their areas |
| Staff | View and edit (remarks, review statuses) in their areas |
| Management / Viewer | View in their areas |

## Emails

| When | To |
|---|---|
| Complaint submitted | Acknowledgement to the complainant (reference, subject, date) |
| Complaint submitted | Alert to active Super Admins, Administrators with `grievances.approve` in the complaint's area, and `GRIEVANCE_NOTIFY_EMAIL` (comma-separated in `.env`; falls back to `ENQUIRY_NOTIFY_EMAIL`) |
| Officer assigned | The officer |
| Status changed (if ticked) | The complainant, with the optional message |
| Resolved | The complainant, with the final response |

Emails to the complainant are sent as "Borneo Refugia Adventure" with the logo
and website colours, using the same layout as the enquiry acknowledgement
(docs/enquiries.md). Staff alerts keep the plain layout.

Same mail settings as the booking emails; `BOOKING_EMAILS=false` turns them off.
A mail failure never stops the submission or the change: the email is queued
and retried, and every attempt (sent, retrying, rejected) is recorded in the
audit log and shown on the complaint page.

## Tables

`grievances` (the complaint, current assignment and resolution),
`grievance_attachments`, `grievance_updates` (status changes, assignments, area
and priority changes, internal remarks, responses sent, resolutions).
Migration: `2026_12_14_600001_create_grievances_tables.php`.

Tests: `tests/Feature/GrievanceTest.php`.
