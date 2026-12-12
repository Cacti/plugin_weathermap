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

/* The poller writes each map in the configured image format, and a nowarn_
 * setting from the map config or the map settings silences that warning for
 * its own map only. */

/**
 * Poll the given maps from a temporary plugin directory.
 *
 * @param string                     $plugin   The temporary plugin directory.
 * @param array<int, string>         $configs  Map id => configuration text.
 * @param array<int, array<string, mixed>> $settings Rows returned for each map's own settings query.
 *
 * @return array<int, int> Map id => warnings recorded for that map.
 */
function wm_poll_maps(string $plugin, array $configs, array $settings = []): array {
	$rows = [];

	foreach ($configs as $id => $config) {
		file_put_contents("$plugin/configs/map$id.conf", $config);
		$rows[] = ['id' => $id, 'configfile' => "map$id.conf", 'filehash' => "hash$id", 'group_id' => 1, 'groupname' => 'Maps', 'schedule' => '*'];
	}

	$warnings = [];

	$GLOBALS['__test_db_fetch_assoc'] = function (string $sql) use ($rows, $settings): array {
		if (str_contains($sql, 'FROM weathermap_maps m')) {
			return $rows;
		}

		if (preg_match('/WHERE mapid = (\d+)$/', trim($sql), $match)) {
			return $settings[(int) $match[1]] ?? [];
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
		weathermap_run_maps($plugin, true, array_keys($configs));
	} finally {
		unset($GLOBALS['__test_db_fetch_assoc'], $GLOBALS['__test_db_execute_prepared']);
	}

	return $warnings;
}

beforeAll(function (): void {
	require_once dirname(__DIR__, 2) . '/setup.php';
	require_once dirname(__DIR__, 2) . '/lib/poller-common.php';
});

describe('weathermap_run_maps', function (): void {
	beforeEach(function (): void {
		$this->cwd     = getcwd();
		$this->options = $GLOBALS['__test_config_options'] ?? [];
		$this->saved   = [
			'rra_path' => $GLOBALS['config']['rra_path'] ?? null,
			'suppress' => $GLOBALS['weathermap_error_suppress'] ?? [],
			'warns'    => $GLOBALS['weathermap_warncount'] ?? 0,
			'map'      => $GLOBALS['weathermap_map'] ?? '',
		];
		$this->plugin  = realpath(sys_get_temp_dir()) . '/wm-pollfmt-' . bin2hex(random_bytes(6));
		mkdir($this->plugin . '/output', 0777, true);
		mkdir($this->plugin . '/configs');
		symlink(dirname(__DIR__, 2) . '/lib', $this->plugin . '/lib');
		$GLOBALS['config']['rra_path']    = $this->plugin . '/rra';
		$GLOBALS['__test_config_options'] = ['weathermap_thumbsize' => '50'];
	});

	afterEach(function (): void {
		$GLOBALS['__test_config_options']     = $this->options;
		$GLOBALS['weathermap_error_suppress'] = $this->saved['suppress'];
		$GLOBALS['weathermap_warncount']      = $this->saved['warns'];
		$GLOBALS['weathermap_map']            = $this->saved['map'];
		chdir($this->cwd);

		if ($this->saved['rra_path'] === null) {
			unset($GLOBALS['config']['rra_path']);
		} else {
			$GLOBALS['config']['rra_path'] = $this->saved['rra_path'];
		}

		foreach (['output', 'configs'] as $directory) {
			array_map('unlink', glob($this->plugin . '/' . $directory . '/*') ?: []);
			rmdir($this->plugin . '/' . $directory);
		}

		array_map('unlink', glob($this->plugin . '/*.*') ?: []);
		unlink($this->plugin . '/lib');
		rmdir($this->plugin);
	});

	it('writes the map and thumbnail in the configured format', function (string $format, int $type): void {
		$GLOBALS['__test_config_options']['weathermap_output_format'] = $format;

		wm_poll_maps($this->plugin, [1 => "WIDTH 120\nHEIGHT 80\nNODE a\n\tPOSITION 60 40\n"]);

		expect(getimagesize($this->plugin . "/output/hash1.$format")[2])->toBe($type)
			->and(getimagesize($this->plugin . "/output/hash1.thumb.$format")[2])->toBe($type)
			->and(glob($this->plugin . '/output/hash1.tmp.*'))->toBe([]);
	})->with([
		'png'  => ['png', IMAGETYPE_PNG],
		'jpeg' => ['jpg', IMAGETYPE_JPEG],
		'gif'  => ['gif', IMAGETYPE_GIF],
	]);

	it('silences a nowarn_ code for its own map only', function (): void {
		$GLOBALS['__test_config_options']['weathermap_output_format'] = 'png';
		$node = "NODE a\n\tPOSITION 60 40\n\tICON images/wm-missing-icon.png\n";

		$warnings = wm_poll_maps($this->plugin, [
			1 => "WIDTH 120\nHEIGHT 80\nSET nowarn_WMWARN38 1\n" . $node,
			2 => "WIDTH 120\nHEIGHT 80\n" . $node,
			3 => "WIDTH 120\nHEIGHT 80\n" . $node,
			4 => "WIDTH 120\nHEIGHT 80\nSET nowarn_WMWARN38\n" . $node,
		], [3 => [['mapid' => 3, 'groupid' => 0, 'optname' => 'nowarn_WMWARN38', 'optvalue' => '1']]]);

		expect($warnings[2])->toBe($warnings[1] + 1)
			->and($warnings[3])->toBe($warnings[1])
			->and($warnings[4])->toBe($warnings[1]);
	});
});
