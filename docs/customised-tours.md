# Customised Tours

Guests can build a customised tour on the public booking form, in the same way
as a Day Visit. They see an estimated quotation while they choose. The form
follows the "DVCA – Customized Tour" sheet. Staff then check and adjust the
quotation that the booking creates.

It works in every area that offers the **Customised** booking type (Booking
Types screen) **and** has customised items on the ACTIVE card. Other areas still
take a customised booking as a request for a quotation, as before.

## 1. What the guest fills in

**Step 2 (Group):**

- the group or client name;
- the **guest list**, up to 200 guests. For each guest:
  - full name, as on the MyKad or passport;
  - **Local** (Malaysian, MyKad / MyKid number) or **International** (passport
    number, nationality, date of birth and gender);
  - the visitor type:
    1. Researcher / Research Assistant / Look-See Visit
    2. Government / Organization / NGOs
    3. Collaboration Partners
    4. Sabah Nature Club
  - a copy of the MyKad / MyKid or passport (JPG, PNG or PDF, up to 10 MB).
    It uploads as soon as it is chosen; every guest needs one.

From a MyKad / MyKid number (YYMMDD-PB-###G) the form reads the date of birth
and the gender (last digit odd = male). The age **on the arrival date** and
Local / International decide each guest's visitor category:

| Age on arrival | Local | International |
|---|---|---|
| under 13 (under 6 pay the 6–12 rate) | CAT A | CAT D |
| 13–17 | CAT B | CAT E |
| 18 and over | CAT C | CAT F |

A group may mix visitor types and categories. A summary shows the guests,
adults (18+), children, male, female, international, and the count per
category and per type. Adults and children on the booking come from it.

**Step 3 (Tour):**

| Part | How it works |
|---|---|
| Dates | Arrival and departure. A one-day tour (same day) is allowed when no accommodation is chosen. Nights and days are worked out automatically. |
| Accommodation (optional) | **Each guest chooses** where they stay on their guest card (a room type, the hostel, the tented camp, or none for a day visit); "Same for everyone" sets all guests at once. Each room type chosen asks for the number of rooms (default two guests to a room; a house is one), priced per room per night at the highest rate among the guests staying there. The hostel and tented camp are priced per guest, per night, at each guest's rate. The admin guest list shows each guest's accommodation. |
| Extras | Extra beds and similar items, by quantity. |
| Meal plan | A table with one row per day: Breakfast, Lunch, Dinner, Tea break. Breakfast, lunch and dinner on the same day are charged as "Whole Day Full Meals". **Own food** can be ticked only when everyone staying is in the hostel or tented camp. Buttons fill "Full meals every day" or "No meals". |
| Guides | The guide type (for example Ranger). The number of guides is automatic: **1 guide for every 6 guests**, charged per guide per day. |
| Transport, activities, camera fee | Quantities. Optional activities are recorded for planning and paid at the destination. The camera fee is for DSLR cameras (non-commercial). |
| Other services and facilities | Quantities (in a section that opens on click). |
| Charged automatically | Compulsory fees (conservation fee; bench fee per night for researchers only) and the user charge: the hostel & tented camp rate for guests staying there, the other rate for everyone else. |

The **Estimated quotation** box updates as the guest changes anything. The
review step lists every line.

## 2. How the price is worked out

1. **Per-guest items** (conservation fee, bench fee, user charges, meals, hostel
   and tented camp beds): one line per visitor category, at that category's
   rate × its guests × nights or days.
2. **Shared items** (rooms, extras, guides, transport, activities, services,
   facilities): at the **highest** rate among the group's categories.
3. Items set **Only for** one visitor type (the bench fee and the Visitor
   Type 1 chalet: researchers) are charged for those guests only, and offered
   only when the group has one.
4. Subtotal of the items.
5. Plus the admin charge (5% on the 2026 card).
6. Plus SST (8%) on the subtotal and admin charge.
7. Plus tourism tax for the **international guests** (per night × nights ×
   international guests).

The rules come from the card's **Charges & Tax** screen. The booking stores the
lines and totals; later rate changes do not alter it.

## 3. The quotation

Each priced customised booking gets a quotation (`QT-YYYY-0001`) with the same
lines and total. It appears in **Quotations** and on the booking page in the
**Customised Tour** panel, together with what the guest chose.

Staff can edit the quotation: change quantities, add or remove items, and give a
discount with the official letter reference.

- **Discounts:** compulsory fees and direct costs (meals and similar) cannot be
  discounted, so the discount is capped at the total of the other items.
- **Keeping the booking in step:** while the booking is **unpaid** and pending
  or confirmed, saving the quotation updates the booking's lines and total to
  match. Once a payment is recorded the booking keeps its price.

## 4. Master lists (Admin › Visitor Rates › Customised Tour Rates)

| List | What it holds |
|---|---|
| Items and rates | One row per item, rates for CAT A–F. Unchanged from before. |
| **Item settings** (new) | For each item: <br>– **category** (Accommodation, Extras, Compulsory, F&B, Guide, Transport, Activity, User charge, Service, Facility); <br>– **charged** (per person, per person per night, per person per day, per room per night, per guide per day, or by quantity); <br>– **cost type** (Standard, Compulsory, Direct cost: the last two cannot be discounted); <br>– **meal** (B, L, D, full day, tea break) for F&B items; <br>– **hostel / camp** (allows own food, and links the matching user charge); <br>– **only for** a visitor type (for example the Visitor Type 1 chalet rate, and the bench fee, which only researchers pay); <br>– **on booking form** (untick to keep an item for staff quotations only, such as monthly rates). |
| **Visitor types** (new) | The four types above; rename, reorder, switch off, or add more. |
| **Set up from another area** (new) | Shown for an area with no items: copies every item, setting and rate from another area on the same card. Then review the rates for the new area. |

Settings were filled in automatically from the sheet for Danum Valley. New
items get sensible settings from their section and name; check them in the
Item settings table.

### Rates added from the sheet

- **CAT F** was empty in the workbook. It was filled from the Customized Tour
  sheet, scaled by each card's own CAT E rate. The 2027 card therefore keeps its
  +5%.
- **Merged cells** in the sheet (one rate for several categories) were spread
  to each category.

Every rate added is in the card's change log, marked "(from the Customized Tour
sheet)".

