# Working on this project

Borneo Refugia Adventure / Yayasan Sabah conservation booking platform
(Laravel, Blade, Tailwind v4, Alpine.js). Feature docs are in `docs/`.

## Commit messages: Changelog trailers (required)

Every commit is shown to admins on **Admin > System Changelog**
(`docs/system-changelog.md`), synced from git on each deploy. So every commit
message must end with trailers, **before** any `Co-Authored-By:` line:

```
Short subject line in the imperative

Optional body for developers.

Changelog: One plain-English line saying what changed, for admins (no jargon)
Changelog-Category: Bug Fix
Co-Authored-By: ...
```

- `Changelog:` is required: one line, written for admins, not developers
  ("Guests can now upload payment receipts", not "Add ReceiptStore service").
- `Changelog-Category:` only when the automatic guess from the subject would be
  wrong. One of: New Feature, Improvement, Bug Fix, Security,
  Data & Operations, Infrastructure, Tests & Docs.
- `Changelog-Audience: internal` for developer-only commits (tests, refactors,
  tooling) that admins do not need to see; they are hidden automatically.
- Trailers go together in the last paragraph, one per line, no blank lines
  between them.

## Deploying

Production is Hostinger (borneorefugia.com.my), not Render:

```
npm run build
scp -r public/build borneorefugia:domains/borneorefugia.com.my/laravel/public/
ssh borneorefugia 'sh ~/domains/borneorefugia.com.my/laravel/deploy/hostinger.sh'
```

The deploy script syncs the System Changelog itself.

## Tests

`php artisan test` (serially; paratest is not installed).
