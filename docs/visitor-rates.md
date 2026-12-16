# Visitor Rates

The Visitor Rates module holds the conservation-area rates from the workbook
*ITEMISED RATE FOR VISITORS TYPE 2026*. Bookings and quotations are priced
from them. Admins manage the rates under **Admin › Visitor Rates** (admin and
super admin roles only).

Contents:

1. [Rate cards](#1-rate-cards)
2. [Yearly update: clone, edit, regenerate, review, activate](#2-yearly-update)
3. [The screens](#3-the-screens)
4. [How package prices are calculated](#4-how-package-prices-are-calculated)
5. [How bookings are priced](#5-how-bookings-are-priced)
6. [Quotations for customised tours](#6-quotations-for-customised-tours)
7. [Known issues carried over from the Excel workbook](#7-known-issues-carried-over-from-the-excel-workbook)
8. [For developers](#8-for-developers)

---

## 1. Rate cards

A **rate card** is one complete set of rates with a validity period, for
example *Visitor Rates 2026*, 1 Jan – 31 Dec 2026. Every rate belongs to one
card.

| Status   | Meaning | Who can edit |
|----------|---------|--------------|
| DRAFT    | Being prepared. Not used for bookings. | Any admin |
| ACTIVE   | Used for bookings whose visit date falls in its validity period. | Super admin only, and only after ticking "I understand this changes live prices" |
| ARCHIVED | Replaced. Kept for history and for bookings already made. | Nobody |

Rules:

- **The visit date picks the card.** A booking uses the ACTIVE card whose
  validity covers the check-in (visit) date, not the date the booking is made.
- **Activating a card archives any ACTIVE card with an overlapping validity
  period.**
- **Only DRAFT cards can be deleted,** and only if no quotation uses them.
- **Every change is logged:** each changed field is written to the change
  log with the old value, the new value, who changed it and when. The latest
  changes are shown on the Rate Cards screen.

## 2. Yearly update

Do this well before the new year, so the new card is ACTIVE before the first
bookings for that year.

1. **Clone.** Go to **Rate Cards**, choose *Clone* on the current card and
   enter:
   - the new name, for example *Visitor Rates 2027*;
   - the validity dates, 1 Jan – 31 Dec 2027;
   - optionally, a percentage applied to every rate, such as 5 for +5%.
     Amounts are rounded half-up to 2 decimals.

   The copy is a **DRAFT**. It contains every rate table and the customised
   tour items. Package prices are regenerated for it. Manual price overrides
   are **not** copied, because they were set for the old year.
2. **Edit.** Choose the new card in the card picker at the top of each screen,
   then update what changed: *Charges & Tax*, *Day Visit Rates*, *Package
   Item Rates*, *Package Formula*, *Add-ons* and *Customised Tour Rates*.
   Edited cells are highlighted until you save. The page warns you if you try
   to leave with unsaved changes.
3. **Regenerate.** On **Package Prices**, choose *Regenerate* for each area
   that sells packages (today, Danum Valley). The screen lists every price that
   changed, from old to new. Saving *Charges & Tax* can also regenerate
   straight away.
4. **Review.** Check the Package Prices table against the approved rates.
   - Use *Export* (Excel) or *Print* to share it for sign-off.
   - Where an agreed price differs from the calculated one, enter it as an
     **override** with a reason. Overrides are kept when prices are
     regenerated.
5. **Activate.** On **Rate Cards**, choose *Activate* on the new card and tick
   the confirmation. Overlapping ACTIVE cards are archived.

   Activation does not change bookings already made: each booking keeps the
   prices it was given (see [section 5](#5-how-bookings-are-priced)).

> Command-line alternative for step 3:
> `php artisan rates:generate {rateCardId} {area id or code}`, for example
> `php artisan rates:generate 2 DVCA`. On an ACTIVE card it asks for
> confirmation first (`--force` skips the question).

## 3. The screens

| Screen | What it holds |
|--------|---------------|
| Rate Cards | List of cards: create, clone, activate, delete drafts. Shows the change log. |
| Booking Types | Which booking types each area offers: Package Tour, Day Visit, Customised. The booking forms show only these. Accommodation Only (a room without a package) was switched off on 16 Dec 2026; `BOOKING_ACCOMMODATION_ONLY=true` brings it back, and existing bookings of that type are kept. The homepage "Begin Your Borneo Journey" panel (`resources/views/partials/plan-visit.blade.php`) uses the same list: the visitor picks a destination photo, then one of its booking types, and the booking form opens on the next question (Day Visit and Customised go straight to the dates). |
| Charges & Tax | Per card: admin charge %, SST %, tourism tax per night for international guests, rounding step, and the transfer schedule note. |
| Day Visit Rates | Entry rates per area and visitor group: 0–6, 7–12, 13–17, adult 18–59, senior 60+, and Person with Accessibility Needs. Malaysian and non-Malaysian rates. 0.00 means free. You can copy one area's rates to another. |
| Package Item Rates | The building blocks of package prices: room rates per room type and stay, activity and meal items, and the child room rule. You can raise selected rates by a percentage. |
| Package Formula | Which items make up a package and how each is counted: per stay, per night, per day or a fixed number. |
| Package Prices | The calculated price per person, for each market × room × stay × occupancy (single / twin / child 7–12). Overrides, regenerate, export and print. |
| Add-ons | Optional extras sold with a package, such as night walks, private guides and transfers. Each has a minimum and maximum group size and a minimum number of days. |
| Customised Tour Rates | Items and rates per visitor category (CAT A–F), item settings, visitor types, and copying items to another area. See `docs/customised-tours.md`. |
| Quotations | Quotations for customised tours. See [section 6](#6-quotations-for-customised-tours). |

## 4. How package prices are calculated

These are per-person prices, reproducing the 2026 Excel sheets:

```
compulsory = sum of COMPULSORY items × quantity               (no admin charge)
experience = sum of EXPERIENCE items × quantity × (1 + admin %)
room       = single: room rate × nights
             twin:   room rate × nights ÷ 2
             child:  per the child room rule                   × (1 + admin %)
subtotal   = compulsory + experience + room, rounded UP to the card's rounding step (e.g. RM 10)
SST        = rounded subtotal × SST %
tourism    = international guests only: tourism tax per night × nights, per room:
             single pays it all, twin sharers half each, a child sharing the
             room none (a child in their own room pays it all)
final      = rounded subtotal + SST + tourism tax
```

All money is stored as DECIMAL(10,2). Every rounding step is half-up to
2 decimals, done in whole numbers so the results match Excel exactly. All 78
package prices in the 2026 workbook are reproduced to the cent (automated
test), except that the workbook charged tourism tax per guest: since
16 Dec 2026 it is per room, so twin and child prices for international guests
are lower than in the workbook.

### Published prices (Maliau Basin, Imbak Canyon)

Some areas' rate cards give **final per-person prices** instead of itemised
costs. These are kept in `published_package_rates` (per card, area, market,
room type, stay and single / twin / child) and the generator uses them instead
of the formula:

```
subtotal = published price (before tax)
SST      = subtotal × card SST %
tourism  = international guests, where the card says so: tourism tax per night × nights,
           per room (single all, twin half each, child none)
final    = subtotal + SST + tourism tax
```

- Loaded from `database/seeders/data/published_rates_2026.php` by
  `App\Services\Rates\PublishedRates` (Maliau Basin and Imbak Canyon 2026
  cards, valid until 31 March 2027, on the 2026 and 2027 cards). Maliau adds
  tourism tax for non-Malaysians; Imbak's card does not mention it.
- Tourism tax is charged per room per night, as the cards say, for every area.
- Dormitory and camping prices are per person: sold as single only, with no
  twin or child price.
- Cloning a card copies the published prices (with the percentage, if any).
- To change one price, use an override on **Package Prices**. To load a new
  card, update the data file and run `PublishedRates::apply()` on the card.
- Maliau's *Lost World of Sabah* trekking packages are priced by group size,
  so they are not bookable online: they are shown on the Maliau page and
  booked by enquiry (`config/area_terms.php`, which also holds the payment and
  cancellation policy (shown for Maliau, Imbak and Danum), Maliau's booking
  rules and insurance, and the filming fees).

### Add-on units

| Unit | Priced | Guest chooses |
|---|---|---|
| `pax` | per guest | number of guests (min / max guests apply) |
| `way` | per way, for the group | one way or return (2) |
| `trip` | once, for the group | yes or no |
| `day` | per day, for the group | number of days, up to the stay's days (min days apply) |

## 5. How bookings are priced

Bookings made on the public booking form and on **Admin › Bookings › Create**
are priced the same way, by one service.

| Booking type | Price |
|---|---|
| **Package Tour**, in an area with package prices on the card (Danum Valley; Maliau Basin and Imbak Canyon from their published prices) | The guest chooses a room type. Each guest is charged the package price for their market, room, stay and occupancy (the override, if one is set). <br>– Adults, single room: SINGLE price. <br>– Adults, twin sharing: TWIN price. <br>– Children 7–12: KID price. <br>– Guests 13 and over pay the adult price. <br>– Children 0–6 are listed as **"price to be confirmed by staff"** and are not in the total. <br>Add-ons are added at their rate × guests, or × ways for transfers. |
| **Day Visit** | Day-visit rates by area and visitor group, Malaysian or non-Malaysian. The visit starts and ends on the same day. |
| **Customised Tour** | Where the area has customised items on the card, the guest builds the tour on the form and it is priced from the CAT A–F rates; a quotation is created with it. See `docs/customised-tours.md`. Elsewhere it is a request for a quotation, which staff then prepare. |
| **Accommodation Only**, and packages in areas without rate-card prices | Unchanged: the existing package or accommodation price, plus 6% SST. |

How the details are decided:

- **Market:** the lead booker's nationality decides it. Malaysian pays the
  local rate; any other nationality pays the international rate.
- **Stay:** the number of nights decides it (2 nights = 3D2N, and so on).
  Dates that match no priced stay are refused.
- **Rules checked:**
  - Twin sharing must be an even number of adults.
  - A room type without a twin price can't be booked twin.
  - Add-on minimum and maximum group sizes and minimum days are enforced.
  - Only booking types the area offers are accepted.
- **Fallbacks:**
  - If no ACTIVE card covers the visit date, packages fall back to the
    existing prices.
  - A day visit with no rates for that date is confirmed by staff.
- **Saved prices:** each line (description, quantity, unit price, amount, the
  card used) is copied onto the booking. Later rate changes never alter a
  booking already made.

  The booking page and the confirmation page show these lines. For rate-card
  bookings the tax shown is the SST and tourism tax already included in the
  package prices.

### Day Visit questions

A Day Visit booking also asks, on the Details step, a few questions defined
once in `app/Support/DayVisitProfile.php` (labels, options, which are required)
and stored as JSON in `bookings.visit_profile`. Each answer is asked once:

- **With the lead booker's details:** country of residence (a list of
  countries, pre-selected from the nationality), state / region (a list of
  Malaysian states for Malaysia, free text elsewhere), preferred communication
  (optional).
- **Residency is not asked.** It is worked out from country and state:
  Sabah = Local, the rest of Malaysia (Labuan included) = Domestic, any other
  country = International. It is for reporting only; the price still follows
  nationality.
- **About your visit:** age group (of the lead booker), first-time or repeat
  visitor, how they heard about the area, main purpose of visit. "Other" asks
  for a description.
- **Activity preferences** (all optional): preferred activity, special
  interest, morning / afternoon / night activity, private guide, transfer,
  preferred duration, activity flexibility.
- **From the booking, not asked again:** booking ID, booking date, visit date,
  and the adults, children and group size counted on the Dates step.

Staff see the answers in the **Day Visit Profile** panel on the booking page.
The bookings CSV export has one column per question (blank for other booking
types). Bookings made by staff and other booking types have no profile.

## 6. Quotations for customised tours

Tours built on the booking form create their quotation automatically; see
`docs/customised-tours.md`. Staff can also create one by hand:

1. **Create:** under **Quotations › New quotation**, enter:
   - the client;
   - the area and visitor category (CAT A–F);
   - the arrival and departure dates;
   - the number of adults and children.
2. **Add lines:** add a line for each item; its rate comes from the card for
   the chosen category.
3. **Adjust the total:** apply a discount (with a reference), the admin charge
   and SST from the card, tourism tax for international groups, and a deposit.
   Tourism tax is per room per night: *Rooms for international guests*
   (blank = two to a room, never more than one room each) × nights × the
   card's rate. Customised tours built online ask the same question when the
   group has international guests and chooses accommodation; with no
   accommodation there is no tourism tax.
   Optional activities (night walk, night drive and so on) chosen online are
   weather-dependent and paid at the destination: they are recorded on the
   booking (*Optional activities requested*) for planning, and are not
   charged on the estimate or the quotation.
4. **Save:** the quotation is numbered `QT-YYYY-0001`. Its rates and totals
   are copied onto it, so later rate changes do not alter it.
5. **Send:** use *Print* and "Save as PDF" in the browser to send it.

## 7. Known issues carried over from the Excel workbook

These were **not corrected**: the system reproduces the workbook as it is.
Each can be changed on the screens above once management decides.

1. **INTL Tented Camp 3D2N child:** the workbook sheet shows RM 1,866.80, but
   its own formula, and the seed data, give RM 1,564.40. The system uses
   RM 1,564.40. To charge the sheet value, enter an override on Package Prices.
2. **Child room charge:**
   - It differs by room type.
   - The local child room rates for Superior Deluxe and Standard
     (RM 280 / RM 182) are entered but no formula uses them.

   Set it in the child room rule on Package Item Rates.
3. **Tourism tax** is charged per person per night, **children included**.
   Set the amount on Charges & Tax.
4. **International private transfers** (RM 400 / RM 700) are cheaper than the
   local rates (RM 450 / RM 800). Change them on Add-ons.
5. **Customised Tour CAT F** was empty in the workbook. It has since been
   filled from the Customized Tour sheet (see `docs/customised-tours.md`).
   The scheduled transfer rates RM 98 / RM 116 may still be on the wrong rows.
   Check them on Customised Tour Rates.
6. **SST differs between pricing methods:**
   - The rate card uses **8%** SST.
   - Bookings priced the existing way still add **6%**: accommodation-only
     bookings, packages outside Danum Valley, and dates no card covers.

   Management should confirm which rate applies.
7. **Add-ons** are added without SST, as the brief describes. Confirm whether
   SST should apply to them.

## 8. For developers

### Tables

All tables are new; no existing table was changed.

- `booking_types`
- `area_booking_types`
- `rate_cards`
- `visitor_categories`
- `day_visit_rates`
- `stay_durations`
- `rate_room_types`
- `rate_items`
- `package_item_rates`
- `package_components`
- `child_room_rules`
- `package_prices`
- `add_on_items`
- `customised_items`
- `customised_item_rates`
- `customised_visitor_types` (added later, with new `customised_items` columns and `bookings.tour_config`)
- `rate_change_log`
- `quotations`
- `quotation_lines`
- `booking_price_lines`

### Seed

`php artisan db:seed --class=VisitorRates2026Seeder`. It refuses to run
twice. It needs the conservation areas first and matches them by code:
DVCA, MBCA, ICCA, SCCA, TRCA, INFAPRO.

### Main classes

- `App\Services\PackagePriceGenerator`
- `App\Services\Rates\BookingPricer`: booking prices and rules
- `App\Services\Rates\BookingRateOptions`: data for the booking forms
- `App\Services\Rates\RateCardCloner`
- `App\Services\Rates\QuotationCalculator`
- `App\Services\Rates\RateChangeLogger`
- `App\Support\Money`: exact cents, half-up rounding

### Tests

Under `tests/Feature/VisitorRates`:

- **Seeder:** the seed data and its counts.
- **Generator, including E1 and E2:** the 78 Excel prices.
- **Admin screens:** every screen, the permissions, ACTIVE-card protection,
  clone, activate and the quotation total.
- **Bookings, including E3 and E4:** booking prices, the rules, and that saved
  prices don't change.

### Choices that differ from the brief, following the existing codebase

- **Naming:** tables and columns follow the project's conventions; for
  example, areas are referenced by `conservation_area_id`.
- **Keys:** tables with a composite natural key use an `id` primary key plus a
  unique index, except `area_booking_types`.
- **Additional Mattress** is kept in `rate_items` like the other items.
- **PDF** comes from a print-friendly page ("Save as PDF"), so no new
  dependency was added.
- **Change log:** `rate_change_log.rate_card_id` can be NULL, for changes that
  aren't tied to one card (booking types per area).
- **Transfer schedule note** is stored on the rate card.
- **Price breakdown:** the bookings table is unchanged. The breakdown lives in
  `booking_price_lines`, and the booking's `subtotal`, `tax` and
  `total_amount` hold the totals.
- **Booking type names:** booking types keep the existing values `package`,
  `day_trip` and `accommodation_only`, plus a new `customised`. `day_trip`
  maps to DAY_VISIT.
- **Areas with no booking types set up** (INIKEA, ZRBD, NDUF) keep the
  original three choices.
