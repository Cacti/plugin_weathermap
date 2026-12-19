<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/** Exercise upgrade dispatch without sharing production-function stubs. */

beforeEach(function () {
		require_once __DIR__ . '/../../setup.php';
		if (!function_exists('weathermap_repair_maps')) {
			/**
			 * Stub filesystem repair only within an isolated upgrade test.
			 *
			 * @return void
			 */
			function weathermap_repair_maps() {}
		}
		$this->savedBasePath = $GLOBALS['config']['base_path'] ?? '';
		$this->savedOptions  = $GLOBALS['__test_config_options'] ?? [];
		$GLOBALS['__test_db_calls']     = [];
		$GLOBALS['__test_current_page'] = '';
	
});

afterEach(function () {
		$GLOBALS['config']['base_path']     = $this->savedBasePath;
		$GLOBALS['__test_config_options']   = $this->savedOptions;
		$GLOBALS['__test_current_page']     = '';
		$GLOBALS['__test_table_exists']     = [];
		$GLOBALS['__test_column_exists']    = [];
	
});

it('unrelated page skips upgrade', function () {
		test_set_current_page('graphs.php');
		plugin_weathermap_upgrade();
		expect($GLOBALS['__test_db_calls'])->toBeEmpty();
	
});

it('upgrade adds missing debug column', function () {
		weathermap_setup_table();
		$queries = array_column($GLOBALS['__test_db_calls'], 'sql');
		expect($queries)->toContain('ALTER TABLE weathermap_maps ADD COLUMN `debug` set("on","off","once") NOT NULL DEFAULT "off" AFTER warncount');
	
});

it('current version repairs missing debug column', function () {
		$GLOBALS['__test_config_options']['weathermap_db_version'] = plugin_weathermap_numeric_version();
		$GLOBALS['__test_table_exists']['weathermap_maps'] = true;

		weathermap_setup_table();
		expect(array_column($GLOBALS['__test_db_calls'], 'sql'))->toBe([
			'ALTER TABLE weathermap_maps ADD COLUMN `debug` set("on","off","once") NOT NULL DEFAULT "off" AFTER warncount',
		]);

		// A failed ALTER leaves the column absent: the next call must retry.
		$GLOBALS['__test_db_calls'] = [];
		weathermap_setup_table();
		expect($GLOBALS['__test_db_calls'])->toHaveCount(1);

		// Once the column exists, subsequent calls must leave the schema alone.
		$GLOBALS['__test_column_exists']['weathermap_maps']['debug'] = true;
		$GLOBALS['__test_db_calls'] = [];
		weathermap_setup_table();
		expect($GLOBALS['__test_db_calls'])->toBeEmpty();
	
});

it('current version with debug column skips schema changes', function () {
		$GLOBALS['__test_config_options']['weathermap_db_version'] = plugin_weathermap_numeric_version();
		$GLOBALS['__test_table_exists']['weathermap_maps'] = true;
		$GLOBALS['__test_column_exists']['weathermap_maps']['debug'] = true;
		weathermap_setup_table();
		expect($GLOBALS['__test_db_calls'])->toBeEmpty();
	
});

it('version drift updates realm and version', function () {
		test_set_current_page('plugins.php');
		$restore = $GLOBALS['config']['base_path'];
		$base = sys_get_temp_dir() . '/weathermap-upg-' . bin2hex(random_bytes(6));
		$plugin = $base . '/plugins/weathermap';
		mkdir($plugin . '/lib', 0777, true);
		file_put_contents($plugin . '/lib/poller-common.php', "<?php\n");
		file_put_contents($plugin . '/lib/WeatherMap.class.php', "<?php\n");
		file_put_contents($plugin . '/INFO', "[info]\nversion = 9.9.9\nname = weathermap\nlongname = Weathermap\nauthor = x\nhomepage = x\n");
		$GLOBALS['config']['base_path'] = $base;
		try {
			plugin_weathermap_upgrade();
			$updates = array_filter($GLOBALS['__test_db_calls'], function ($call) {
				return $call['fn'] === 'db_execute_prepared' && stripos($call['sql'], 'UPDATE plugin_config') !== false;
			});
			expect($updates)->not->toBeEmpty();
		} finally {
			$GLOBALS['config']['base_path'] = $restore;
			unlink($plugin . '/INFO'); unlink($plugin . '/lib/WeatherMap.class.php'); unlink($plugin . '/lib/poller-common.php');
			rmdir($plugin . '/lib'); rmdir($plugin); rmdir($base . '/plugins'); rmdir($base);
		}
	
});
