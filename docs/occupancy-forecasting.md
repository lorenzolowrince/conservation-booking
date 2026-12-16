# Occupancy & Forecasting

Admin > **Occupancy & Forecasting** (`/admin/occupancy`). Needs `reports.view`;
exports need `reports.export`; changing alert thresholds needs `settings.edit`.
Users see only the areas assigned to them. Money (revenue, ADR, RevPAR,
projected revenue) shows only when the user holds `finance.view` for **every**
area in the current filter.

Code: `app/Services/Occupancy/` (`RoomNights`, `Forecaster`,
`OccupancyDashboard`), `OccupancyController`, `occupancy:snapshot` command,
`config/occupancy.php`. Tests: `tests/Feature/OccupancyForecastTest.php`.

## Rooms

- Each accommodation type has **Total Units** (rooms/beds/tents of that type).
  Every figure is in rooms, not guests.
- A booking takes `bookings.room_count` rooms when set, otherwise
  `ceil(guests / capacity per unit)` (`Booking::roomsTaken`).
- **Package bookings** (Visitor Rates room types, e.g. Danum Superior Deluxe)
  take rooms only once the rate room type is linked to an accommodation type
  (Accommodation Types > edit > *Package room type*). Rooms =
  `single guests + ceil(twin-share guests / 2)`, at least 1
  (`App\Services\Rates\PackageRooms`). Once linked, availability is enforced:
  a full room type refuses new bookings like any other.
- **Danum Valley** (set up 17 Dec 2026 from the team's list): Superior Deluxe
  (2 rooms), Deluxe Resthouse (7), Standard Resthouse (11), Hostel (80 beds:
  Female bed 1-40, Male bed 1-40) and Manggaris Tented Camp (20 hammocks),
  each linked to its package room type. Tambun Chalet waits for the team to
  confirm its rooms. Maliau and Imbak package room types are not linked yet.

## Statuses

| Status | Takes inventory | Counted as occupied |
|---|---|---|
| Pending | yes (held) | **no** - shown separately as "pending" |
| Confirmed | yes | yes |
| Checked in | yes | yes |
| Completed | - | yes (past stays) |
| No-show | no | no |
| Cancelled | no | no |

Staff mark Checked in / No-show on the booking page; the time is stored in
`checked_in_at` / `no_show_at`.

## Room-nights

A booking occupies the nights `[check-in, check-out)`; the check-out night is
never counted. For each type and night (`RoomNights::grid`):

- **Capacity** = Total Units.
- **Maintenance / out of service**: an availability block closes the whole
  type for its dates. A block whose reason contains "mainten" counts as
  maintenance, anything else as out of service.
- **Operational** = capacity - closed rooms.
- **Occupied** = rooms of occupying bookings, capped at operational; any excess
  is reported as **overbooked** (an alert, never hidden).
- **Available** = operational - occupied - pending.
- **Occupancy rate** = occupied / operational room-nights × 100.

Totals for a period sum room-nights first, then divide (never an average of
daily percentages).

## Comparisons

Each KPI is compared with the previous period of the same length and with the
same dates last year. A comparison is shown only when that period has
operational room-nights.

## Revenue

- **Room revenue**: total amount minus tax of occupying bookings that take
  rooms, spread evenly over their nights. Package bookings count at the full
  package price (meals, guiding and activities included), as package prices
  are not split by component.
- **ADR** = room revenue / occupied room-nights.
- **RevPAR** = room revenue / operational room-nights.
- **Projected revenue** = forecast room-nights × the average room revenue per
  room-night of the last 365 days. Shown only when the forecast is ready (below).

## Forecast (booking pickup)

For each future night the forecast is

```
forecast = confirmed rooms on the books today + expected pickup
```

**Pickup** is learned from the past 365 days of stays. For every past night and
type, and for each lead-time bucket, we measure what share of operational rooms
was booked *after* that point:

```
share = (final occupied - occupied on the books at lead L) / operational
```

Lead buckets (days ahead): 0-7, 7-14, 14-30, 30-60, 60-90, 90-180, 180+.
"On the books at lead L" is rebuilt from history: a booking counts from its
confirmation date (`confirmed_at`) until it was cancelled or marked no-show
(`cancelled_at` / `no_show_at`), so bookings that were confirmed and later
cancelled count as on the books at the time, as they were. Leads earlier than
the first booking ever made are skipped. Pending bookings are never counted.

For a night *d* days ahead, in the bucket containing *d*:

- **Expected** = mean share; **Conservative** = 25th percentile;
  **Optimistic** = 75th percentile (expected is kept between them).
- **Confidence band** = 10th to 90th percentile.
- A **season factor** scales positive pickup: that calendar month's historic
  occupancy / the average month, clamped to 0.5-1.5.
- The result never goes below confirmed rooms or above operational rooms.

**Readiness**: an estimate is made only with at least 20 room bookings
(`min_bookings`) spread over at least 90 days of history (`min_history_days`)
and 60 pickup samples in the bucket (`min_samples`). Otherwise the forecast is
the **confirmed rooms only**, and the page says so. Settings are in
`config/occupancy.php`.

Horizons: 7, 30, 90, 180, 365 days or custom dates (at most 731 nights).

## Alerts

Thresholds (Admin > Occupancy & Forecasting > Alert thresholds; stored in
`app_settings`, defaults in `config/occupancy.php`): high 80%, near full 90%,
full 100%, low 30%. Rules: near full ≥ high, full ≥ near full, low < high.
Alerts list upcoming nights that reach a threshold on confirmed or forecast
rooms, overbooked nights, and closures.

## Forecast accuracy

`occupancy:snapshot` runs daily at 01:15 and stores, per type and night for the
next 90 nights, the capacity, rooms on the books and the forecast
(`forecast_snapshots`). Once those nights have passed they are scored against
what actually happened:

- **MAE** = mean |forecast - actual| in rooms.
- **WAPE** = Σ|forecast - actual| / Σ actual × 100.

Grouped by lead time (0-7, 8-30, 31-90 days ahead) and by conservation area.
A group is scored only with at least 30 snapshots (`min_accuracy_samples`) and
some actual occupancy.

## Exports

Excel and PDF of the report table (one row per accommodation type) for the
current filter. Money columns follow the same finance rule as the page. Every
export is written to the Activity Log.
