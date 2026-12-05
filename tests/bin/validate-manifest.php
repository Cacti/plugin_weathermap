<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Validates that manifest.json's "expected" array matches the plugin's    |
 | actual top-level tree, so the manifest that drives upgrade-time pruning  |
 | cannot silently drift. tests/, phpunit.xml, .git* and .md* are          |
 | excluded, as are whitelisted (user-data) paths and the top-level entries |
 | .gitattributes export-ignores. Non-zero exit on drift.                  |
 +-------------------------------------------------------------------------+
*/

$root         = dirname(__DIR__, 2);
$manifestPath = $root . '/manifest.json';

if (!is_readable($manifestPath)) {
	fwrite(STDERR, "manifest.json not found at plugin root\n");
	exit(1);
}

$manifest = json_decode((string) file_get_contents($manifestPath), true);

if (!is_array($manifest) || !isset($manifest['expected']) || !is_array($manifest['expected'])) {
	fwrite(STDERR, "manifest.json is missing a valid 'expected' array\n");
	exit(1);
}

$whitelist    = isset($manifest['whitelist']) && is_array($manifest['whitelist']) ? $manifest['whitelist'] : [];
$whitelistTop = [];

foreach ($whitelist as $entry) {
	$entry = trim((string) $entry, '/');

	if ($entry !== '') {
		$whitelistTop[explode('/', $entry)[0]] = true;
	}
}

// A release archive leaves out what .gitattributes export-ignores, so those
// development files belong in the checkout but not in 'expected'.
$exportIgnored = [];

foreach (is_readable($root . '/.gitattributes') ? file($root . '/.gitattributes', FILE_IGNORE_NEW_LINES) : [] as $line) {
	if (!preg_match('#^(\S+)\s+(?:.*\s)?export-ignore(?:\s|$)#', $line, $m)) {
		continue;
	}

	// Only plain names are evaluated.  A glob could hide a required file, so
	// refuse it rather than guess what it matches.
	if (preg_match('#[*?\[\\\\]#', $m[1])) {
		fwrite(STDERR, "Cannot evaluate the .gitattributes export-ignore pattern '" . $m[1] . "'.\nUse plain top-level names such as '/tests'.\n");
		exit(2);
	}

	$name = trim($m[1], '/');

	// A nested path leaves the top level alone.
	if ($name !== '' && strpos($name, '/') === false) {
		$exportIgnored[$name] = true;
	}
}

$actual = [];

foreach (scandir($root) as $entry) {
	if ($entry === '.' || $entry === '..' || $entry === 'tests' || $entry === 'phpunit.xml') {
		continue;
	}

	if (strncmp($entry, '.git', 4) === 0 || strncmp($entry, '.md', 3) === 0 || isset($whitelistTop[$entry]) || isset($exportIgnored[$entry])) {
		continue;
	}

	$actual[] = is_dir($root . '/' . $entry) ? $entry . '/' : $entry;
}

$expected = $manifest['expected'];
sort($actual);
sort($expected);

$missing = array_values(array_diff($expected, $actual));
$extra   = array_values(array_diff($actual, $expected));

if ($missing === [] && $extra === []) {
	echo "manifest.json 'expected' matches the plugin tree.\n";
	exit(0);
}

if ($missing !== []) {
	fwrite(STDERR, "manifest.json lists 'expected' entries that are missing on disk:\n  " . implode("\n  ", $missing) . "\n");
}

if ($extra !== []) {
	fwrite(STDERR, "Plugin tree has top-level entries not in manifest.json 'expected'\n(add them to 'expected', or record them under 'tombstones'/'whitelist'):\n  " . implode("\n  ", $extra) . "\n");
}

exit(1);
