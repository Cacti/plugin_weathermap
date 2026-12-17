<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2022-2026 The Cacti Group, Howard Jones                    |
 | Licensed under the GNU General Public License, version 2.              |
 +-------------------------------------------------------------------------+
*/

/*
 * Runs create_prime_mapcache() over a configs directory holding one
 * registered and one unregistered map file, and prints the cache rows as
 * JSON.
 *
 *   stub: records what the function hands to sql_save(), with the database
 *         functions stubbed.
 *   live: runs against an installed Cacti with Weathermap, through Cacti's
 *         real sql_save(), and reads the rows back from
 *         weathermap_config_cache. It removes the map row it adds and empties
 *         the cache table, which the add-map picker rebuilds on every visit.
 */

$mode   = $argv[1] ?? 'stub';
$plugin = dirname(__DIR__, 2);
// A second argument stands in for the management page, so a test can check
// the error for a source that no longer has the expected shape.
$page   = $argv[2] ?? $plugin . '/weathermap-cacti-plugin-mgmt.php';

if ($mode === 'live') {
	chdir(dirname($plugin, 2));

	require_once './include/cli_check.php';
} else {
	/**
	 * Record a statement.
	 *
	 * @param string $sql Statement.
	 *
	 * @return bool Always true.
	 */
	function db_execute($sql) {
		return true;
	}

	/**
	 * Return the registered maps.
	 *
	 * @param string $sql Query.
	 *
	 * @return array One registered map.
	 */
	function db_fetch_assoc($sql) {
		return [['id' => 7, 'configfile' => 'Registered.conf']];
	}

	/**
	 * Record the row instead of saving it.
	 *
	 * @param array  $save  Row.
	 * @param string $table Table name.
	 *
	 * @return bool Always false, as Cacti returns for a table without an id column.
	 */
	function sql_save($save, $table) {
		$GLOBALS['saved'][] = $save;

		return false;
	}

	/**
	 * Count an array.
	 *
	 * @param array $value Array.
	 *
	 * @return int Size.
	 */
	function cacti_sizeof($value) {
		return count($value);
	}

	/**
	 * Return the untranslated text.
	 *
	 * @param string $text Text.
	 *
	 * @return string Text.
	 */
	function __($text) {
		return $text;
	}
}

// Load the actual functions without running the management page dispatcher
$source = file_get_contents($page);

foreach (['create_prime_mapcache', 'wmap_get_title'] as $name) {
	$start = strpos($source, 'function ' . $name . '(');
	$end   = $start === false ? false : strpos($source, "\n}\n", $start);

	// Write the error directly, so it shows whatever the error display settings.
	if ($end === false) {
		fwrite(STDERR, 'Unable to locate ' . $name . '() in ' . $page . "\n");

		exit(1);
	}

	eval(str_replace('__DIR__', var_export($plugin, true), substr($source, $start, $end + 2 - $start))); // NOSONAR - loads the plugin's own function source without its page bootstrap
}

$suffix             = bin2hex(random_bytes(5));
$weathermap_confdir = realpath(sys_get_temp_dir()) . '/wm-cache-' . $suffix;
$registered         = $mode === 'live' ? 'Registered-' . $suffix . '.conf' : 'Registered.conf';
$unregistered       = 'Unregistered-' . $suffix . '.conf';

mkdir($weathermap_confdir);
file_put_contents($weathermap_confdir . '/' . $registered, "TITLE Registered map\n");
file_put_contents($weathermap_confdir . '/' . $unregistered, "TITLE Unregistered map\n");

$map_id = 7;

if ($mode === 'live') {
	db_execute_prepared('INSERT INTO weathermap_maps
		(configfile, imagefile, htmlfile, titlecache, config)
		VALUES (?, "", "", "", "")',
		[$registered]);

	$map_id = (int) db_fetch_insert_id();
}

try {
	create_prime_mapcache();

	if ($mode === 'live') {
		$rows = db_fetch_assoc('SELECT filename, map_id FROM weathermap_config_cache ORDER BY filename');
	} else {
		$rows = array_map(fn ($save) => ['filename' => $save['filename'], 'map_id' => $save['map_id']], $GLOBALS['saved']);
	}

	$by_file = array_column($rows, 'map_id', 'filename');

	print json_encode([
		'map_id'       => $map_id,
		'registered'   => $by_file[$registered] ?? 'missing',
		'unregistered' => $by_file[$unregistered] ?? 'missing',
	]) . "\n";
} finally {
	if ($mode === 'live') {
		db_execute_prepared('DELETE FROM weathermap_maps WHERE configfile = ?', [$registered]);
		db_execute('TRUNCATE TABLE weathermap_config_cache');
	}

	unlink($weathermap_confdir . '/' . $registered);
	unlink($weathermap_confdir . '/' . $unregistered);
	rmdir($weathermap_confdir);
}
