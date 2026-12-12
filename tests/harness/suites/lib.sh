# Shared helpers for the release gate suites. Source this file; do not run it.
#
# Everything that runs PHP, Node, MariaDB or gettext runs in a container named
# wmgate-*-<pid>. Nothing is installed on the machine running the gate, and a
# suite removes only the containers, networks and volumes it created itself.

GATE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REPO_DIR="$(cd "$GATE_DIR/../.." && pwd)"
# The plugin under test: the repository by default, a worktree of a tag when
# the gate was started with --tree.
TREE="${WEATHERMAP_GATE_TREE:-$REPO_DIR}"
CACHE="${WEATHERMAP_GATE_CACHE:-$GATE_DIR/cache}"
# Core's helper revision, the same one the plugin's own CI checks out for Pest.
PEST_REF="${WEATHERMAP_GATE_PEST_REF:-f3ff777992875740e4665fedfe2eff8335f5b894}"
COMPOSER_IMAGE='composer:2@sha256:4d71c3c2109c61d5415544264b59ad4087e4c5b7244481723664138fd36d5040'
CACTI_REF="${WEATHERMAP_GATE_CACTI_REF:-1.2.x}"
CACTI_REPO="${WEATHERMAP_GATE_CACTI_REPO:-https://github.com/Cacti/cacti.git}"
# The Cacti commit every suite runs against, so a verdict is for one plugin commit
# and one core commit. Move it by editing tests/harness/cacti-commit, or per run
# with WEATHERMAP_GATE_CACTI_COMMIT.
CACTI_COMMIT="${WEATHERMAP_GATE_CACTI_COMMIT:-$(tr -d '[:space:]' < "$GATE_DIR/cacti-commit" 2>/dev/null || true)}"

say() { printf '[gate] %s\n' "$*" >&2; }
die() { printf '[gate] %s\n' "$*" >&2; exit 1; }

# PHP minor versions the plugin's own CI tests, read from its workflow so the
# gate cannot drift from it. A tag from before that workflow existed is judged
# on the versions the repository holding the harness tests today.
# WEATHERMAP_GATE_PHP narrows the list for a spot check.
php_matrix() {
	if [[ -n "${WEATHERMAP_GATE_PHP:-}" ]]; then
		printf '%s\n' $WEATHERMAP_GATE_PHP
		return
	fi
	local workflow="$TREE/.github/workflows/plugin-ci-workflow.yml"
	[[ -f "$workflow" ]] || workflow="$REPO_DIR/.github/workflows/plugin-ci-workflow.yml"
	[[ -f "$workflow" ]] || die "no CI workflow to read the PHP matrix from: $workflow"
	python3 - "$workflow" <<'PY'
import re, sys
text = open(sys.argv[1], encoding="utf-8").read()
match = re.search(r"^\s*php(?:_versions)?:\s*'?\[([^\]]+)\]", text, re.M)
if not match:
    sys.exit("no php: [...] or php_versions: '[...]' in " + sys.argv[1])
for version in re.findall(r"[0-9]+\.[0-9]+", match.group(1)):
    print(version)
PY
}

php_min() { php_matrix | head -n 1; }
php_max() { php_matrix | tail -n 1; }

# Build an interpreter image once per PHP version and Dockerfile target.
image() {
	local target=$1 php=$2 tag="wmgate-$1:$2"
	if ! docker image inspect "$tag" >/dev/null 2>&1; then
		say "building $tag"
		docker build --quiet --build-arg "PHP=$php" --target "$target" --tag "$tag" "$GATE_DIR/docker" >/dev/null \
			|| die "could not build $tag"
	fi
	printf '%s\n' "$tag"
}

# A Cacti 1.2.x checkout at the pinned commit. It carries the committed runtime
# vendor tree that the unit suite bootstraps from, the jQuery UI build the
# browser checks load and the schema the live suites install. The commit is
# printed on every use, so it lands in each suite's log.
cacti_tree() {
	if [[ -n "${WEATHERMAP_GATE_CACTI:-}" ]]; then
		say "Cacti tree $WEATHERMAP_GATE_CACTI at $(git -C "$WEATHERMAP_GATE_CACTI" rev-parse HEAD 2>/dev/null || printf 'an unrecorded commit')"
		printf '%s\n' "$WEATHERMAP_GATE_CACTI"
		return
	fi
	[[ "$CACTI_COMMIT" =~ ^[0-9a-f]{40}$ ]] || die "the pinned Cacti commit is not a full commit hash: $CACTI_COMMIT"
	local dir="$CACHE/cacti"
	# The cache sits inside the plugin's own checkout, so ask for this directory's own
	# repository (.git), not whichever one git finds above it.
	if [[ ! -e "$dir/.git" || "$(git -C "$dir" rev-parse HEAD 2>/dev/null || true)" != "$CACTI_COMMIT" ]]; then
		say "fetching Cacti $CACTI_REF at $CACTI_COMMIT"
		mkdir -p "$dir"
		[[ -e "$dir/.git" ]] || git -C "$dir" init --quiet || die "could not create $dir"
		git -C "$dir" fetch --quiet --depth 1 "$CACTI_REPO" "$CACTI_COMMIT" \
			&& git -C "$dir" checkout --quiet --detach FETCH_HEAD \
			|| die "could not fetch Cacti $CACTI_COMMIT from $CACTI_REPO"
		[[ "$(git -C "$dir" rev-parse HEAD)" == "$CACTI_COMMIT" ]] || die "the Cacti checkout is not at $CACTI_COMMIT"
	fi
	say "Cacti $CACTI_REF at $CACTI_COMMIT"
	printf '%s\n' "$dir"
}

# The locked Pest harness the plugin's CI installs next to the Cacti fixture.
pest_tree() {
	local dir="$CACHE/pest-$PEST_REF"
	if [[ ! -x "$dir/vendor/bin/pest" ]]; then
		say "installing the locked Pest harness"
		mkdir -p "$dir"
		for file in composer.json composer.lock; do
			curl -fsS "https://raw.githubusercontent.com/Cacti/cacti/$PEST_REF/tests/tools/plugin-harness/$file" -o "$dir/$file" \
				|| die "could not fetch $file"
		done
		docker run --rm --init --name "wmgate-composer-$$" -v "$dir:/app" -w /app "$COMPOSER_IMAGE" \
			install --no-interaction --no-progress --prefer-dist >&2 || die "composer install failed"
	fi
	printf '%s\n' "$dir"
}
