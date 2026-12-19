<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2022-2026 The Cacti Group, Howard Jones                    |
 | Licensed under the GNU General Public License, version 2.              |
 +-------------------------------------------------------------------------+
*/

/*
 * create_prime_mapcache() looks each config file up among the registered
 * maps with array_search(), which gives false for a file no map uses. The
 * cache row is still saved: Cacti's sql_save() stores false in the numeric
 * map_id column as 0, the value the add-map picker treats as "no map".
 * weathermap_config_cache has no id column, so sql_save() returns false
 * whether or not the row was saved, and its return value says nothing here.
 */

/**
 * Run tests/support/MapCachePayload.php in its own PHP process.
 *
 * @param string $mode stub or live.
 *
 * @return array The cache rows it reports.
 */
function wm_map_cache_payload(string $mode): array {
	$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/support/MapCachePayload.php') . ' ' . $mode;
	$lines   = [];

	exec($command, $lines, $status);
	expect($status)->toBe(0);

	return json_decode((string) end($lines), true, 512, JSON_THROW_ON_ERROR);
}

it('HandsSqlSaveFalseForAConfigFileNoMapUses', function (): void {
	$rows = wm_map_cache_payload('stub');

	expect($rows['registered'])->toBe(7)
		->and($rows['unregistered'])->toBeFalse();
});

it('NamesTheFunctionWhenTheManagementPageNoLongerHasIt', function (string $source): void {
	$file = tempnam(sys_get_temp_dir(), 'wm-cache-source-');

	try {
		file_put_contents($file, $source);

		$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/support/MapCachePayload.php') . ' stub ' . escapeshellarg($file) . ' 2>&1';
		$lines   = [];

		exec($command, $lines, $status);

		expect($status)->not->toBe(0)
			->and(implode("\n", $lines))->toContain('Unable to locate create_prime_mapcache() in ' . $file);
	} finally {
		unlink($file);
	}
})->with([
	'function missing' => "<?php\nfunction other() {\n}\n",
	'no closing brace' => "<?php\nfunction create_prime_mapcache() {\n\treturn;\n",
]);

it('StoresMapIdZeroForAConfigFileNoMapUsesInALiveCacti', function (): void {
	$rows = wm_map_cache_payload('live');

	expect($rows['registered'])->toBe($rows['map_id'])
		->and($rows['unregistered'])->toBe(0);
})->skip(fn () => !is_readable(dirname(__DIR__, 4) . '/include/config.php'), 'needs an installed Cacti with Weathermap');
