#!/usr/bin/env bash
# Mutation testing with Infection, configured by the plugin's infection.json,
# against the same Pest harness and Cacti checkout as the unit suite.
#
# Infection's minimum score indicators (minMsi, minCoveredMsi) decide the exit
# status. The suite first checks that the source directories infection.json
# names exist, because Infection would otherwise mutate nothing.
#
# WEATHERMAP_GATE_MUTATION_FILTER names a source path for Infection to mutate alone, for a spot check.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

# Infection 0.35 needs PHP 8.3 or later, so it runs on the oldest PHP in the
# matrix that is at least 8.3.
INFECTION_VERSION="${WEATHERMAP_GATE_INFECTION:-0.35.15}"

[[ -f "$TREE/infection.json" ]] || die "this tree has no infection.json"

python3 - "$TREE/infection.json" <<'PY' || exit 1
import json, os, sys
path = sys.argv[1]
config = json.load(open(path, encoding="utf-8"))
root = os.path.dirname(path)
directories = config.get("source", {}).get("directories", [])
missing = [d for d in directories if not os.path.isdir(os.path.join(root, d))]
if not directories or missing:
    sys.exit(f"infection.json names source directories that are not in the tree: {', '.join(missing) or '(none named)'}")
print(f"infection.json mutates {', '.join(directories)}")
PY

php=""
for candidate in $(php_matrix); do
	if [[ "$(printf '%s\n8.3\n' "$candidate" | sort -V | head -n 1)" == "8.3" ]]; then
		php=$candidate
		break
	fi
done
[[ -n "$php" ]] || die "no PHP in the matrix is 8.3 or later, which Infection $INFECTION_VERSION needs"

cacti="$(cacti_tree)"
pest="$(pest_tree)"
tag="$(image coverage "$php")"

tools="$CACHE/infection-$INFECTION_VERSION-php$php"
if [[ ! -x "$tools/vendor/bin/infection" ]]; then
	say "installing Infection $INFECTION_VERSION"
	mkdir -p "$tools"
	printf '{"config":{"platform":{"php":"%s.0"},"allow-plugins":{"infection/extension-installer":false}}}\n' "$php" > "$tools/composer.json"
	docker run --rm --init --name "wmgate-composer-$$" -v "$tools:/app" -w /app "$COMPOSER_IMAGE" \
		require --no-interaction --no-progress --prefer-dist --ignore-platform-req=ext-* "infection/infection:$INFECTION_VERSION" >&2 \
		|| die "could not install Infection"
fi

docker run --rm --init --name "wmgate-mutation-$$" \
	--user "$(id -u):$(id -g)" --env HOME=/tmp \
	--env "FILTER=${WEATHERMAP_GATE_MUTATION_FILTER:-}" \
	--volume "$cacti:/work:ro" --volume "$pest:/pest:ro" --volume "$tools:/infection:ro" --volume "$TREE:/src:ro" \
	--tmpfs /work/plugins:exec,mode=1777 \
	--workdir /work "$tag" \
	sh -c 'set -eu
		mkdir plugins/weathermap
		tar -C /src --exclude=.git --exclude=./tests/Browser/node_modules --exclude=./tests/harness/cache --exclude=./tests/harness/results -cf - . | tar -C plugins/weathermap -xf -
		printf %s 1.2.x > plugins/weathermap/tests/.cacti-version
		cd plugins/weathermap
		# The plugin has no vendor of its own and Cacti 1.2.x ships no PHPUnit, so
		# the copies Infection reads are pointed at the Pest harness; nothing else changes.
		sed -i "s#\.\./\.\./include/vendor/phpunit/phpunit/phpunit\.xsd#../../../pest/vendor/phpunit/phpunit/phpunit.xsd#" phpunit.xml
		php -r '"'"'$c = json_decode(file_get_contents("infection.json"), true); $c["phpUnit"]["customPath"] = "/pest/vendor/bin/pest"; file_put_contents("/tmp/infection.json", json_encode($c));'"'"'
		cp /tmp/infection.json infection.gate.json
		php -d pcov.enabled=1 -d pcov.directory=/ /infection/vendor/bin/infection \
			--configuration=infection.gate.json --test-framework=phpunit --threads=max --no-progress $FILTER'
