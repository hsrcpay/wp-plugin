#!/bin/sh
# Builds build/hsrcpay (the plugin folder WordPress.org SVN receives) and dist/hsrcpay.zip (the same folder zipped,
# ready to upload in wp-admin or to submit at wordpress.org/plugins/developers/add). Production dependencies only,
# vendor namespaces prefixed, no development files. The version comes from the plugin header and is stamped into
# readme.txt's "Stable tag".
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BUILD="$ROOT/build/hsrcpay"
VERSION="$(sed -n 's/^ \* Version: *\([0-9][0-9A-Za-z.+-]*\).*$/\1/p' "$ROOT/hsrcpay.php" | head -n 1)"
[ -n "$VERSION" ] || { echo "No Version in hsrcpay.php" >&2; exit 1; }

rm -rf "$ROOT/build" "$ROOT/dist"
mkdir -p "$BUILD" "$ROOT/dist"

for path in hsrcpay.php uninstall.php readme.txt LICENSE composer.json src assets blocks bin; do
  cp -R "$ROOT/$path" "$BUILD/"
done
[ -f "$ROOT/composer.lock" ] && cp "$ROOT/composer.lock" "$BUILD/"
[ -d "$ROOT/languages" ] && cp -R "$ROOT/languages" "$BUILD/"

sed -i.bak "s/^Stable tag: .*/Stable tag: ${VERSION}/" "$BUILD/readme.txt" && rm "$BUILD/readme.txt.bak"

cd "$BUILD"
composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader
# composer.json stays next to vendor/: WordPress.org asks for it so reviewers can see where vendor/ comes from.
rm -rf bin composer.lock
find . -name '.DS_Store' -delete

cd "$ROOT/build"
zip -qr "$ROOT/dist/hsrcpay.zip" hsrcpay
echo "Built hsrcpay ${VERSION}: dist/hsrcpay.zip"
