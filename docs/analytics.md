# Website analytics

A self-contained, multi-website analytics module (`app/Analytics`, tables
`analytics_*`). Any website, in any framework, installs one script tag with
its own tracking ID; this site is Website #1. Built in phases; this file
grows with each one.

| Phase | Scope | Status |
|---|---|---|
| 1 | Tables, tracking script, receiving endpoint, bot filtering, country lookup, consent notice on this site | Live |
| 2 | Admin › Websites: register sites, tracking IDs, allowed domains, install check, user assignments | Live |
| 3 | Dashboard per website: overview, visitors, countries + map, pages, devices, sources, live view | Live |
| 4 | Public visitor counter | Planned |
| 5 | Combined dashboard across websites, comparison | Planned |
| 6 | Conversions: goals, events, funnels | Planned |
| 7 | Retention, forecasting (labelled as estimates), unusual-traffic alerts, page speed | Planned |
| 8 | CSV / Excel / PDF reports, scheduled report emails | Planned |
| 9 | Security, privacy and performance pass; data retention clean-up job | Planned |
| 10 | Install guides for Laravel, PHP, HTML, WordPress, React, Vue, Next.js | Planned |

## Admin › Websites & Analytics (phase 2)

`App\Analytics\Http\Admin\WebsiteController`, views in
`resources/views/admin/analytics/websites/`, routes in `routes/analytics.php`.

- **List:** the websites the person may see, with tracking ID, status
  (Receiving data / Nothing for N days / Waiting for first visit / Paused /
  Archived), page views in the last 7 days and the last visit received.
- **Register / Settings:** name, address, description, category, owner,
  optional logo (PNG/JPG/WebP, 1 MB, public disk `analytics/logos`), allowed
  domains (the address's own domain is always added), time zone, how long
  detailed records are kept (1–60 months, stored in `settings.retention_months`)
  and visitor consent (`settings.consent`: ask / granted / none, which sets
  `data-consent` in the snippet). A new website gets a tracking ID at once.
- **Website page:** last-7-day counts (page views, visits, bots filtered),
  the snippet with a Copy button and where to paste it, **Check
  installation**, the 10 latest page views, details, who can see it, and
  regenerate / archive / restore / delete.
- **Check installation** (`InstallChecker`) opens the website's address and
  looks for the script with this tracking ID. It refuses private-network
  addresses (also after redirects) and connects to the address it checked.
  Limited to 10 checks a minute. Pages built by JavaScript need the
  `data-debug` console check instead.
- **Pause** stops counting (the endpoint answers 404); **Regenerate** makes
  a new tracking ID and the old one stops working at once (this site switches
  automatically). **Archive** stops tracking and hides the website, keeping
  its data; **Delete** (archived websites only, typing the name to confirm)
  removes the website and all its data. This site can be paused but not
  archived or deleted. Everything is written to the audit log.

### Who sees what

Permission module **Website analytics** (`analytics.*`, not tied to
conservation areas) plus a per-website assignment
(`analytics_website_user`, role `admin` or `viewer`), checked by
`App\Analytics\Access\WebsiteAccess` through the gates
`analytics-website.register | view | edit | export | access | archive`
(`AnalyticsServiceProvider`) on every route, and by
`WebsiteAccess::websites()` on every list.

| Who | Sees | Can |
|---|---|---|
| Super Admin, or anyone with **Create** (central administrator) | Every website | Register websites; change any website's settings (with Edit); decide who sees each website (with Edit); archive and delete (with Delete) |
| Website administrator (assignment `admin`, role has **Edit**) | Websites assigned to them | Change settings, pause, regenerate the ID, check installation. Not the owner, access, archive or delete |
| Analytics viewer (assignment `viewer`, or a role without Edit) | Websites assigned to them | Look only |

An assignment does nothing without the role's **View** permission (Staff
have none by default), and the permission shows nothing without an
assignment. Role defaults: Administrator view / edit / export; Management /
Viewer view; Staff none. Any other website answers 403, whatever its ID.

