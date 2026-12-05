<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Runs plugin_weathermap_upgrade() in this process against a model of the
 * plugin_realms table, so the realm repair is exercised for every realm value an
 * older install can hold, not just read from the source.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
	require_once __DIR__ . '/../../lib/WeatherMap.functions.php';
	require_once __DIR__ . '/../../lib/poller-common.php';
});

/**
 * Run the upgrade against a one-row plugin_realms model and return the file value left behind.
 *
 * @param string $file The Manage Weathermap realm's file list before the upgrade.
 *
 * @return string The file list after the upgrade.
 */
function wm_upgrade_realm_file(string $file): string {
	$realm   = $file;
	$restore = $GLOBALS['config']['base_path'];
	$cwd     = getcwd();
	$base    = sys_get_temp_dir() . '/weathermap-realm-' . bin2hex(random_bytes(6));
	$plugin  = $base . '/plugins/weathermap';

	mkdir($plugin . '/lib', 0777, true);
	// The repair step loads these from the plugin directory; the real ones are already loaded here.
	file_put_contents($plugin . '/lib/poller-common.php', "<?php\n");
	file_put_contents($plugin . '/lib/WeatherMap.class.php', "<?php\n");
	file_put_contents($plugin . '/INFO', "[info]\nversion = 9.9.9\nname = weathermap\nlongname = Weathermap\nauthor = x\nhomepage = x\n");

	$GLOBALS['config']['base_path']       = $base;
	$GLOBALS['__test_current_page']       = 'plugins.php';
	$GLOBALS['__test_db_fetch_cell']      = static function (string $sql) {
		return stripos($sql, 'SELECT version FROM plugin_config') !== false ? '1.0' : 7;
	};
	$GLOBALS['__test_db_execute_prepared'] = static function (string $sql, array $params) use (&$realm): bool {
		if (stripos($sql, 'UPDATE plugin_realms') !== false && stripos($sql, 'SET file = ?') !== false) {
			$new  = array_shift($params);
			$from = $params;

			if (in_array($realm, $from, true)) {
				$realm = $new;
			}
		}

		return true;
	};

	try {
		plugin_weathermap_upgrade();
	} finally {
		chdir($cwd);
		$GLOBALS['config']['base_path']        = $restore;
		$GLOBALS['__test_current_page']        = '';
		unset($GLOBALS['__test_db_fetch_cell'], $GLOBALS['__test_db_execute_prepared']);
		unlink($plugin . '/INFO');
		unlink($plugin . '/lib/poller-common.php');
		unlink($plugin . '/lib/WeatherMap.class.php');
		rmdir($plugin . '/lib');
		rmdir($plugin);
		rmdir($base . '/plugins');
		rmdir($base);
	}

	return $realm;
}

it('leaves every older Manage Weathermap realm listing the management page and check.php only', function (string $before) {
	expect(wm_upgrade_realm_file($before))->toBe('weathermap-cacti-plugin-mgmt.php,check.php');
})->with([
	'the original single page'            => ['weathermap-cacti-plugin-mgmt.php'],
	'with the removed groups page'        => ['weathermap-cacti-plugin-mgmt.php,weathermap-cacti-plugin-mgmt-groups.php'],
	'with the groups page and check.php'  => ['weathermap-cacti-plugin-mgmt.php,weathermap-cacti-plugin-mgmt-groups.php,check.php'],
	'already current'                     => ['weathermap-cacti-plugin-mgmt.php,check.php'],
]);
