#!/usr/bin/env bash
# The jsdom checks in tests/Browser, run the way the plugin's CI runs them:
# `npm ci --ignore-scripts` from the committed lock file, then `npm test` with
# CACTI_JS_DIR pointing at the Cacti 1.2.x checkout's include/js.
#
# The plugin is copied into the container under plugins/weathermap of a
# Cacti-shaped directory, because the checks read the plugin's js/, css/, lib/
# and docs/ and some look for Cacti's include/js relative to the plugin. The
# copy is on a tmpfs, so node_modules never lands in the tree. npm's download
# cache is kept under the gate's cache directory.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

# Node 24, the line the plugin's CI uses and package.json allows.
NODE_IMAGE='node:24-bookworm-slim@sha256:f3690d9da7fcdea20facb2f14f08cbd0f6e442164d8b4bae44f11e850597b48f'

[[ -f "$TREE/tests/Browser/package-lock.json" ]] || die "this tree has no tests/Browser/package-lock.json"

cacti="$(cacti_tree)"
mkdir -p "$CACHE/npm"

docker run --rm --init --name "wmgate-browser-$$" \
	--user "$(id -u):$(id -g)" --env HOME=/tmp --env npm_config_cache=/npm-cache \
	--env CACTI_JS_DIR=/work/include/js \
	--volume "$TREE:/src:ro" --volume "$cacti/include/js:/cacti-js:ro" \
	--volume "$CACHE/npm:/npm-cache" \
	--tmpfs /work:exec,mode=1777 --workdir /work "$NODE_IMAGE" \
	sh -c 'set -eu
		mkdir -p include plugins/weathermap
		ln -s /cacti-js include/js
		tar -C /src --exclude=.git --exclude=./tests/Browser/node_modules --exclude=./tests/harness/cache --exclude=./tests/harness/results -cf - . | tar -C plugins/weathermap -xf -
		cd plugins/weathermap/tests/Browser
		node --version
		npm ci --ignore-scripts --no-audit --no-fund
		npm test'
