#!/usr/bin/env bash

set -euo pipefail

if [ $# -lt 3 ]; then
  echo "Usage: $0 <db-name> <db-user> <db-pass> [db-host] [wp-version] [tests-dir]"
  exit 1
fi

DB_NAME="$1"
DB_USER="$2"
DB_PASS="$3"
DB_HOST="${4:-localhost}"
WP_VERSION="${5:-latest}"
WP_TESTS_DIR="${6:-/tmp/wordpress-tests-lib}"
WP_CORE_DIR="${WP_CORE_DIR:-/tmp/wordpress/}"

mkdir -p "$WP_TESTS_DIR"
mkdir -p "$WP_CORE_DIR"

download() {
  if command -v curl >/dev/null 2>&1; then
    curl -s "$1" > "$2"
  else
    wget -q -O "$2" "$1"
  fi
}

if [ ! -f "$WP_TESTS_DIR/includes/functions.php" ]; then
  echo "Installing WordPress test library into $WP_TESTS_DIR"
  mkdir -p "$WP_TESTS_DIR/includes"
  mkdir -p "$WP_TESTS_DIR/data"

  download "https://develop.svn.wordpress.org/tags/$WP_VERSION/tests/phpunit/includes/functions.php" "$WP_TESTS_DIR/includes/functions.php"
  download "https://develop.svn.wordpress.org/tags/$WP_VERSION/tests/phpunit/includes/bootstrap.php" "$WP_TESTS_DIR/includes/bootstrap.php"
  download "https://develop.svn.wordpress.org/tags/$WP_VERSION/tests/phpunit/includes/install.php" "$WP_TESTS_DIR/includes/install.php"
  download "https://develop.svn.wordpress.org/tags/$WP_VERSION/tests/phpunit/data/test-config-sample.php" "$WP_TESTS_DIR/data/test-config-sample.php"
fi

if [ ! -f "$WP_CORE_DIR/wp-load.php" ]; then
  echo "Downloading WordPress core into $WP_CORE_DIR"
  mkdir -p "$WP_CORE_DIR"
  TMP_ZIP="/tmp/wordpress-${WP_VERSION}.zip"
  if [ "$WP_VERSION" = "latest" ]; then
    download "https://wordpress.org/latest.zip" "$TMP_ZIP"
  else
    download "https://wordpress.org/wordpress-${WP_VERSION}.zip" "$TMP_ZIP"
  fi
  unzip -q "$TMP_ZIP" -d /tmp
  rm -rf "$WP_CORE_DIR"
  mv /tmp/wordpress "$WP_CORE_DIR"
fi

CONFIG_FILE="$WP_TESTS_DIR/wp-tests-config.php"
if [ ! -f "$CONFIG_FILE" ]; then
  cp "$WP_TESTS_DIR/data/test-config-sample.php" "$CONFIG_FILE"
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
