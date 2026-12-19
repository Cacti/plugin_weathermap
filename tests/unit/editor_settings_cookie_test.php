<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group, Howard Jones                   |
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

it('settings action persists cookie before exit', function () {
	require_once dirname(__DIR__) . '/bootstrap-unit.php';
	if (!function_exists('cacti_cookie_set')) {
		function cacti_cookie_set($name, $value) {
			$GLOBALS['wm_test_cookies'][$name] = $value;
		}
	}
	$plugin = dirname(__DIR__, 2);
	$cwd    = getcwd();
	chdir($plugin);
	require_once $plugin . '/setup.php';
	require_once $plugin . '/lib/WeatherMap.class.php';
	require_once $plugin . '/lib/editor.inc.php';
	require_once $plugin . '/lib/editor.actions.php';
	$file = tempnam((realpath(sys_get_temp_dir()) ?: sys_get_temp_dir()), 'wmsettings');
	file_put_contents($file, "WIDTH 100\nHEIGHT 100\n");
	try {
		foreach ([[1, 1, 10, '1:1:10'], [0, 1, 5, '0:1:5'], [0, 0, 'NO', '0:0:0']] as [$via, $relative, $grid, $expected]) {
			$GLOBALS['__test_nfilter_request'] = [
				'config_revision'          => hash_file('sha256', $file),
				'editorsettings_showvias'  => $via,
				'editorsettings_showrelative' => $relative,
				'editorsettings_gridsnap'  => $grid,
			];
			$GLOBALS['__test_request'] = $GLOBALS['__test_nfilter_request'];
			editorSettings($file);
			expect($GLOBALS['wm_test_cookies']['wmeditor'])->toBe($expected);
		}
	} finally {
		chdir($cwd);
		unlink($file);
	}
});
