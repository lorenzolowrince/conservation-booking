# Rooms and payments

## Rooms

**How many bookings an accommodation can take** is still its unit count
(Accommodations > edit > units). The availability check, the public site and
the admin booking form all use that number, as before.

**Named rooms** say which guest sleeps where.
- Admins add them under **Accommodations > "Name rooms"**, either one at a time
  or as a numbered series (for example "Chalet 1" to "Chalet 6").
- If the number of rooms in use differs from the unit count, the page says so.
  It offers to accept bookings for that number of rooms from then on.
- A room that has been given to a booking cannot be deleted. Mark it "out of use"
  instead: it is then not suggested and cannot be given to new bookings.

**On a booking** (pending or confirmed, with accommodation), the Rooms panel:
- shows how many rooms the party needs (guests divided by room capacity,
  rounded up: the same rule as the availability check);
- suggests the first free rooms in use;
- refuses a room that is already given to another pending or confirmed
  booking for any of the same nights (leaving and arriving on the same day is
  fine), a room of another accommodation, a room out of use, or more rooms
  than the party needs.

When a booking is rescheduled, cancelled or completed, rooms that no longer
fit are taken off automatically. The page names them, and the change is in
the audit log.

Permissions:
- giving rooms needs `bookings.edit` in the area (Admin and Staff);
- managing rooms needs `units.*` (Admin).

## Payments

Each booking has a list of payments received and refunds given: amount,
method, date, reference, notes and who recorded it.
- The **payment status** follows from the list:
  - **paid** once what was received, less refunds, covers the total;
  - **refunded** once money has gone back and the total is no longer covered;
  - **unpaid** otherwise. A part payment shows as a balance due.
- A refund cannot be more than what has been paid.
- Records are never deleted. A mistake is **voided** with a reason: it stays
  visible, crossed out, and stops counting.
- Recording and voiding need `payments.edit` (Admin); seeing the list needs
  `payments.view`.

**Records from before:** when this was installed, every booking already marked
paid got one payment for its total. Every booking marked refunded got that
payment and a matching refund. Each of these is labelled "Recorded
automatically" and was entered by "System". An Excel import marked paid or
refunded creates the same records.
