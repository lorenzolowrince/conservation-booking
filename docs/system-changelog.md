# System Changelog

**Admin > System Changelog** lists every change made to the system: each git
commit (added automatically on every deploy) and changes done outside the code
that staff enter by hand (server settings, mailboxes, content).

## The page

- **Tiles:** changes today, this week (Monday to Sunday), this month, this
  year and all time. Hidden entries are never counted.
- **Filters:** period (Day / Week / Month / Year / Date range) with a date, or
  from/to for a range (a reversed range is swapped; an invalid date falls back
  to today); search over title, summary and description; category; list by day
  or by deploy ("what went live together"); Show hidden (editors only).
  Periods are in Malaysia time.
- **Summary:** total, per category, files changed, lines added/removed, active
  days, how many deployed, how many added by hand.
- **Breakdown:** a year by month, a month by week, a week, a day or a short
  range by day, a range over 62 days by month; one column per category, a bar
  for the total, and a totals row.
- **List:** newest first, grouped by day (or deploy), 100 per page: category,
  title (the `Changelog:` summary when there is one), description, time,
  author, short commit hash (linked to GitHub when `CHANGELOG_REPO_URL` is set)
  or "Manual", lines +/−, and when it was deployed or "not yet".
- **Downloads** of the current filter: Excel (Date, Time, Category, Title,
  Description, Files, Lines added, Lines removed, Deployed, Reference) and an
  A4 PDF with the summary, breakdown and list. File name
  `System_Changelog_<from>-<to>.xlsx|pdf`.

Editors (`changelog.edit`) can edit any entry's summary, category and
description, hide it, add manual entries (date, optional time, default 09:00,
summary, category, description) and delete manual entries. Entries from git
cannot be deleted; hide them instead. Changing a category marks it as edited,
so later syncs keep it. Every add, edit, delete and download is in the audit
log (edits with before → after).

Permissions: `changelog.view` (Super Administrator, Administrator) and
`changelog.edit` (Super Administrator).

## Categories

New Feature, Improvement, Bug Fix, Security, Data & Operations,
Infrastructure, Tests & Docs. A commit's category comes from its
`Changelog-Category:` trailer, otherwise it is guessed from the subject
(`ChangelogEntry::categorize()`; first rule wins):

1. Bug Fix: starts with fix/fixes/fixed/hotfix, or mentions error, bug, 500,
   crash, broken, server error.
2. Infrastructure: docker, deploy, hosting, Hostinger, CDN, proxy, htaccess,
   PHP version.
3. Security: security, password, login, permission, throttle, captcha, CSRF,
   verification, RBAC.
4. Data & Operations: import, backfill, migration, data, storage, cron,
   schedule, cleanup, bulk, seed, backup.
5. Tests & Docs: starts with test/tests/docs/readme.
6. Improvement: clearer, better, improve, faster, easier, wording, label, tidy,
   rename, move, layout, polish, simplify, unless it also says add, new,
   create or upload.
7. Otherwise New Feature.

## Commit trailers

See `CLAUDE.md`. `Changelog:` gives the admin-facing summary;
`Changelog-Category:` overrides the guess (an unknown value is ignored);
`Changelog-Audience: internal` hides the commit. Trailer lines, and
`Co-Authored-By` / `Signed-off-by`, are removed from the description.

## How rows get there

```
php artisan changelog:export --output=storage/app/changelog-export.json
php artisan changelog:sync storage/app/changelog-export.json [--deployed] [--batch=<id>]
```

`changelog:export` runs `git log --no-merges --numstat` and writes
`[{hash, author, date, subject, body, files, insertions, deletions}]`.
`changelog:sync` upserts by commit hash and prints "N added, M updated":

- git facts (title, description, stats, author, date) are refreshed every time;
- a summary is only filled while it is blank; an edited category and the
  hidden flag are never overwritten;
- `--deployed` stamps the time and the deploy id (`--batch`) on rows that are
  new in this sync, and only when git rows already existed, so the first sync
  is a backfill of the whole history, not a deploy.

`deploy/hostinger.sh` runs both on the server after every deploy (the server
has the git history). If it fails, the deploy prints a warning and carries on.

Code: `App\Models\ChangelogEntry`, `App\Services\ChangelogReport`,
`App\Http\Controllers\Admin\ChangelogController`, `App\Exports\ChangelogExport`,
`app/Console/Commands/Changelog*Command.php`, views in
`resources/views/admin/changelog/`. Tests: `tests/Feature/ChangelogTest.php`.
Table: `changelog_entries` (not `system_updates`, which holds the deploy and
maintenance records behind System Status).
