#!/usr/bin/env bash
# Builds dist-release/darja-rihla-shield-<version>.zip with the folder darja-rihla-shield/ inside.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VERSION="$(grep -m1 "define( 'DARJA_RIHLA_SHIELD_VERSION'" "$ROOT/darja-rihla-shield.php" | sed -E "s/.*'([0-9.]+)'.*/\1/")"
OUT="$ROOT/dist-release"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

for f in $(find "$ROOT" -name '*.php' -not -path "$ROOT/dist-release/*" -not -path "$ROOT/.git/*"); do
	php -l "$f" > /dev/null
done

mkdir -p "$STAGE/darja-rihla-shield" "$OUT"
cd "$ROOT"
tar --exclude=.git --exclude=dist-release --exclude=bin --exclude=assets/screenshots \
	--exclude=.gitignore --exclude=.gitattributes --exclude=tests --exclude=.github \
	-cf - . | tar -xf - -C "$STAGE/darja-rihla-shield"

rm -f "$OUT/darja-rihla-shield-$VERSION.zip"
( cd "$STAGE" && zip -qr -X "$OUT/darja-rihla-shield-$VERSION.zip" darja-rihla-shield )
( cd "$OUT" && sha256sum "darja-rihla-shield-$VERSION.zip" > "darja-rihla-shield-$VERSION.zip.sha256" )
echo "Built $OUT/darja-rihla-shield-$VERSION.zip"
