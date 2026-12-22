#!/usr/bin/env bash
# Builds dist/inapro-demo.zip: a ready-to-upload demo with fictional patients in a SQLite file.
# The zip holds an encryption key and the demo password, so it is never committed.
set -euo pipefail
cd "$(dirname "$0")/.."

build=$(mktemp -d)
trap 'rm -rf "$build"' EXIT
app="$build/inapro-app"
mkdir -p "$app" dist

# Only files git knows about (tracked or new, never ignored ones such as a local .env)
git ls-files -co --exclude-standard . | grep -vE '^(tests|scripts|phpunit\.xml)' | tar cf - -T - | tar xf - -C "$app"
(cd "$app" && composer install --no-dev --optimize-autoloader --no-interaction --quiet)

password=${DEMO_PASSWORD:-$(LC_ALL=C tr -dc 'a-hjkmnp-z2-9' </dev/urandom | head -c 14 || true)}
sed -e 's/^DEMO_MODE=.*/DEMO_MODE=true/' -e 's/^REQUIRE_2FA=.*/REQUIRE_2FA=false/' \
    -e 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/' -e '/^DB_[HPDUP][A-Z]*=/d' -e '/^APP_URL=/d' "$app/.env.example" \
    | sed -e '/^$/N;/^\n$/D' > "$app/.env"
touch "$app/database/database.sqlite"
(cd "$app" && php artisan key:generate --force --quiet && DEMO_PASSWORD="$password" php artisan migrate --seed --force --quiet)
rm -f "$app"/storage/logs/*.log "$app"/storage/framework/views/*.php

# Hostinger serves public_html, so the app itself sits next to it, out of reach of the web
mv "$app/public" "$build/public_html"
sed -i -e "s#__DIR__.'/../#__DIR__.'/../inapro-app/#g" -e 's#^\$app->handleRequest#$app->usePublicPath(__DIR__);\n\n$app->handleRequest#' "$build/public_html/index.php"
grep -q usePublicPath "$build/public_html/index.php"

chmod -R u=rwX,go=rX "$build"
chmod 600 "$app/.env" "$app/database/database.sqlite"
rm -f dist/inapro-demo.zip
(cd "$build" && zip -qry - public_html inapro-app) > dist/inapro-demo.zip
echo "dist/inapro-demo.zip ($(du -h dist/inapro-demo.zip | cut -f1))"
echo "Sign in: admin@demo.test, clinician@demo.test, researcher@demo.test"
echo "Password: $password"
