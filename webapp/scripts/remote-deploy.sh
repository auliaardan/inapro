#!/usr/bin/env bash
# Runs on the server. Puts the release uploaded to <site>/inapro-deploy/new live.
# The .env, the database and storage/ (uploads, sessions, logs) are never replaced by a deploy.
# usage: remote-deploy.sh <site folder> [reset]
#   reset: also wipe the DEMO, with a new APP_KEY; the demo password is read from standard input.
set -euo pipefail
site=${1:?site folder missing}
mode=${2:-}
app="$site/inapro-app"
work="$site/inapro-deploy"
db="$app/database/database.sqlite"
umask 077

fail() { echo "ERROR: $*" >&2; exit 1; }

[ -f "$app/.env" ] || fail "$app/.env not found. Install the site once from the demo zip first."
[ -f "$work/new/inapro-app/vendor/autoload.php" ] || fail "The uploaded release is incomplete."
[ -f "$work/new/public_html/index.php" ] || fail "The uploaded release is incomplete."

# Hostinger's command line PHP can be older than the PHP of the website
php=
for candidate in /opt/alt/php8[3-9]/usr/bin/php "$(command -v php || true)"; do
    if [ -x "$candidate" ] && "$candidate" -r 'exit(PHP_VERSION_ID >= 80300 && extension_loaded("pdo") ? 0 : 1);'; then
        php=$candidate
        break
    fi
done
[ -n "$php" ] || fail "PHP 8.3 or newer was not found on the server."

setting() { sed -n "s/^$1=//p" "$app/.env" | tail -n 1 | tr -d "\"'\r"; }
artisan() { (cd "$app" && "$php" artisan "$@"); }

password=
if [ "$mode" = reset ]; then
    if [ "$(setting DEMO_MODE)" != true ] || [ "$(setting DB_CONNECTION)" != sqlite ]; then
        fail "Reset refused: this site is not a demo."
    fi
    IFS= read -r password || true
    [ "${#password}" -ge 12 ] || fail "Reset needs the DEMO_PASSWORD secret, at least 12 characters."
elif [ -n "$mode" ]; then
    fail "Unknown option: $mode"
fi

data=(--exclude=/.env --exclude=/storage/ --exclude='/database/*.sqlite*')
sqlite=no
if [ "$(setting DB_CONNECTION)" = sqlite ] && [ -f "$db" ]; then sqlite=yes; fi

# If anything below fails, or the connection drops, put the previous code and database back
undo() {
    trap - EXIT
    trap '' HUP PIPE
    set +e
    echo "Deploy failed: restoring the previous version." >&2
    rsync -a --delete "${data[@]}" "$work/previous/inapro-app/" "$app/"
    rsync -a "$work/previous/public_html/" "$site/public_html/"
    cp -p "$work/previous/env" "$app/.env"
    if [ "$sqlite" = yes ]; then
        rm -f "$db-wal" "$db-shm" "$db-journal"
        cp -p "$work/previous/database.sqlite" "$db"
    fi
    artisan view:clear
    artisan up
    exit 1
}

mkdir -p "$work/previous"
rsync -a --delete "${data[@]}" "$app/" "$work/previous/inapro-app/"
rsync -a --delete "$site/public_html/" "$work/previous/public_html/" --exclude='*.zip'
cp -p "$app/.env" "$work/previous/env"

trap undo EXIT
artisan down --retry=15
if [ "$sqlite" = yes ]; then cp -p "$db" "$work/previous/database.sqlite"; fi

# Keep the permissions Hostinger gave the two folders themselves
chmod --reference="$app" "$work/new/inapro-app"
chmod --reference="$site/public_html" "$work/new/public_html"
rsync -a --delete "${data[@]}" "$work/new/inapro-app/" "$app/"
rsync -a "$work/new/public_html/" "$site/public_html/"
artisan view:clear

if [ "$mode" = reset ]; then
    artisan key:generate --force
    DEMO_PASSWORD="$password" artisan migrate:fresh --seed --force --quiet
    rm -rf "$app/storage/app/private/patients"
    find "$app/storage/framework/sessions" -type f ! -name .gitignore -delete
    echo "The demo was reset."
else
    artisan migrate --force
fi

# The demo zip holds a key and a database, so it must not stay where visitors can download it
rm -f "$site/public_html/inapro-demo.zip"
artisan up
trap - EXIT
# The backup of a reset demo would keep the old key around
if [ "$mode" = reset ]; then rm -rf "$work/previous"; fi
rm -rf "$work/new"
echo "Deployed."
