#!/bin/sh
# Update the Hostinger production site to the latest commit on main.
#
# Run ON THE SERVER, from anywhere:
#     sh ~/domains/borneorefugia.com.my/laravel/deploy/hostinger.sh
#
# Compiled CSS/JS (public/build) is not in git. Build it on your PC first and
# upload it:
#     npm run build
#     scp -r public/build borneorefugia:domains/borneorefugia.com.my/laravel/public/
#
# Why the .htaccess dance: this Hostinger plan has no PHP version selector, and
# the server default (8.3) is too old for composer.lock (needs 8.4+). The site
# is switched to 8.4 by a handler line added to public/.htaccess on the server
# only, which git is told to ignore (skip-worktree). Before pulling we restore
# the committed file so the pull applies cleanly, then add the line back.
set -eu

cd "$(dirname "$0")/.."

PHP=/opt/alt/php84/usr/bin/php
HANDLER='AddHandler application/x-httpd-alt-php84___lsphp .php'

$PHP artisan down --retry=15 || true
# Always bring the site back up, even if a step below fails.
trap '$PHP artisan up' EXIT

git update-index --no-skip-worktree public/.htaccess
git checkout -- public/.htaccess
git pull --ff-only origin main

{
    printf '# Hostinger: run this site on PHP 8.4 (added by deploy/hostinger.sh)\n%s\n\n' "$HANDLER"
    cat public/.htaccess
} > public/.htaccess.tmp
mv public/.htaccess.tmp public/.htaccess
git update-index --skip-worktree public/.htaccess

$PHP /usr/local/bin/composer install --no-dev --optimize-autoloader --no-interaction
$PHP artisan migrate --force
$PHP artisan optimize

echo "Deployed $(git log -1 --oneline)"
