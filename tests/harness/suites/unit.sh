#!/usr/bin/env bash
# The plugin's Pest suite, the way its CI runs it.
#
#   unit.sh            phpunit.xml on every PHP version in the CI matrix
#   unit.sh coverage   phpunit.xml once with pcov, then tests/bin/patch-coverage.php:
#                      every PHP line the tree adds or changes since the base
#                      (WEATHERMAP_GATE_BASE, default origin/develop) is covered
#
# Core and the plugin are mounted read-only. The plugin is copied under a
# tmpfs plugins/ directory, as Cacti would lay it out, so the run writes
# nothing into either tree and a tag can be tested without a clean checkout.
# It runs as an ordinary user, as the CI runner does.
#
# A test that fails because of a known defect is left out on the PHP versions
# where the defect shows, by the KNOWN_DEFECTS table below, and the run
# prints it with its reason. The reason starts with the issue URL once one is
# filed, or with `defect:` and the file and line until then; fixing the defect
# means deleting its row. Every other test must pass.
#
# A skip must not outlive its defect: the skipped tests are run once more on
# each PHP version, and a row whose tests now pass is reported as a stale skip
# and fails the suite until its row is deleted.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

[[ -f "$TREE/phpunit.xml" ]] || die "this tree has no phpunit.xml, so there is no unit suite to run"

mode=${1:-matrix}
cacti="$(cacti_tree)"
pest="$(pest_tree)"

# Known defects, three fields each: the oldest PHP minor the defect shows on,
# a PHPUnit filter regex naming the tests it breaks, and the reason.
# The table is empty: the Documentation example rows for #388 and the check.php row
# for #389 passed on develop, so the stale-skip check told us to delete them.
KNOWN_DEFECTS=()
# The tool tests put a row here, three fields to a row, tab separated, to try the check.
if [[ -n "${WEATHERMAP_GATE_TEST_DEFECTS:-}" ]]; then
	while IFS=$'\t' read -r from filter reason; do KNOWN_DEFECTS+=("$from" "$filter" "$reason"); done <<<"$WEATHERMAP_GATE_TEST_DEFECTS"
fi

