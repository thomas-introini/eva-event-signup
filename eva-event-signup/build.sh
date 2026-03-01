#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")" && pwd)"
cd "$ROOT_DIR"

PLUGIN_FILE="eva-event-signup.php"
VERSION="$(php -r '$data = @file_get_contents("eva-event-signup.php"); if ($data && preg_match("/^\\s*\\*\\s*Version:\\s*(.+)$/mi", $data, $m)) { echo trim($m[1]); }')"

if [ -z "$VERSION" ] && [ -f "package.json" ]; then
  VERSION="$(php -r '$json = @file_get_contents("package.json"); $data = $json ? json_decode($json, true) : null; if (is_array($data) && !empty($data["version"])) { echo $data["version"]; }')"
fi

if [ -z "$VERSION" ]; then
  VERSION="0.0.0"
fi

SAFE_VERSION="$(printf '%s' "$VERSION" | tr ' ' '-' | tr -cd '[:alnum:]._-')"

if [ ! -d "node_modules" ]; then
  npm install
fi

npm run build

ZIP_FILE="eva-event-signup-${SAFE_VERSION}.zip"
rm -f "$ZIP_FILE"

STAGING_DIR="$(mktemp -d)"
PACKAGE_DIR="$STAGING_DIR/eva-event-signup"
mkdir -p "$PACKAGE_DIR"

rsync -a ./ "$PACKAGE_DIR/" \
  --exclude=".DS_Store" \
  --exclude="node_modules" \
  --exclude="vendor" \
  --exclude="assets/src" \
  --exclude="tests" \
  --exclude="phpunit.xml" \
  --exclude="phpunit.xml.dist" \
  --exclude="composer.json" \
  --exclude="composer.lock" \
  --exclude="package.json" \
  --exclude="build.sh" \
  --exclude=".phpunit.result.cache" \
  --exclude="*.zip" \
  --exclude="package-lock.json" \
  --exclude=".git" \
  --exclude=".gitignore"

(
  cd "$STAGING_DIR"
  zip -r "$ROOT_DIR/$ZIP_FILE" "eva-event-signup"
)

rm -rf "$STAGING_DIR"

echo "Created $ZIP_FILE"
