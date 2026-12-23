# Website Visits

Counts visits to the public website without cookies and without keeping
personal data. Built in phases:

| Phase | Contents | Status |
|---|---|---|
| 1 | Collection: page views, visits, time on page, sources, devices; bot and staff exclusion; Privacy Notice | Live |
| 2 | Admin › Website Visits dashboard, filters, export, dashboard card | Live |
| 3 | Booking funnel and bookings by channel | Live |
| 4 | Country, nightly summaries, retention clean-up | Planned |

It cannot tell new visitors from returning ones. That would need an ID kept
on the visitor's device, and with it a consent notice. This was decided
against on 23 Dec 2026.

## How a visit is counted

1. Public pages load `public/v.js` (under 2 KB, `defer`). It is not loaded
   for anyone signed in to the admin panel, nor on admin pages (they use
   the admin layout). It sends nothing when the browser has Global Privacy
   Control or Do Not Track switched on.
2. On each page the script sends a page view to `POST /v` with
   `navigator.sendBeacon`: the page address and the referring page. When the
   page is hidden or closed, it sends how many seconds the page was visible.
3. `App\Services\Visits\Collector` checks the hit and records it:
   - **Refused:** other websites' pages or origins (403), bad JSON or
     payload (422), bodies over 4 KB (413), and over 120 hits a minute from
     one address (429).
   - **Dropped quietly (202):** bots and crawlers, automated browsers
     (`navigator.webdriver`), and admin, sign-in and profile pages
     (`config/visits.php` › `excluded_paths`).
   - **Visitor:** `sha256(today's salt | IP address | user agent)`. Neither
     the IP address nor the user agent is stored.
   - **Visit:** the same visitor with less than 30 minutes between hits. A
     visit records its entry and exit pages, page count, duration, whether
     it bounced (one page only), its channel, referrer domain, UTM source,
     medium and campaign, and device, browser and operating system.
   - **Page view:** the path only. Query strings are dropped, because they
     can hold personal data. UTM tags are read from them first. Pages whose
     address holds a booking reference are kept under the shortened path
     (`/booking/confirmation/DVCA…` becomes `/booking/confirmation`;
     `config/visits.php` › `collapsed_paths`).

## The daily salt

`site_salts` holds one random 64-character salt per **Malaysian** day
(`Asia/Kuala_Lumpur`). The first hit of a new day creates that day's salt and
deletes every older one. After that, nobody can recompute a hash from an IP
address, so visitors cannot be traced or linked across days. A visit that
runs past midnight carries on as a new visitor. This matches how Plausible
counts.

## Channels

`App\Services\Visits\SourceClassifier`: UTM tags and ad click IDs win over
the referring site.

| Channel | When |
|---|---|
| Email | `utm_medium` email or newsletter |
| Paid | `utm_medium` cpc, ppc, paid, display and similar, or a gclid / msclkid |
| Social | Facebook, Instagram, X, LinkedIn, YouTube, TikTok, WhatsApp and others, or `fbclid` |
| Search (`organic`) | Google, Bing, Yahoo, DuckDuckGo, Baidu and others |
| Referral | any other website, or an unrecognised `utm_source` |
| Direct | no referrer and no tags |

## Data

| Table | Holds |
|---|---|
| `site_salts` | today's salt only |
| `site_visits` | one row per visit (see above); `country` is filled from phase 4 |
| `site_page_views` | one row per page view: visit, path, time, seconds visible |

No cookies are set: the route runs without the session, cookie and CSRF
middleware. The site's own session and form cookies are separate, and are
described in the Privacy Notice too.

## Admin › Website Visits

Needs the **Website visits** permission (`visits.view`; `visits.export` to
download). Administrators have both and Management / Viewers have view, by
default; Staff have neither. A Super Admin can change this in Access Matrix.

- **Period:** today, yesterday, last 7 / 30 / 90 days, this month, last
  month, last 12 months, or chosen dates, in Malaysian time. Every figure is
  compared with the period of the same length just before. When the period
  runs up to now, the comparison is cut at the same point.
- **Overview:** visitors, visits, page views, pages per visit, bounce rate
  and average visit length, each with its change.
- **Visitors and page views:** a chart by hour (1–2 days), day (up to
  92 days) or month. Hours or days still to come are left blank.
- **Right now:** visitors active in the last 5 minutes and the pages they are
  on. Refreshed every 30 seconds. It is an estimate, and filters do not apply.
