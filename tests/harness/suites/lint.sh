#!/usr/bin/env bash
# php -l every PHP file in the plugin on the oldest and newest PHP its CI tests.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

status=0
for php in $(php_min) $(php_max); do
	say "php -l on PHP $php"
	# The stock interpreter image is enough: linting loads no extension.
	if ! docker run --rm --init --name "wmgate-lint-$$-${php//./}" --volume "$TREE:/src:ro" --workdir /src "php:$php-cli" \
		sh -c 'find . \( -path ./.git -o -path ./vendor -o -path ./tests/Browser/node_modules -o -path ./tests/harness/cache -o -path ./tests/harness/results \) -prune -o -type f -name "*.php" -exec sh -c "for f; do php -d display_errors=1 -l \"\$f\" || echo FAILED >> /tmp/lint.failed; done" sh {} + >/tmp/lint.out 2>&1; code=0; [ -e /tmp/lint.failed ] && code=1; checked=$(grep -c "^No syntax errors" /tmp/lint.out || true); [ "$checked" -gt 0 ] || { echo "no PHP file was linted" >&2; code=1; }; echo "$checked files without syntax errors"; grep -v "^No syntax errors" /tmp/lint.out || true; exit $code'; then
		say "syntax errors on PHP $php"
		status=1
	fi
done
exit "$status"
