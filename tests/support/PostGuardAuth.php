<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2022-2026 The Cacti Group, Howard Jones                    |
 | Licensed under the GNU General Public License, version 2.              |
 +-------------------------------------------------------------------------+
*/

/*
 * Stands in for Cacti's include/auth.php when a test runs a Weathermap page
 * in its own PHP process. It loads the unit-test stubs, takes the request
 * method and variables from WM_POSTGUARD_REQUEST, and on shutdown writes the
 * response code and the recorded database writes (db_execute(),
 * db_execute_prepared() and sql_save()) to WM_POSTGUARD_RESULT.
 */

require_once dirname(__DIR__) . '/bootstrap-unit.php';

$wm_postguard = json_decode((string) getenv('WM_POSTGUARD_REQUEST'), true, 512, JSON_THROW_ON_ERROR);

$config = [
	'base_path'    => $wm_postguard['base_path'],
	'library_path' => $wm_postguard['base_path'] . '/lib',
	'url_path'     => '/cacti/',
];

$_SERVER['REQUEST_METHOD']         = $wm_postguard['method'];
$GLOBALS['__test_request']         = $wm_postguard['request'];
$GLOBALS['__test_nfilter_request'] = $wm_postguard['request'];

$GLOBALS['__test_sql_save'] = function ($save, $table) {
	$GLOBALS['__test_db_calls'][] = ['fn' => 'sql_save', 'sql' => $table, 'params' => $save];

	return $save['id'] ?? 1;
};

/**
 * Give the action request variable a default, as Cacti does.
 *
 * @param string $default Action used when the request names none.
 *
 * @return void
 */
function set_default_action($default = '') {
	$GLOBALS['__test_request']['action'] ??= $default;
}

register_shutdown_function(function (): void {
	file_put_contents((string) getenv('WM_POSTGUARD_RESULT'), json_encode([
		'status' => http_response_code(),
		'writes' => $GLOBALS['__test_db_calls'],
	]));
});
