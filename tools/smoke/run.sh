#!/usr/bin/env bash
#
# The plugin's release ZIP on a real WordPress site, in a real browser.
# For CI (.github/workflows/checks.yml): it needs wp-cli, PHP, MySQL, curl,
# Chrome and playwright-core, and it wipes the database it is given.
#
#   DB_HOST=127.0.0.1 DB_USER=root DB_PASS=root tools/smoke/run.sh <WordPress version> <new empty folder>
#
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
VERSION="$1"
SITE="$2"
wp() { command wp --path="$SITE" --allow-root "$@"; }

wp core download --version="$VERSION" --quiet
wp config create --dbname=pm_smoke --dbuser="$DB_USER" --dbpass="$DB_PASS" --dbhost="$DB_HOST" --quiet --extra-php <<'PHP'
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
PHP
wp db create --quiet
mkdir -p "$SITE/wp-content/mu-plugins"
cp "$ROOT/tools/smoke/outside.php" "$SITE/wp-content/mu-plugins/"
wp core install --url=http://127.0.0.1:8080 --title='Smoke test' --admin_user=admin --admin_password=smoke --admin_email=admin@example.test --skip-email --quiet
wp rewrite structure '/%postname%/' --quiet
unzip -q "$ROOT/dist/purrfect-match.zip" -d "$SITE/wp-content/plugins"
wp plugin activate purrfect-match
wp eval-file "$ROOT/tools/smoke/setup.php"

wp server --host=127.0.0.1 --port=8080 >"$SITE/server.log" 2>&1 &
SERVER=$!
trap 'kill "$SERVER" 2>/dev/null || true' EXIT
curl -sS --retry 20 --retry-connrefused --retry-delay 1 -o /dev/null http://127.0.0.1:8080/

FAILED=0
wp eval-file "$ROOT/tools/smoke/wordpress.php" || FAILED=1
node "$ROOT/tools/smoke/browser.mjs" || FAILED=1
wp eval-file "$ROOT/tools/smoke/after.php" || FAILED=1

# Off and on again: Pet pages still answer.
PET="$(wp post list --post_type=pm_pet --post_status=publish --field=url --posts_per_page=1)"
wp plugin deactivate purrfect-match --quiet
wp rewrite flush --quiet
wp plugin activate purrfect-match --quiet
curl -sS -o /dev/null http://127.0.0.1:8080/
CODE="$(curl -sS -o /dev/null -w '%{http_code}' "$PET")"
if [ "$CODE" = 200 ]; then echo 'ok    Pet pages answer after turning the plugin off and on'; else echo "FAIL  a Pet page answers $CODE after turning the plugin off and on"; FAILED=1; fi

# Uninstalling leaves nothing of the plugin's behind.
wp plugin deactivate purrfect-match --quiet
wp plugin uninstall purrfect-match --quiet
LEFT="$(wp db query "SELECT CONCAT('option ', option_name) FROM wp_options WHERE (option_name LIKE '%purrfect%' OR option_name LIKE '%pm\\_%') AND option_name NOT LIKE 'pm\\_smoke%' UNION SELECT CONCAT('post ', ID) FROM wp_posts WHERE post_type IN ('pm_pet', 'pm_application') UNION SELECT CONCAT('meta ', meta_key) FROM wp_postmeta WHERE meta_key LIKE '\\_pm\\_%'" --skip-column-names)"
if wp cap list administrator | grep '^pm_'; then LEFT="$LEFT a capability"; fi
if wp cron event list --field=hook | grep -i purrfect; then LEFT="$LEFT a scheduled job"; fi
if [ -z "$LEFT" ]; then echo 'ok    uninstalling leaves nothing behind'; else echo "FAIL  uninstalling leaves: $LEFT" | head -20; FAILED=1; fi

# WordPress logged nothing about the plugin (and was logging).
wp eval 'error_log( "smoke test: the log works" );'
if ! grep -q 'the log works' "$SITE/wp-content/debug.log"; then echo 'FAIL  WordPress kept no log to read'; FAILED=1; elif grep -i 'purrfect' "$SITE/wp-content/debug.log" 2>/dev/null; then echo 'FAIL  WordPress logged problems in the plugin (above)'; FAILED=1; else echo 'ok    no PHP notices from the plugin'; fi

exit "$FAILED"
