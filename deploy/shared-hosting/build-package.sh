#!/usr/bin/env bash
# Builds one archive to upload to shared hosting (cPanel). Run it on YOUR OWN computer,
# from the repository folder, in Git Bash (Windows), WSL, macOS or Linux:
#
#   bash deploy/shared-hosting/build-package.sh
#
# Needs: git, Node 22 + npm, PHP 8.3 + Composer (the same PHP version as the server).
# Packs the last commit (git archive), so commit your changes first. Never includes .env.
# Result: build/utp-shared-hosting.tar.gz and its SHA-256 checksum. See docs/cpanel-deployment.md.
set -euo pipefail

ROOT=$(cd "$(dirname "$0")/../.." && pwd)
STAGE="$ROOT/build/shared-hosting"
ARCHIVE="$ROOT/build/utp-shared-hosting.tar.gz"

echo "1/5 Clean build folder"
rm -rf "$STAGE" "$ARCHIVE"
mkdir -p "$STAGE"

echo "2/5 Build the website (frontend)"
(cd "$ROOT/frontend" && npm ci --no-audit --no-fund \
  && VITE_APP_VERSION="$(git -C "$ROOT" rev-parse --short HEAD)" npm run build)

echo "3/5 Copy the backend from the last commit and install production packages"
git -C "$ROOT" archive HEAD backend | tar -x -C "$STAGE"
(cd "$STAGE/backend" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress)
rm -rf "$STAGE/backend/tests" "$STAGE/backend/phpunit.xml"

echo "4/5 Put the website into the backend"
# Assets and icons are served by Apache from public/; index.html stays outside public/
# so Laravel can fill in each page's title and link-preview tags (routes/site.php).
for item in "$ROOT/frontend/dist/"*; do
  [ "$(basename "$item")" = "index.html" ] && continue
  cp -R "$item" "$STAGE/backend/public/"
done
mkdir -p "$STAGE/backend/resources/spa"
cp "$ROOT/frontend/dist/index.html" "$STAGE/backend/resources/spa/index.html"
cp "$ROOT/deploy/shared-hosting/.htaccess" "$STAGE/backend/public/.htaccess"

echo "5/5 Pack"
tar -czf "$ARCHIVE" -C "$STAGE" backend
if command -v sha256sum >/dev/null; then (cd "$ROOT/build" && sha256sum utp-shared-hosting.tar.gz > utp-shared-hosting.tar.gz.sha256)
else (cd "$ROOT/build" && shasum -a 256 utp-shared-hosting.tar.gz > utp-shared-hosting.tar.gz.sha256); fi

echo
echo "Done: $ARCHIVE"
cat "$ROOT/build/utp-shared-hosting.tar.gz.sha256"