# The exclude filter for one PHP version, after printing what it leaves out.
exclusions() {
	local php=$1 i filters=()
	for ((i = 0; i < ${#KNOWN_DEFECTS[@]}; i += 3)); do
		if [[ "$(printf '%s\n%s\n' "${KNOWN_DEFECTS[i]}" "$php" | sort -V | head -n 1)" == "${KNOWN_DEFECTS[i]}" ]]; then
			say "skipped on PHP $php: ${KNOWN_DEFECTS[i + 1]}: ${KNOWN_DEFECTS[i + 2]}"
			filters+=("(${KNOWN_DEFECTS[i + 1]})")
		fi
	done
	local IFS='|'
	printf '%s' "${filters[*]:-}"
}

# The rows that apply on one PHP version, as `filter<TAB>reason` lines.
skipped_rows() {
	local php=$1 i
	for ((i = 0; i < ${#KNOWN_DEFECTS[@]}; i += 3)); do
		if [[ "$(printf '%s\n%s\n' "${KNOWN_DEFECTS[i]}" "$php" | sort -V | head -n 1)" == "${KNOWN_DEFECTS[i]}" ]]; then
			printf '%s\t%s\n' "${KNOWN_DEFECTS[i + 1]}" "${KNOWN_DEFECTS[i + 2]}"
		fi
	done
}

# Run each skipped row's tests alone. A row whose tests pass has outlived its
# defect: say so and return 1. A filter that matches no test is only noted, since
# it proves nothing either way. Returns 0 when every skip is still needed.
stale_skips() {
	local php=$1 tag=$2 name=$3 filter reason out status=0
	while IFS=$'\t' read -r filter reason; do
		[[ -n "$filter" ]] || continue
		if out="$(pest "$tag" "$name" --env "PEST_FILTER=$filter" 2>&1)"; then
			if grep -Eq '[0-9]+ passed' <<<"$out" && ! grep -Eq '[0-9]+ (failed|skipped|incomplete|risky)' <<<"$out"; then
				say "stale skip on PHP $php: ${filter}: its tests pass now, so delete this row from KNOWN_DEFECTS: $reason"
				status=1
			elif grep -Eq '[0-9]+ (skipped|incomplete)' <<<"$out"; then
				say "note: the skipped tests for ${filter} were skipped or incomplete on PHP $php, so they prove nothing: $reason"
			else
				say "note: the skip for ${filter} matches no test on PHP $php, so it proves nothing: $reason"
			fi
		elif ! grep -Eq '[0-9]+ failed' <<<"$out"; then
			# Pest ran nothing (no image, no container): the skip could not be checked.
			say "could not check the skip for ${filter} on PHP $php: $reason"
			status=1
		fi
	done < <(skipped_rows "$php")
	return "$status"
}

# pest <image> <name> <extra docker args...> -- <extra pest args...>
pest() {
	local tag=$1 name=$2
	shift 2
	local docker_args=()
	while [[ $# -gt 0 && "$1" != "--" ]]; do docker_args+=("$1"); shift; done
	[[ $# -gt 0 ]] && shift
	docker run --rm --init --name "$name" \
		--user "$(id -u):$(id -g)" --env HOME=/tmp \
		--volume "$cacti:/work:ro" --volume "$pest:/pest:ro" --volume "$TREE:/src:ro" \
		--tmpfs /work/plugins:exec,mode=1777 \
		${docker_args[@]+"${docker_args[@]}"} \
		--workdir /work "$tag" \
		sh -c 'set -eu
			mkdir plugins/weathermap
			tar -C /src --exclude=.git --exclude=./tests/Browser/node_modules --exclude=./tests/harness/cache --exclude=./tests/harness/results -cf - . | tar -C plugins/weathermap -xf -
			# The bootstrap accepts any actual version when told the CI tracks a branch.
			printf %s 1.2.x > plugins/weathermap/tests/.cacti-version
			php "$@" /pest/vendor/bin/pest --configuration=plugins/weathermap/phpunit.xml \
				${PEST_ARGS:-} ${PEST_EXCLUDE:+"--exclude-filter=$PEST_EXCLUDE"} ${PEST_FILTER:+"--filter=$PEST_FILTER"}' sh "$@"
}

case "$mode" in
matrix)
	status=0
	for php in $(php_matrix); do
		tag="$(image unit "$php")"
		say "Pest on PHP $php (Cacti $(cat "$cacti/include/cacti_version"))"
		if ! pest "$tag" "wmgate-unit-$$-${php//./}" --env "PEST_EXCLUDE=$(exclusions "$php")"; then
			say "Pest failed on PHP $php"
			status=1
		fi
		stale_skips "$php" "$tag" "wmgate-skip-$$-${php//./}" || status=1
	done
	exit "$status"
	;;
coverage)
	base="${WEATHERMAP_GATE_BASE:-origin/develop}"
	git -C "$TREE" rev-parse --verify --quiet "$base^{commit}" >/dev/null || die "base $base is not a commit in $TREE"
	since="$(git -C "$TREE" merge-base "$base" HEAD)" || die "no merge base between $base and HEAD"
	work="$(mktemp -d "${TMPDIR:-/tmp}/wmgate-coverage.XXXXXX")"
	trap 'rm -rf "$work"' EXIT
	php="$(php_min)"
	tag="$(image coverage "$php")"
	say "Pest with pcov on PHP $php; changed lines since $(git -C "$TREE" rev-parse --short "$since") ($base)"
	pest "$tag" "wmgate-coverage-$$" --volume "$work:/out" --env PEST_ARGS="--coverage-clover=/out/clover.xml" \
		--env "PEST_EXCLUDE=$(exclusions "$php")" -- \
		-d pcov.enabled=1 -d pcov.directory=/ || die "Pest failed under coverage"
	# patch-coverage.php diffs with git, so it runs in a clone of the commit under test.
	git clone --quiet --no-checkout "$TREE" "$work/repo"
	git -C "$work/repo" checkout --quiet "$(git -C "$TREE" rev-parse HEAD)"
	docker run --rm --init --name "wmgate-patch-$$" --user "$(id -u):$(id -g)" --env HOME=/tmp \
		--volume "$work:/out" --workdir /out/repo "$tag" \
		sh -c 'git config --global --add safe.directory /out/repo && php tests/bin/patch-coverage.php /out/clover.xml "$1" 100' sh "$since"
	;;
*)
	die "usage: unit.sh [matrix|coverage]"
	;;
esac
