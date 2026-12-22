#!/usr/bin/env bash
# Builds the files a server needs into <folder>: public_html (the web root) and inapro-app next to it.
# Only code: no .env and no database. Used by package-demo.sh and by the deploy workflow.
set -euo pipefail
mkdir -p "${1:?usage: build.sh <folder>}"
build=$(cd "$1" && pwd)
cd "$(dirname "$0")/.."

app="$build/inapro-app"
mkdir -p "$app"

# Only files git knows about (tracked or new, never ignored ones such as a local .env)
git ls-files -co --exclude-standard . | grep -vE '^(tests|scripts|phpunit\.xml)' | tar cf - -T - | tar xf - -C "$app"
(cd "$app" && composer install --no-dev --optimize-autoloader --no-interaction --quiet)

# Hostinger serves public_html, so the app itself sits next to it, out of reach of the web
mv "$app/public" "$build/public_html"
sed -i -e "s#__DIR__.'/../#__DIR__.'/../inapro-app/#g" -e 's#^\$app->handleRequest#$app->usePublicPath(__DIR__);\n\n$app->handleRequest#' "$build/public_html/index.php"
grep -q usePublicPath "$build/public_html/index.php"
