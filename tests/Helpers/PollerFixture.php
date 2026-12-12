<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/*
 * A temporary plugin directory for driving weathermap_run_maps() in-process:
 * output/ and configs/ directories, a lib symlink to the real engine, and the
 * globals the poller reads, saved so a test leaves them as it found them.
 */

require_once dirname(__DIR__, 2) . '/setup.php';
require_once dirname(__DIR__, 2) . '/lib/poller-common.php';

/**
 * Create a temporary plugin directory and save the globals the poller changes.
 *
 * @param array<string, string> $options Cacti settings for the run.
 *
 * @return array<string, mixed> The fixture state; pass it to wm_poller_fixture_remove().
 */
function wm_poller_fixture(array $options = []): array {
	$state = [
		'cwd'      => getcwd(),
		'options'  => $GLOBALS['__test_config_options'] ?? [],
		'rra_path' => $GLOBALS['config']['rra_path'] ?? null,
		'suppress' => $GLOBALS['weathermap_error_suppress'] ?? [],
		'warns'    => $GLOBALS['weathermap_warncount'] ?? 0,
		'map'      => $GLOBALS['weathermap_map'] ?? '',
		'log'      => $GLOBALS['__test_cacti_log'] ?? [],
		'plugin'   => realpath(sys_get_temp_dir()) . '/wm-poller-' . bin2hex(random_bytes(6)),
	];

	mkdir($state['plugin'] . '/output', 0777, true);
	mkdir($state['plugin'] . '/configs');
	symlink(dirname(__DIR__, 2) . '/lib', $state['plugin'] . '/lib');

	$GLOBALS['config']['rra_path']    = $state['plugin'] . '/rra';
	$GLOBALS['__test_config_options'] = $options + ['weathermap_thumbsize' => '50', 'weathermap_output_format' => 'png'];
	$GLOBALS['__test_cacti_log']      = [];

	return $state;
}

/**
 * Restore the saved globals and remove the temporary plugin directory.
 *
 * @param array<string, mixed> $state The state wm_poller_fixture() returned.
 *
 * @return void
 */
function wm_poller_fixture_remove(array $state): void {
	$GLOBALS['__test_config_options']     = $state['options'];
	$GLOBALS['weathermap_error_suppress'] = $state['suppress'];
	$GLOBALS['weathermap_warncount']      = $state['warns'];
	$GLOBALS['weathermap_map']            = $state['map'];
	$GLOBALS['__test_cacti_log']          = $state['log'];
	chdir($state['cwd']);

	if ($state['rra_path'] === null) {
		unset($GLOBALS['config']['rra_path']);
	} else {
		$GLOBALS['config']['rra_path'] = $state['rra_path'];
	}

	wm_poller_fixture_rmtree($state['plugin']);
}

/**
 * Remove a directory tree, including dot files, without following symlinks.
 *
 * @param string $path The directory to remove.
 *
 * @return void
 */
function wm_poller_fixture_rmtree(string $path): void {
	foreach (scandir($path) ?: [] as $entry) {
		if ($entry === '.' || $entry === '..') {
			continue;
		}

		$child = $path . '/' . $entry;

		if (is_dir($child) && !is_link($child)) {
			chmod($child, 0700);
			wm_poller_fixture_rmtree($child);
		} else {
			unlink($child);
		}
	}

	rmdir($path);
}

/**
 * Write map configs into the fixture and run the poller over them.
 *
 * @param string                $plugin   The fixture plugin directory.
 * @param array<int, string>    $configs  Map id => configuration text.
 * @param callable|null         $settings Called with each weathermap_settings query; returns its rows.
 * @param bool                  $force    Run as a forced (manual) render.
 *
 * @return array<int, int> Map id => warnings the run recorded for that map.
 */
function wm_poller_poll(string $plugin, array $configs, ?callable $settings = null, bool $force = true): array {
	$rows     = [];
	$warnings = [];

	foreach ($configs as $id => $config) {
		file_put_contents("$plugin/configs/map$id.conf", $config);
		$rows[] = ['id' => $id, 'configfile' => "map$id.conf", 'filehash' => "hash$id", 'group_id' => 2, 'groupname' => 'Maps', 'schedule' => '*'];
	}

	$GLOBALS['__test_db_fetch_assoc'] = function (string $sql) use ($rows, $settings): array {
		if (str_contains($sql, 'FROM weathermap_maps m')) {
			return $rows;
		}

		if ($settings !== null && str_contains($sql, 'FROM weathermap_settings')) {
			return $settings($sql);
		}

		return [];
	};
	$GLOBALS['__test_db_execute_prepared'] = function (string $sql, array $params) use (&$warnings) {
		if (str_contains($sql, 'SET warncount')) {
			$warnings[$params[1]] = $params[0];
		}

		return true;
	};

	try {
		weathermap_run_maps($plugin, $force, $force ? array_keys($configs) : []);
	} finally {
		unset($GLOBALS['__test_db_fetch_assoc'], $GLOBALS['__test_db_execute_prepared']);
	}

	return $warnings;
}
