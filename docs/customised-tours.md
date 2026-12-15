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
- the visitor type:
  1. Researcher / Research Assistant / Look-See Visit
  2. Government / Organization / NGOs
  3. Collaboration Partners
  4. Sabah Nature Club
- the visitor category (CAT A–F), which decides the rates;
- adults and children, up to 200 guests (other booking types allow 20).

**Step 3 (Tour):**

| Part | How it works |
|---|---|
| Dates | Arrival and departure. A one-day tour (same day) is allowed when no accommodation is chosen. Nights and days are worked out automatically. |
| Accommodation (optional) | A room or bed type and the number of rooms. Priced per room per night, or per person per night for the hostel and tented camp. |
| Extras | Extra beds and similar items, by quantity. |
| Meal plan | A table with one row per day: Breakfast, Lunch, Dinner, Tea break. Breakfast, lunch and dinner on the same day are charged as "Whole Day Full Meals". **Own food** can be ticked only for the hostel or tented camp. Buttons fill "Full meals every day" or "No meals". |
| Guides | The guide type (for example Ranger). The number of guides is automatic: **1 guide for every 6 guests**, charged per guide per day. |
| Transport, activities, camera fee | Quantities. |
| Other services and facilities | Quantities (in a section that opens on click). |
| Charged automatically | Compulsory fees (conservation fee; bench fee per night for researchers only) and the user charge for the chosen hostel or tented camp. |

The **Estimated quotation** box updates as the guest changes anything. The
review step lists every line.

## 2. How the price is worked out

1. Each item: rate for the chosen category × quantity (rooms × nights,
   guests × nights, guests × days, guides × days, or the quantity chosen).
2. Subtotal of the items.
3. Plus the admin charge (5% on the 2026 card).
4. Plus SST (8%) on the subtotal and admin charge.
5. Plus tourism tax for international categories (per night × nights ×
   guests).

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