## 5. Limits

- Accommodation chosen in a customised tour is **not checked against room
  availability**. Staff confirm rooms when they review the booking.
- Only Danum Valley has customised items today. For the other areas, use
  **Set up from another area**, then adjust the rates.

## 6. For developers

- **Migration** `2026_12_15_100001_set_up_customised_tours`:
  - new table `customised_visitor_types`;
  - new `customised_items` columns: `category`, `charge_basis`, `cost_type`,
    `meal_code`, `basic_lodging`, `customised_visitor_type_id`, `is_public`,
    `settings_reviewed`;
  - new column `bookings.tour_config` (JSON);
  - runs `CustomisedTour::backfill()`.
- **`App\Support\CustomisedTour`:** the constants, the guide rule, the settings
  inferred from the sheet, and the backfill. The backfill only touches items
  with `settings_reviewed = false` and only inserts missing rates.
- **`App\Services\Rates\CustomisedTourPricer`:** prices the `tour` input.
  It is called from `BookingPricer`. It also creates the quotation
  (`BookingCreationService`) and syncs the booking from an edited quotation
  (`QuotationController::update`).
- **Booking form:** `resources/views/booking/partials/customised-group.blade.php`
  and `customised-builder.blade.php`.
- **Tests:** `tests/Feature/VisitorRates/CustomisedTourTest.php`.

## Guest list and identity documents

- The booking page (admin) shows the guest list: name, MyKad / passport
  number, date of birth and age on arrival, gender, category, visitor type,
  and a **View** link to the copy. Only staff who can see the booking can open
  a copy.
- MyKad / passport numbers are stored encrypted. Copies are kept on the private
  disk (`storage/app/private/guest-documents/<booking ref>/`), never in the web
  folder.
- A copy uploaded on the form but never used for a booking is deleted after a
  day (`guests:prune-documents`, hourly).
- Quotation lines carry their own category for mixed groups; staff can change a
  line's category, and enter the number of **International guests** for the
  tourism tax (blank: everyone when the quotation's category is foreign).

## What the guest sees of the price

Item rates are for the admin team only. The booking form, the estimate, the
confirmation page and the booking emails show only:

- **Tour price** (all items and the admin charge, before tax);
- **SST**;
- **Tourism tax (international guests)**, when there are any;
- **Total**.

The form never receives the rates: it only knows which categories each item is
offered to. Staff see every line on the booking page and the quotation.

The **Charged automatically** box shows, for each compulsory charge, what it is
for and who it applies to, worked out from the guest list and dates, for
example "All 4 guests, once" or "1 researcher × 2 nights". It also says when a
charge does not apply ("No bench fee: no researchers in your group", "No bench
fee on a one-day tour"). The wording of what each charge is for is in
`CustomisedTour::CHARGE_NOTES` (matched on the item name); please have the
admins confirm it, especially for the bench fee and user charges.
