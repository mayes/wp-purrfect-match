#!/usr/bin/env bash
# Checks the PHP that ships against the WordPress Coding Standards (ruleset.xml).
# Needs Composer; the checker goes into this folder, at the versions in composer.lock.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
composer install --working-dir="$here" --quiet --no-interaction
v="$here/vendor"
"$v/bin/phpcs" --runtime-set installed_paths "$v/wp-coding-standards/wpcs,$v/phpcsstandards/phpcsutils,$v/phpcsstandards/phpcsextra" \
	--standard="$here/ruleset.xml" --report=full -s "$@"