## Dashboard per website (phase 3)

`App\Analytics\Http\Admin\DashboardController`, `App\Analytics\Reports\`
(`Period`, `Report`, `Places`), views in
`resources/views/admin/analytics/dashboard/`. Route
`admin/websites/{website}/analytics/{tab?}` (gate `analytics-website.view`)
plus `admin/websites/{website}/live.json` for the Live tab (30 a minute).
Opened from the website list ("Analytics") or a website's page.

- **Tabs:** Overview, Visitors, Countries, Pages, Devices, Traffic sources,
  Live. A website switcher lists only the websites the person may see.
- **Dates:** today, yesterday, last 7 / 30 / 90 days, this month, last month,
  last 12 months, or chosen dates (up to about 3 years), in the website's
  own time zone. Every figure is compared with the same length of time just
  before; when the range runs up to now, the comparison stops at the same
  point (today until 12:00 is compared with yesterday until 12:00). The
  trend is split by hour (1–2 days), day (up to 92 days) or month; hours
  and days still to come are gaps, not zeros.
- **Filters:** country, device, browser, operating system and traffic
  source (`?country=MY` etc., only known values accepted). Selecting a row
  in the country, device or source tables applies it; a country filter adds
  that country's trend to the Countries tab.
- **Definitions:** visits are sessions that *started* in the range; visitors
  are distinct visitor IDs among them (without consent the ID changes daily,
  so over several days one person can count more than once, which the
  dashboard says); page views are pages opened in the range; bounce is a
  visit with one page view and nothing else; new visitors had their first
  visit in the range, the rest are returning; time on page averages only
  the views where it was measured; exit rate is exits out of all views of
  the page. "Where visitors go next" counts moves between two different
  pages within a visit (SQL `LAG`, MariaDB 10.2+ / SQLite 3.25+).
- **Live:** visits with activity in the last 5 minutes, page views per
  minute over 30 minutes, and the pages open now. The page asks the server
  every 15 seconds while it is visible (no WebSockets). Filters do not apply.
- **Map and flags:** `public/analytics/world-map.svg` (based on SVG Maps:
  World by Victor Cazanave, CC BY 4.0, simplified to about 220 KB, 84 KB
  compressed, loaded only on the Countries tab) and
  `public/analytics/flags/*.svg` (flag-icons, MIT). Credits are under the
  map and in `public/analytics/README.txt`. One shade of green in up to
  five steps; the table under the map has every figure.
- **Speed:** every query starts from `website_id` and a time index, read
  straight from the visit tables. Fine for this site's traffic; daily
  summary tables come with the performance pass (phase 9). Hours and days
  use the website's UTC offset at the start of the range, so in time zones
  with daylight saving the buckets can be an hour out around the change.
  Bots filtered out are counted per UTC day.

## How it fits together

```
website page ──/a/script.js──► POST /a/event ──► Collector ──► analytics_* tables
  (any site)     (public/)       (no session,      checks site, domain,
                                  no CSRF)         rate limit, bots; finds
                                                   visitor + visit; country
```

- **Tracking layer:** `public/a/script.js` (no build step, ~3 KB gzipped) and
  `POST /a/event` (`routes/analytics.php`, loaded by
  `App\Analytics\AnalyticsServiceProvider` outside the `web` group, so no
  session, cookies or CSRF).
- **Processing:** `App\Analytics\Tracking\Collector` with `UserAgent`
  (browser / OS / device, bot detection), `SourceClassifier`,
  `PropertySanitiser` and `GeoLookup`.
- **Data:** `App\Analytics\Models\*`.

## Data model

| Table | One row per | Notes |
|---|---|---|
| `analytics_organisations` | organisation | One for now; there for SaaS later. |
| `analytics_websites` | registered website | `tracking_id` (TRK- + 12 random chars), `allowed_domains` (JSON; `*.example.com` allows subdomains), `timezone`, `is_active`, `is_own_site`, `settings` (JSON), `last_event_at` (updated at most once a minute), `archived_at`. |
| `analytics_visitors` | anonymous visitor ID per website | `visitor_hash` (HMAC, see below), `is_persistent`, `first_seen_at`, `sessions_count`. |
| `analytics_sessions` | visit | Landing / exit path, page and event counts, duration, country, continent, device, browser, OS, source type, referrer domain, UTM tags, `is_new`, `is_bounce`. |
| `analytics_page_views` | page view | Path (never the query string), title, `engaged_seconds` (time the page was visible). |
| `analytics_events` | custom event | Name, path, cleaned properties (JSON). |
| `analytics_daily_filtered` | website × day × reason | Count of refused bot hits. |

Every row carries `website_id`; all indexes lead with it (or with the
session / visitor, which belong to one website). Times are stored in UTC.

## Visitors, visits and consent

- **A visit (session)** is a run of hits from one visitor with no gap over
  30 minutes (`config/analytics.php` › `session_timeout`).
- **Visitor ID without consent:** HMAC-SHA256 (app key) of website, date,
  IP address and User-Agent. It changes every day and cannot be reversed,
  so "returning visitor" only means "again on the same day".
- **Visitor ID with consent:** the script keeps a random 24-character ID in
  `localStorage` (`_sa_vid`) and sends it; the server stores only its HMAC.
  When consent is given mid-visit, the day's visits move to the new ID so
  the visit carries on.
- **Consent** is stored in `localStorage` (`_sa_consent` = `granted` /
  `denied`). Do Not Track and Global Privacy Control always count as
  `denied`. Visits are counted either way.
- **This site:** `resources/views/partials/analytics.blade.php` adds the
  script and the "Visitor statistics" notice to the public layout. Signed-in
  staff are not tracked. The Privacy Notice explains it and has a
  "Change my choice" button (window event `analytics-consent`).

## Privacy rules (enforced in code)

- The IP address is used only for the country lookup and the daily hash; it
  is never stored. No cookies are set; no fingerprinting beyond the daily
  hash above.
- Paths are stored without query strings or fragments. UTM tags are read
  from the query string and stored in their own columns.
- Event properties (`PropertySanitiser`): at most 10; keys
  `^[A-Za-z][A-Za-z0-9_]{0,39}$`; values string (≤ 200 chars), number or
  boolean; keys like email, phone, card, password, passport, IC, address or
  name are dropped, and so are values that look like an email address or a
  long number (phone, card, IC). Dates like `2026-12-17` are kept.

## Abuse protection

- The tracking ID is **public** and grants nothing. A hit is accepted only
  if the page URL's host, and the `Origin` header when present, are in the
  website's `allowed_domains`.
- Rate limits: 120 requests per minute per IP, 6,000 per minute per website.
- Bots: User-Agent patterns (crawlers, headless browsers, Lighthouse, HTTP
  libraries), empty or very short User-Agents, and `navigator.webdriver`
  are refused quietly (202) and counted in `analytics_daily_filtered`.
- Requests over 8 KB are refused. Inactive or archived websites receive
  nothing.

## The tracking script

```html
<script defer src="https://borneorefugia.com.my/a/script.js" data-site-id="TRK-XXXXXXXXXXXX"></script>
```

| Attribute | Meaning |
|---|---|
| `data-site-id` | Required. The website's tracking ID. |
| `data-consent` | `ask` (default): keep a lasting ID only after `Analytics.consent(true)`. `granted`: the site collects consent itself and has it. `none`: never keep a lasting ID. |
| `data-spa` | `off` stops counting `history.pushState` / `replaceState` / back-forward changes as page views. |
| `data-endpoint` | Send to a different URL (default: the script's own host + `/a/event`). |
| `data-debug` | Logs each hit and the server's reply in the browser console. |

JavaScript API:

```js
Analytics.track('contact_form_submitted');
Analytics.track('purchase_completed', { category: 'subscription', amount: 120 });
Analytics.pageview();            // count a page view by hand
Analytics.consent(true);         // or false: forget the lasting ID
Analytics.consentStatus();       // 'granted' | 'denied' | null
```

Calls made before the script loads can be queued:
`window.Analytics = { q: [['track', 'signup_started']] }`.

The script sends with `navigator.sendBeacon` (falling back to
`fetch(..., {keepalive: true})`) as `text/plain`, so browsers make no CORS
preflight and page unloads are not delayed.

## Receiving endpoint

`POST /a/event`, body JSON (sent as `text/plain`; `application/json` also
works and gets a CORS preflight answer):

| Key | Kind | Meaning |
|---|---|---|
| `s` | all | Tracking ID, `TRK-` + 12 characters. |
| `k` | all | `pv` page view, `ev` custom event, `en` engagement (time visible). |
| `u` | all | Full page URL (http/https, ≤ 2,000 chars). |
| `v` | all | Lasting visitor ID (only with consent), `[a-z0-9]{16,64}`. |
| `m` | all | `1` if the device has a touch screen (tells iPads from Macs). |
| `wd` | all | `1` if the browser is automated (the hit is refused). |
| `r` | pv | Referrer URL. |
| `t` | pv | Page title (≤ 300 chars). |
| `p` | pv, en, ev | Client page-view ID `[a-z0-9]{8,16}`, ties engagement to its page view. |
| `n` | ev | Event name `^[A-Za-z0-9][A-Za-z0-9_.:\- ]{0,63}$`. |
| `d` | ev | Properties object (cleaned as above). |
| `e` | en | Seconds the page was visible (0–1,800; only ever raises the stored value). |

Replies: `202 {"ok":true,"result":"ok"}` (also `"filtered"` for bots);
`404 unknown_or_inactive_site`; `403 domain_not_allowed`;
`422 invalid_payload | invalid_url | invalid_json | invalid_event_name | invalid_engagement`;
`413 payload_too_large`; `429 rate_limited`; `503 disabled`.

## Traffic sources

`SourceClassifier`, in this order: `utm_medium` email/newsletter → **Email**;
paid mediums (cpc, ppc, paid, display…) or ad click IDs (gclid, msclkid…) →
**Paid Search**; `utm_medium=social` → **Social Media**; `utm_medium=organic`
→ **Organic Search**; then the referrer: search engines → Organic, social
networks → Social, anything else → **Referral**; with no referrer,
`utm_source` / `fbclid` decide, otherwise **Direct**. Links from the website
itself count as no referrer.

## Country lookup

DB-IP "IP to Country Lite" (CC BY 4.0), file
`storage/app/analytics/dbip-country-lite.mmdb` (not in git), read with
`maxmind-db/reader`. `php artisan analytics:geo-update` downloads it; the
scheduler runs it on the 5th of each month and daily with `--if-missing`
(log: `storage/logs/analytics.log`). Without the file, countries are
recorded as unknown. **Any page that shows country data must credit
"IP data by DB-IP" with a link to db-ip.com.**

## Settings

`config/analytics.php`: `enabled` (env `ANALYTICS_ENABLED`; off = the
endpoint answers 503 and this site drops the script), `session_timeout`,
`retention_months`, `geo`, `rate_limit`, `max_properties`, `max_payload`,
`script_version` (keep in step with `public/a/script.js`).

## Hosting notes

Works on shared hosting: one indexed lookup plus two or three small writes
per hit, inside one transaction; no queue, Redis or WebSockets needed. Past
roughly 50,000 page views a day across all websites, move to a VPS and
queue the writes.

## Tests

`tests/Feature/Analytics/DashboardTest.php` (exact figures from known
visits, comparison periods, filters, trend gaps, live view, no data or
access across websites), `tests/Feature/Analytics/WebsiteManagementTest.php` (who sees and changes
which website, registering, pausing, regenerating, archiving, deleting,
installation check), `tests/Feature/Analytics/CollectEndpointTest.php` (endpoint, isolation
between websites, consent, bots, privacy, rate limits, this site's script
and notice) and `tests/Unit/Analytics/TrackingHelpersTest.php` (browsers,
sources, property cleaning).
