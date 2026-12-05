#!/usr/bin/env bash
# Run the plugin's own check that manifest.json lists exactly its top-level files.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

[[ -f "$TREE/tests/bin/validate-manifest.php" ]] || die "this tree has no tests/bin/validate-manifest.php"
docker run --rm --init --name "wmgate-manifest-$$" --volume "$TREE:/plugin:ro" "php:$(php_min)-cli" php /plugin/tests/bin/validate-manifest.php
