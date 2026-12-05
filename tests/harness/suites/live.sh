#!/usr/bin/env bash
# Suites that need a running Cacti 1.2.x and MariaDB, started and removed by stack.sh.
#
#   live.sh install   install and enable the plugin from the tree; the tables, hooks and
#                     realms its source registers exist; cacti.log holds no error
#   live.sh render    add configs/simple.conf through the management page, render it with
#                     the poller-side rebuild CLI and with a poller run, and check the map's
#                     image, HTML and database row; cacti.log holds no error
#   live.sh upgrade   upgrade a database installed from the latest earlier release tag, with
#                     a map in it, to the tree; the plugin schema equals a fresh install's,
#                     the map survives and renders; no log error
#   live.sh pages     crawl every plugin page, view and image, the editor on a map and the
#                     Cacti pages it hooks into with no log error; then anonymous visitors
#                     and GETs of POST-only actions are refused and change nothing
#
# WEATHERMAP_GATE_PHP picks the interpreter for the web container (default 8.2, the
# oldest the plugin's CI tests); WEATHERMAP_GATE_FROM names the tag to upgrade from.
set -euo pipefail
source "$(dirname "$0")/lib.sh"
source "$(dirname "$0")/stack.sh"

live() { python3 "$GATE_DIR/suites/live.py" "$@"; }
admin_file() { printf '%s\n' "$STACK_WORK/secrets/admin"; }
PLUGIN_DIR="$WWW/plugins/weathermap"

# Cacti installed, plugin files in place and the plugin installed and enabled.
bring_up() {
	local database=$1 tag=${2:-}
	stack_database "$database"
	stack_install_cacti "$database"
	stack_plugin "$TREE" "$tag"
	stack_exec php cli/plugin_manage.php --plugin=weathermap --install --enable
}

# Fail when the part of cacti.log written since the mark holds an error.
check_log() {
	stack_log_since "$STACK_WORK/out/new.log"
	if ! live log-problems "$STACK_WORK/out/new.log" >"$STACK_WORK/out/problems.log"; then
		say "cacti.log reported problems:"
		cat "$STACK_WORK/out/problems.log" >&2
		return 1
	fi
	say "cacti.log holds no error since the mark"
}

# Schema of the plugin's own tables, one sorted line per column, index and table.
schema() {
	local tables
	tables="$(live tables)"
	stack_sql "$1" "
		SELECT CONCAT_WS('|', 'column', table_name, column_name, column_type, is_nullable, IFNULL(column_default, 'NULL'), extra)
			FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name IN ($tables)
		UNION ALL
		SELECT CONCAT_WS('|', 'index', table_name, index_name, GROUP_CONCAT(column_name ORDER BY seq_in_index), non_unique, index_type)
			FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name IN ($tables)
			GROUP BY table_name, index_name, non_unique, index_type
		UNION ALL
		SELECT CONCAT_WS('|', 'table', table_name, engine, table_collation, row_format)
			FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($tables)" | sort
}

check_registration() {
	local database=$1
	stack_sql "$database" "SHOW TABLES" >"$STACK_WORK/out/tables.tsv"
	stack_sql "$database" "SELECT hook, function, file FROM plugin_hooks WHERE name = 'weathermap' AND status = 1" >"$STACK_WORK/out/hooks.tsv"
	stack_sql "$database" "SELECT file FROM plugin_realms WHERE plugin = 'weathermap'" >"$STACK_WORK/out/realms.tsv"
	live registration --tables "$STACK_WORK/out/tables.tsv" --hooks "$STACK_WORK/out/hooks.tsv" --realms "$STACK_WORK/out/realms.tsv"
}

check_enabled() {
	local expected status
	expected="$(sed -n 's/^version *= *//p' "$TREE/INFO" | head -n 1)"
	status="$(stack_sql "$1" "SELECT CONCAT(status, '/', version) FROM plugin_config WHERE directory = 'weathermap'")"
	say "plugin_config says $status; INFO says $expected"
	[[ "$status" = "1/$expected" ]] || { say "expected 1/$expected"; return 1; }
}

# The rebuild CLI reads ../../include relative to the plugin, so it runs from there.
rebuild() {
	docker exec -i --workdir "$PLUGIN_DIR" "$STACK-web" php weathermap-cacti-rebuild.php
}

