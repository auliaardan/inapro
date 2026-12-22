#!/usr/bin/env bash
# Builds dist/inapro-demo.zip: a ready-to-upload demo with fictional patients in a SQLite file.
# The zip holds an encryption key and the demo password, so it is never committed.
set -euo pipefail
cd "$(dirname "$0")/.."

build=$(mktemp -d)
trap 'rm -rf "$build"' EXIT
app="$build/inapro-app"
mkdir -p dist
./scripts/build.sh "$build"

password=${DEMO_PASSWORD:-$(LC_ALL=C tr -dc 'a-hjkmnp-z2-9' </dev/urandom | head -c 14 || true)}
sed -e 's/^DEMO_MODE=.*/DEMO_MODE=true/' -e 's/^REQUIRE_2FA=.*/REQUIRE_2FA=false/' \
    -e 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/' -e '/^DB_[HPDUP][A-Z]*=/d' -e '/^APP_URL=/d' "$app/.env.example" \
    | sed -e '/^$/N;/^\n$/D' > "$app/.env"
touch "$app/database/database.sqlite"
(cd "$app" && php artisan key:generate --force --quiet && DEMO_PASSWORD="$password" php artisan migrate --seed --force --quiet)
rm -f "$app"/storage/logs/*.log "$app"/storage/framework/views/*.php

chmod -R u=rwX,go=rX "$build"
chmod 600 "$app/.env" "$app/database/database.sqlite"
rm -f dist/inapro-demo.zip
(cd "$build" && zip -qry - public_html inapro-app) > dist/inapro-demo.zip
echo "dist/inapro-demo.zip ($(du -h dist/inapro-demo.zip | cut -f1))"
echo "Sign in: admin@demo.test, clinician@demo.test, researcher@demo.test"
echo "Password: $password"
