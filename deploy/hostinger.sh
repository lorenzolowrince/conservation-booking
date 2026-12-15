#!/bin/sh
# Update the Hostinger production site to the latest commit on main.
#
# Run ON THE SERVER, from anywhere:
#     sh ~/domains/borneorefugia.com.my/laravel/deploy/hostinger.sh
#     sh ~/domains/borneorefugia.com.my/laravel/deploy/hostinger.sh --maintenance   (force maintenance mode)
#
# Compiled CSS/JS (public/build) is not in git. Build it on your PC first and
# upload it:
#     npm run build
#     scp -r public/build borneorefugia:domains/borneorefugia.com.my/laravel/public/
#
# Maintenance mode (see docs/system-status.md):
#   - Only when the update changes the database (migrations) or the PHP
#     packages (composer.json/lock), or with --maintenance. A code-only change
#     is pulled and goes live without interrupting anyone.
#   - Otherwise: the update is recorded (Admin > System Status shows "System
#     Update in Progress"), public booking is paused, and the site is taken
#     down with the pre-rendered "System update in progress" page, which is
#     served without starting the application.
#   - Success: health checks pass, the site comes back and normal operation
#     is restored automatically.
#   - Failure: the update is recorded as failed and admins are emailed. If
#     the application still starts and its health checks pass, the site comes
#     back up with booking paused (visitors see a maintenance notice) until a
#     super admin verifies it on Admin > System Status, or a later update
#     succeeds. If not, the site stays fully down showing the notice.
#
# Why the .htaccess dance: this Hostinger plan has no PHP version selector, and
# the server default (8.3) is too old for composer.lock (needs 8.4+). The site
# is switched to 8.4 by a handler line added to public/.htaccess on the server
# only, which git is told to ignore (skip-worktree). Before pulling we restore
# the committed file so the pull applies cleanly, then add the line back.
# The whole script is one { ... } block, so the shell reads all of it before
# running anything: the pull below rewrites this file while it runs.
{
set -eu

cd "$(dirname "$0")/.."

PHP=/opt/alt/php84/usr/bin/php
HANDLER='AddHandler application/x-httpd-alt-php84___lsphp .php'
APP_URL=$(grep -E '^APP_URL=' .env | head -n1 | cut -d= -f2- | tr -d '"' | sed 's:/*$::')

pull() {
    git update-index --no-skip-worktree public/.htaccess
    git checkout -- public/.htaccess
    git pull --ff-only origin main

    {
        printf '# Hostinger: run this site on PHP 8.4 (added by deploy/hostinger.sh)\n%s\n\n' "$HANDLER"
        cat public/.htaccess
    } > public/.htaccess.tmp
    mv public/.htaccess.tmp public/.htaccess
    # LiteSpeed re-reads .htaccess only when its time stamp changes. The
    # checkout above (without the handler) and this rewrite can land in the
    # same second; if a request comes in between, LiteSpeed keeps the copy
    # without the handler and serves PHP 8.3 ("Composer detected issues").
    # Give the final file a later time stamp so it is always read again.
    sleep 1
    touch public/.htaccess
    git update-index --skip-worktree public/.htaccess

    # scp -r from Windows can leave public/build owner-only (700). The web
    # server then cannot read the CSS/JS and every page shows unstyled.
    if [ -d public/build ]; then
        find public/build -type d -exec chmod 755 {} +
        find public/build -type f -exec chmod 644 {} +
    fi
}

# System Changelog (docs/system-changelog.md): add the new commits, marked as
# deployed now. The git history is right here on the server, so it is exported
# and synced in place. A failure only warns: it never fails the deploy.
sync_changelog() {
    if { $PHP artisan changelog:export --output=storage/app/changelog-export.json \
        && $PHP artisan changelog:sync storage/app/changelog-export.json --deployed --batch="$(date +%Y%m%d-%H%M%S)-$(git rev-parse --short HEAD)"; } 2>&1; then
        :
    else
        echo "WARNING: the System Changelog could not be updated (the deploy itself succeeded)."
    fi
    rm -f storage/app/changelog-export.json
}

git fetch origin main
CHANGED=$(git diff --name-only HEAD origin/main)
TARGET=$(git log -1 --format='%h %s' origin/main)

if [ "${1:-}" != "--maintenance" ] && ! printf '%s\n' "$CHANGED" | grep -qE '^(database/migrations/|composer\.(json|lock)$)'; then
    # Code-only change: no maintenance mode.
    pull
    $PHP artisan optimize
    sync_changelog
    echo "Deployed $(git log -1 --oneline) (no database or package changes: no maintenance mode)"
    exit 0
fi

STEP="recording the update"
DONE=0

on_exit() {
    [ "$DONE" = 1 ] && return
    trap - EXIT INT TERM
    echo ""
    echo "UPDATE FAILED during: $STEP"
    if $PHP artisan system:update fail --note="Failed during: $STEP"; then
        $PHP artisan up >/dev/null 2>&1 || true
        if $PHP artisan system:update health && curl -fsS -o /dev/null --max-time 20 "$APP_URL/up"; then
            echo "The site is up, with booking paused and a maintenance notice shown."
            echo "Fix the problem, then re-run this script, or verify and restore on Admin > System Status."
        else
            $PHP artisan down --render=system.maintenance --retry=60 >/dev/null 2>&1 || $PHP artisan down --retry=60 || true
            echo "The application is not healthy: the site stays fully down with the maintenance notice."
            echo "Fix the problem, then re-run this script."
        fi
    else
        echo "Could not record the failure (the application or database is not working)."
        echo "The site stays fully down with the maintenance notice. Fix the problem, then re-run this script."
    fi
}
trap on_exit EXIT
trap 'exit 130' INT TERM

# --eta: minutes shown to visitors as the expected finishing time (Part 14).
$PHP artisan system:update start --eta="${DEPLOY_ETA_MINUTES:-10}" --note="Deploying $TARGET"

STEP="taking the site down"
$PHP artisan down --render=system.maintenance --retry=15

STEP="pulling the code"
pull

STEP="installing PHP packages"
$PHP /usr/local/bin/composer install --no-dev --optimize-autoloader --no-interaction

STEP="running database migrations"
$PHP artisan migrate --force

STEP="caching configuration"
$PHP artisan optimize

STEP="bringing the site back up"
$PHP artisan up

STEP="health checks"
curl -fsS -o /dev/null --max-time 20 "$APP_URL/up"
$PHP artisan system:update finish --note="Deployed $(git log -1 --format='%h %s')"

DONE=1
sync_changelog
echo "Deployed $(git log -1 --oneline). Normal operation restored."
exit 0
}
