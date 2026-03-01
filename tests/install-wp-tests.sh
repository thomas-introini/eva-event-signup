#!/usr/bin/env bash

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "$0")/.." && pwd)"

if [ -f "$REPO_ROOT/.env" ]; then
  set -a
  # shellcheck disable=SC1090
  . "$REPO_ROOT/.env"
  set +a
fi

DB_NAME="${1:-${WP_TEST_DB_NAME:-eva_event_wp_test}}"
DB_USER="${2:-${WP_DB_USER:-eva_event_user}}"
DB_PASS="${3:-${WP_DB_PASSWORD:-eva_event_pass}}"
DB_HOST="${4:-${WP_DB_HOST:-127.0.0.1:3308}}"
WP_VERSION="${5:-latest}"
WP_TESTS_DIR="${6:-/tmp/wordpress-tests-lib}"

if [ $# -gt 6 ]; then
  echo "Usage: $0 [db-name] [db-user] [db-pass] [db-host] [wp-version] [tests-dir]"
  echo "Default (Docker DB): $0"
  exit 1
fi
WP_CORE_DIR="${WP_CORE_DIR:-/tmp/wordpress}"

# Normalize trailing slash to avoid mv edge-cases.
WP_CORE_DIR="${WP_CORE_DIR%/}"

mkdir -p "$WP_TESTS_DIR"
mkdir -p "$WP_CORE_DIR"

download() {
  if command -v curl >/dev/null 2>&1; then
    curl -fsSL "$1" -o "$2"
  else
    wget -q -O "$2" "$1"
  fi
}

wp_tests_root_base() {
  if [ "$WP_VERSION" = "latest" ]; then
    echo "https://develop.svn.wordpress.org/trunk"
  else
    echo "https://develop.svn.wordpress.org/tags/$WP_VERSION"
  fi
}

mkdir -p "$WP_TESTS_DIR"

if [ ! -f "$WP_CORE_DIR/wp-load.php" ]; then
  echo "Downloading WordPress core into $WP_CORE_DIR"
  TMP_ZIP="/tmp/wordpress-${WP_VERSION}.zip"
  TMP_EXTRACT_DIR="/tmp/wordpress-extract-${WP_VERSION}-$$"

  if [ "$WP_VERSION" = "latest" ]; then
    download "https://wordpress.org/latest.zip" "$TMP_ZIP"
  else
    download "https://wordpress.org/wordpress-${WP_VERSION}.zip" "$TMP_ZIP"
  fi

  rm -rf "$TMP_EXTRACT_DIR"
  mkdir -p "$TMP_EXTRACT_DIR"
  unzip -q "$TMP_ZIP" -d "$TMP_EXTRACT_DIR"

  if [ ! -d "$TMP_EXTRACT_DIR/wordpress" ]; then
    echo "WordPress archive extraction failed: $TMP_EXTRACT_DIR/wordpress not found"
    exit 1
  fi

  rm -rf "$WP_CORE_DIR"
  mkdir -p "$(dirname "$WP_CORE_DIR")"
  mv "$TMP_EXTRACT_DIR/wordpress" "$WP_CORE_DIR"
  rm -rf "$TMP_EXTRACT_DIR"
fi

CONFIG_FILE="$WP_TESTS_DIR/wp-tests-config.php"
if [ ! -f "$CONFIG_FILE" ]; then
  ROOT_BASE="$(wp_tests_root_base)"
  TMP_CONFIG_SAMPLE="/tmp/wp-tests-config-sample-${WP_VERSION}.php"
  download "$ROOT_BASE/wp-tests-config-sample.php" "$TMP_CONFIG_SAMPLE"
  cp "$TMP_CONFIG_SAMPLE" "$CONFIG_FILE"
fi

sed -i.bak "s/youremptytestdbnamehere/$DB_NAME/" "$CONFIG_FILE"
sed -i.bak "s/yourusernamehere/$DB_USER/" "$CONFIG_FILE"
sed -i.bak "s/yourpasswordhere/$DB_PASS/" "$CONFIG_FILE"
sed -i.bak "s|localhost|$DB_HOST|" "$CONFIG_FILE"
sed -i.bak "s|dirname( __FILE__ ) . '/src/'|rtrim('$WP_CORE_DIR','/') . '/'|" "$CONFIG_FILE"

rm -f "$CONFIG_FILE.bak"

echo "WordPress tests installed."
echo "WP_TESTS_DIR=$WP_TESTS_DIR"
echo "WP_CORE_DIR=$WP_CORE_DIR"
