#!/usr/bin/env bash
# Translation checks.
#
#   i18n.sh pot      the committed template holds exactly the strings the plugin's
#                    own locales/build_gettext.sh extracts from the source
#   i18n.sh parity   every translation keeps the specifiers of its source string
#   i18n.sh sprintf  every format string in the template and the catalogs runs through
#                    sprintf() on the oldest and newest supported PHP
set -euo pipefail
source "$(dirname "$0")/lib.sh"

work="$(mktemp -d "${TMPDIR:-/tmp}/wmgate-i18n.XXXXXX")"
trap 'rm -rf "$work"' EXIT

case "${1:-}" in
pot)
	[[ -f "$TREE/locales/build_gettext.sh" ]] || die "this tree has no locales/build_gettext.sh"
	# The plugin's own script, with its own xgettext keywords and flags, run on a
	# copy of the tree so its rewrite of the template and catalogs stays in the container.
	tag="$(image unit "$(php_min)")"
	docker run --rm --init --name "wmgate-pot-$$" --user "$(id -u):$(id -g)" --env HOME=/tmp \
		--volume "$TREE:/src:ro" --volume "$work:/out" --tmpfs /work:exec,mode=1777 --workdir /work "$tag" sh -c '
		set -eu
		mkdir tree
		tar -C /src --exclude=.git --exclude=./tests/Browser/node_modules --exclude=./tests/harness/cache --exclude=./tests/harness/results -cf - . | tar -C tree -xf -
		# The script exits 0 even when xgettext fails, so the committed template is
		# removed first: only a template the script wrote can reach the comparison.
		rm -f tree/locales/po/cacti.pot
		sh tree/locales/build_gettext.sh >/out/build_gettext.log 2>&1 || { cat /out/build_gettext.log >&2; exit 1; }
		[ -s tree/locales/po/cacti.pot ] || { cat /out/build_gettext.log >&2; echo "build_gettext.sh wrote no template" >&2; exit 1; }
		cp tree/locales/po/cacti.pot /out/regenerated.pot'
	python3 "$GATE_DIR/suites/i18n.py" compare-pot "$work/regenerated.pot" "$TREE/locales/po/cacti.pot"
	;;
parity)
	python3 "$GATE_DIR/suites/i18n.py" parity
	;;
sprintf)
	python3 "$GATE_DIR/suites/i18n.py" formats "$work/formats.json"
	status=0
	for php in $(php_min) $(php_max); do
		docker run --rm --init --name "wmgate-sprintf-$$-${php//./}" --user "$(id -u):$(id -g)" \
			--volume "$GATE_DIR/suites/sprintf-formats.php:/check.php:ro" --volume "$work:/data:ro" "php:$php-cli" \
			php /check.php /data/formats.json || status=1
	done
	exit "$status"
	;;
*)
	die "usage: i18n.sh pot|parity|sprintf"
	;;
esac
