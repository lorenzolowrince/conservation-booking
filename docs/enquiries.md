# Enquiries, destinations and services

Added 2026-12-14 for the BRASB website brief ("Quick-glance company
highlights", "Separate tourism destinations from corporate services",
"Plan Your Journey & Make an Enquiry").

## Public pages

| Page | URL | What it shows |
|---|---|---|
| Homepage | `/` | Hero with **Plan Your Journey**; **BRASB at a Glance**; **Explore Our Destinations** (the first gets the wide feature row); the other active areas; **Our Services & Capabilities**. |
| Destinations | `/destinations` | All destination cards and the other conservation areas. |
| Destination page | `/destinations/{key}` | Only for destinations that are not a conservation area (currently Community-Based Tourism). The others open the area's page. |
| Services | `/services` | The six services, corporate background, offices. |
| Enquiry form | `/enquiry` | The form. `?destination=` (a destination key or an area slug) and `?type=` preselect it. |
| Thank-you | `/enquiry/sent` | Shown once after sending, with the reference. |

"Plan Your Journey" also sits in the main navigation, on each destination card,
on the destination pages, in the area pages' sidebar and in a band near the bottom
of the tourism pages. The desktop navigation shows from 1280px wide; narrower
screens use the menu, which starts with Plan Your Journey.

## Editing the content

Everything is in `config/site.php`:

- `company`: the four "at a glance" facts and the two offices.
- `destinations`: order, names, themes and the enquiry type each card's button
  preselects. A destination with `area` takes its photo, colours and
  description from that conservation area, and is hidden while the area is
  inactive. Destinations without `area` use `summary`, `about`, `highlights`,
  `visit`, and `image` (a file under `public/`, e.g.
  `images/destinations/community-based-tourism.webp`). **Community-Based
  Tourism has no photo yet** and show a plain coloured panel until one is set.
  Kawag Danum Rainforest Lodge was removed on 2026-12-16 (no longer operated by
  NeoGia); `/destinations/kawag-danum` redirects to `/destinations`.
- `services`: the six service cards.
- `enquiry_types`: the "Type of Enquiry" options.

## What happens to an enquiry

1. It is saved with a reference such as `ENQ-20261214-0001` and status **New**.
2. The visitor gets an acknowledgement email with their details.
3. The team gets an alert. Replying to it writes to the visitor. It goes to:
   - active Super Admins;
   - active Administrators who have `enquiries.edit`;
   - every address in `ENQUIRY_NOTIFY_EMAIL` in `.env` (comma-separated,
     e.g. the reservations mailbox).
4. Staff handle it in **Admin > Enquiries**: set the status (New, In progress,
   Closed) and a team note. The list shows open enquiries by default, and the
   menu shows how many are new.

The acknowledgement and the team alert are sent as "Borneo Refugia Adventure" with the logo and
website colours. The layout is `resources/views/vendor/mail/html/brand-message.blade.php`
(plain text in `../text/`) and the colours are in `html/themes/brand.blade.php`.

Emails use the same mail settings as the booking emails and are turned off with
`BOOKING_EMAILS=false`. If the mail server cannot be reached, the enquiry is
still saved and the email is retried automatically. Receipt, each email,
status and note changes, and deletions are recorded in the audit log.

Spam protection: 5 submissions a minute per visitor, and a hidden honeypot
field. Bots that fill it see the thank-you page, but nothing is saved or sent.

## Permissions

`enquiries.view`, `enquiries.edit` (status and note), `enquiries.delete`.
Enquiries are not tied to an area. Defaults: Administrator and Staff can view and
edit, Management / Viewer can view, and only Super Admins can delete (meant for
spam and duplicates; genuine enquiries are better closed).
