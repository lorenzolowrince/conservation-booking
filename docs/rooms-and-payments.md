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

## Paying by bank transfer or DuitNow QR

There is no online payment gateway. Guests pay by bank transfer or DuitNow QR,
upload proof of payment, and staff check the receipt and confirm.

**Reference.** New bookings get a random reference: the area code, the date
and six hexadecimal characters, e.g. `DVCA20261214A1B2C3` (unique index on
`bookings.booking_ref`). It cannot be guessed from another reference. Guests
put it in the transfer description. Older references (`DVCA-20260401-0001`)
keep working.

**Amount.** The amount to pay is the booking total worked out from the rates
when the booking was made (`Booking::payableAmount()`; sums use
`Booking::PAYABLE_COLUMN`). The confirmation page, the upload page, the
emails, the admin list, its tiles and the CSV export all take it from there.
Money is shown as `RM 1,234.00` (`App\Support\Money::rm`). A booking whose
price is still to be set (customised tours, some day trips) shows no payment
details until staff set the price.

**Statuses.** Pending (not paid yet, or paid but not checked), Confirmed (staff
checked the payment), Cancelled; Completed after the visit. Capacity: Pending
and Confirmed bookings hold places (`Booking::ACTIVE_STATUSES`); Cancelled and
Completed do not.

### Guest

1. After booking, the confirmation page shows the reference in large type,
   what was booked, the amount to pay, the bank details (copy buttons for the
   account number and the reference), the DuitNow QR (tap to enlarge; Esc or a
   tap closes it), **Upload payment receipt** and a WhatsApp button with the
   message "Hi, I have paid for my booking. My reference number is REF."
2. The email "Booking received – payment pending" has the same details, the QR
   and the upload link. If the email fails, it is queued and retried; the guest
   still sees the confirmation page.
3. **Upload Payment Receipt** (`/booking/payment`, in the menu, the footer,
   Track Booking, the confirmation page and the email):
   - the reference (filled in from `?ref=`) and the file;
   - shows the name shortened ("Jane T."), what was booked, the dates, the
     amount and the status, never contact details;
   - unknown reference or cancelled booking: refused; paid and confirmed:
     "Your payment is already confirmed";
   - JPG, PNG or PDF up to 5 MB. The type is read from the file's content
     (magic bytes), not its name. Saved as `REF_YYYYMMDDHHMMSS.ext`. A new
     upload replaces the old receipt and the old file is deleted;
   - 10 uploads a minute per IP address; CSRF protected.

Receipts are stored in `storage/app/private/receipts`, outside the public web
folder. They open only through Admin > Bookings > (booking) > View receipt,
for signed-in staff who can see the booking.

### Staff

- **Bookings list:** an alert "N pending with receipt uploaded" with a button
  that shows them; the status filter "Pending + receipt uploaded"; tiles with
  the count and amount of each status, and "N with receipt — to confirm" in the
  Pending tile; a receipt icon on rows with a receipt; **Export CSV**
  (reference, name, area, item, amount, status, payment status, receipt
  uploaded/checked, dates; needs `bookings.export`).
- **Bulk Confirm:** tick bookings and press Confirm. Only bookings still
  Pending (in the user's areas) are confirmed; the others are skipped and named.
- **Booking page > Payment Receipt:** the file, View receipt (images also show
  a preview), upload date, **Confirm payment**, and replace or remove the
  receipt (for example one sent by WhatsApp).
- **Confirm payment** (also Bulk Confirm, and the Confirmed status button with
  "payment received" ticked) records the balance due as a payment in the
  booking's payment records, marks the receipt checked and sets the booking to
  Confirmed. The guest gets "Your booking is confirmed" once: confirming again
  sends nothing. All of it goes through `App\Services\PaymentConfirmation`,
  which a payment gateway could call later.
- After payment is confirmed, Reschedule warns that it does not change the
  amount; any difference is recorded as a payment or refund.
- Audit log: receipt uploaded/replaced (guest or staff), receipt removed (with
  reason), payment confirmed, status changes (from → to, single or bulk), bulk
  confirm summary, payments recorded.

Permissions: `payments.approve` confirms payments (Administrator, Super
Administrator); `payments.edit` replaces or removes receipts; anyone with
`bookings.view` (including Management / Viewer) can view receipts.

### Settings (.env on the server)

| Setting | Meaning |
|---|---|
| `PAYMENT_BANK_NAME`, `PAYMENT_ACCOUNT_NAME`, `PAYMENT_ACCOUNT_NUMBER` | Bank transfer details. |
| `PAYMENT_QR_PAYEE` | Name under the QR code (defaults to the account name). |
| `PAYMENT_WHATSAPP` | WhatsApp number for payment questions. |
| `PAYMENT_QR_IMAGE` | QR image under `public/`, default `images/payment/duitnow-qr.png`. Shown only when the file exists. |

Run `php artisan config:cache` after changing them. Anything left empty is not
shown; with no bank details and no QR, guests are told the team will email
them how to pay, and the bookings list warns staff.