- **Pages:** most viewed pages with average time on page, and entry and exit
  pages.
- **Sources:** channels, referring sites and campaigns (UTM tags).
- **Audience:** devices, browsers and operating systems.
- **Filters:** select a channel, referring site, entry page, device, browser
  or operating system to see only those visits. The filters show as chips
  above the figures, and each can be removed.
- **Download:** Excel (one sheet per table) or CSV, with the period and
  filters on the page. Every download is recorded in the Audit Log.

**Definitions.** *Visitors* are different visitors each day, added up over
the period: someone who comes on three days counts three times. A *visit*
ends after 30 minutes without activity. A *bounce* is a visit with only one
page. *Time on page* only counts time the page was visible.

The **Admin dashboard** shows a "Website visits · last 7 days" bar with
visitors, page views and visits against the 7 days before, for anyone with
`visits.view`.

## Visits and bookings (phase 3)

**How a guest found the website.** When a public booking is sent,
`App\Services\Visits\Attribution` looks for today's visits from the same
browser, the same way the counter tells visitors apart (today's salt, IP
address, user agent). The most recent visit that did not come in directly
wins, so someone who found us on Google and came back later by typing the
address is credited to Google. Only three things are copied onto the
booking:

| Column | Example |
|---|---|
| `bookings.visit_channel` | organic, social, email… (as in Channels) |
| `bookings.visit_referrer` | google.com |
| `bookings.visit_campaign` | `utm_campaign`, or `utm_source` when there is no campaign |

The booking is **never linked to the visit record**, so the pages a named
guest viewed stay anonymous. Nothing is recorded when the visit was not
counted (Global Privacy Control, Do Not Track, staff, or before counting
began); those bookings show as "Not known". It never stops a booking: any
error is only logged.

**Where it shows:**
- **Booking page** (Admin › Bookings › a booking): "Found the website via
  Search (google.com) · campaign june-promo" under Source.
- **Website Visits › From visit to booking request:** visits in the period
  that reached each step: visited the website; looked at a destination or
  area (`/destinations/…`, `/areas/…`); opened the booking form
  (`/booking/create`); sent a booking request (`/booking/confirmation`).
  The page's filters apply.
- **Website Visits › Booking requests by channel:** public bookings made in
  the period by channel, with how many were confirmed or cancelled, and
  requests per 100 visits of that channel. Only the conservation areas whose
  bookings the user may see; not shown without `bookings.view`. Only the
  Channel filter applies. Also in the download.
- **Reports & Analytics › Website bookings by channel:** the same by stay
  dates, with the report's filters and areas, and booking value where the
  user may see financial figures. Also in the report's downloads.

The Privacy Notice says that a booking keeps how the guest found the website.

## Settings

`config/visits.php`. Set `VISITS_ENABLED=false` in `.env` to stop counting:
the script is not loaded and `POST /v` answers 503.

## Checking it

```
php artisan tinker --execute="echo App\Models\SiteVisit::where('started_at', '>=', today())->count();"
```

## Files

| Piece | File |
|---|---|
| Script | `public/v.js` |
| Endpoint | `app/Http/Controllers/VisitCollectController.php`, route `visits.collect` |
| Recording | `app/Services/Visits/Collector.php`, `DailySalt.php` |
| Classification | `app/Services/Visits/SourceClassifier.php`, `UserAgent.php` (from the removed analytics module) |
| Models | `app/Models/SiteVisit.php`, `SitePageView.php` |
| Script tag | `resources/views/layouts/app.blade.php` |
| Dashboard | `app/Http/Controllers/Admin/VisitController.php`, `app/Services/Visits/Report.php`, `Period.php`, `resources/views/admin/visits/` |
| Permission | `visits` in `app/Support/Access/Catalogue.php`, added by migration `2026_12_23_100002_add_visits_permissions` |
| Privacy Notice | `resources/views/privacy.blade.php`, "Website visit statistics and cookies" |
| Booking source | `app/Services/Visits/Attribution.php` (called from `BookingController@store`), migration `2026_12_23_100003_add_visit_source_to_bookings_table`, `Metrics::byWebsiteChannel()` |
| Tests | `tests/Feature/WebsiteVisitsTest.php`, `WebsiteVisitsDashboardTest.php`, `WebsiteVisitsBookingsTest.php` |