# check_rendered <database> <configfile> <since epoch>: the map has a file hash and no
# warnings, and the poller's output for that hash (the PNG, its thumbnail and the HTML)
# was written after the given time; the image is a PNG and the HTML shows it with its image map.
check_rendered() {
	local database=$1 config=$2 since=$3 row hash warncount
	row="$(stack_sql "$database" "SELECT CONCAT_WS('|', filehash, warncount) FROM weathermap_maps WHERE configfile = '$config'")"
	[[ -n "$row" ]] || { say "no weathermap_maps row for $config"; return 1; }
	IFS='|' read -r hash warncount <<<"$row"
	say "$config: file hash '$hash', $warncount warnings"
	[[ "$hash" =~ ^[0-9a-f]{20}$ ]] || { say "$config was never rendered"; return 1; }
	[[ "$warncount" = 0 ]] || { say "$config rendered with $warncount warnings"; return 1; }
	stack_exec sh -c "
		set -e
		cd '$PLUGIN_DIR/output'
		for f in '$hash.png' '$hash.thumb.png' '$hash.html'; do
			[ -s \"\$f\" ] || { echo \"output/\$f is missing or empty\" >&2; exit 1; }
			[ \"\$(stat -c %Y \"\$f\")\" -ge '$since' ] || { echo \"output/\$f is older than this run\" >&2; exit 1; }
		done
		[ \"\$(head -c 8 '$hash.png' | od -An -tx1 | tr -d ' \n')\" = 89504e470d0a1a0a ] || { echo \"output/$hash.png is not a PNG\" >&2; exit 1; }
		grep -q \"usemap='#weathermap_${hash}_imap'\" '$hash.html' && grep -q '<map name=\"weathermap_${hash}_imap\"' '$hash.html' \\
			|| { echo \"output/$hash.html does not show the map image with its image map\" >&2; exit 1; }
		echo \"output/$hash.png, .thumb.png and .html written\"
	"
}

mode=${1:-}
php="${WEATHERMAP_GATE_PHP:-8.2}"

case "$mode" in
install)
	stack_up "$php"
	stack_database cacti
	stack_install_cacti cacti
	stack_log_mark
	stack_plugin "$TREE"
	stack_exec php cli/plugin_manage.php --plugin=weathermap --install --enable
	status=0
	check_enabled cacti || status=1
	check_registration cacti || status=1
	check_log || status=1
	exit "$status"
	;;
render)
	stack_up "$php"
	bring_up cacti
	stack_serve
	stack_log_mark
	live addmap --url "$STACK_URL" --admin-file "$(admin_file)" --file simple.conf
	status=0
	[[ "$(stack_sql cacti "SELECT COUNT(*) FROM weathermap_maps WHERE configfile = 'simple.conf' AND active = 'on'")" = 1 ]] \
		|| { say "adding simple.conf did not create one active map"; status=1; }
	started="$(stack_exec date +%s)"
	say "rendering with weathermap-cacti-rebuild.php"
	rebuild || { say "the rebuild CLI failed"; status=1; }
	check_rendered cacti simple.conf "$started" || status=1
	# The poller renders maps from its poller_bottom hook.
	sleep 1
	started="$(stack_exec date +%s)"
	say "rendering from a poller run"
	stack_exec php poller.php --force >"$STACK_WORK/out/poller.log" 2>&1 || { cat "$STACK_WORK/out/poller.log" >&2; say "poller.php failed"; status=1; }
	stack_quiesce
	check_rendered cacti simple.conf "$started" || status=1
	check_log || status=1
	exit "$status"
	;;
upgrade)
	from="$(live from-tag)"
	say "upgrading from $from to the tree"
	stack_up "$php"
	status=0

	# What a fresh install of the tree leaves in the database.
	bring_up cacti_fresh
	schema cacti_fresh >"$STACK_WORK/out/fresh.schema"

	# What an install of the earlier release leaves, with a map in it.
	bring_up cacti_upgraded "$from"
	stack_serve
	live addmap --url "$STACK_URL" --admin-file "$(admin_file)" --file simple.conf || status=1
	rebuild >/dev/null || { say "the rebuild CLI of $from failed"; status=1; }
	stack_quiesce
	stack_log_mark
	stack_plugin "$TREE"
	# The plugin checks its schema when an administrator opens one of its pages
	# and when the poller runs.
	live fetch --url "$STACK_URL" --admin-file "$(admin_file)" "plugins/weathermap/weathermap-cacti-plugin-mgmt.php" || status=1
	stack_exec php poller.php --force >/dev/null 2>&1 || { say "poller.php failed after the upgrade"; status=1; }
	stack_quiesce

	check_enabled cacti_upgraded || status=1
	schema cacti_upgraded >"$STACK_WORK/out/upgraded.schema"
	if ! diff -u "$STACK_WORK/out/fresh.schema" "$STACK_WORK/out/upgraded.schema" >"$STACK_WORK/out/schema.diff"; then
		say "the upgraded schema differs from a fresh install (- fresh, + upgraded):"
		cat "$STACK_WORK/out/schema.diff" >&2
		status=1
	fi
	kept="$(stack_sql cacti_upgraded "SELECT COUNT(*) FROM weathermap_maps WHERE configfile = 'simple.conf'")"
	[[ "$kept" = 1 ]] || { say "the map added on $from did not survive the upgrade ($kept rows)"; status=1; }
	started="$(stack_exec date +%s)"
	rebuild || { say "the rebuild CLI failed after the upgrade"; status=1; }
	check_rendered cacti_upgraded simple.conf "$started" || status=1
	check_registration cacti_upgraded || status=1
	check_log || status=1
	exit "$status"
	;;
pages)
	stack_up "$php"
	bring_up cacti
	stack_serve
	live addmap --url "$STACK_URL" --admin-file "$(admin_file)" --file simple.conf
	rebuild >/dev/null
	hash="$(stack_sql cacti "SELECT filehash FROM weathermap_maps WHERE configfile = 'simple.conf'")"
	stack_log_mark
	realms="$(stack_sql cacti "SELECT file FROM plugin_realms WHERE plugin = 'weathermap'" | paste -sd, -)"
	status=0
	live pages --url "$STACK_URL" --admin-file "$(admin_file)" --realms "$realms" --hash "$hash" \
		--out "${WEATHERMAP_GATE_RESULTS:-$STACK_WORK/out}/pages-crawl.json" || status=1
	check_log || status=1
	# Last, because Cacti logs a warning for each refused GET by design.
	live refusals --url "$STACK_URL" --admin-file "$(admin_file)" || status=1
	# A refused GET must also have left the map alone.
	[[ "$(stack_sql cacti "SELECT CONCAT(COUNT(*), '/', MIN(active)) FROM weathermap_maps")" = "1/on" ]] \
		|| { say "a refused GET changed weathermap_maps"; status=1; }
	exit "$status"
	;;
*)
	die "usage: live.sh install|render|upgrade|pages"
	;;
esac
