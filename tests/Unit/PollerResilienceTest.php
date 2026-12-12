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

/* A map that fails is skipped without stopping the run, output files are
 * replaced in one step, runs take the render lock in turn, and schedules
 * follow crontab's rules. */

/**
 * Poll maps from a temporary plugin directory.
 *
 * @param string                $plugin   The temporary plugin directory.
 * @param array<int, string>    $configs  Map id => configuration text.
 * @param callable|null         $settings Called with the map id for its own settings query.
 *
 * @return void
 */
function wm_resilience_poll(string $plugin, array $configs, ?callable $settings = null): void {
	$rows = [];

	foreach ($configs as $id => $config) {
		file_put_contents("$plugin/configs/map$id.conf", $config);
		$rows[] = ['id' => $id, 'configfile' => "map$id.conf", 'filehash' => "hash$id", 'group_id' => 1, 'groupname' => 'Maps', 'schedule' => '*'];
	}

	$GLOBALS['__test_db_fetch_assoc'] = function (string $sql) use ($rows, $settings): array {
		if (str_contains($sql, 'FROM weathermap_maps m')) {
			return $rows;
		}

		if ($settings !== null && preg_match('/WHERE mapid = (\d+)$/', trim($sql), $match)) {
			return $settings((int) $match[1]);
		}

		return [];
	};

	try {
		weathermap_run_maps($plugin, true, array_keys($configs));
	} finally {
		unset($GLOBALS['__test_db_fetch_assoc']);
	}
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
			'log'      => $GLOBALS['__test_cacti_log'] ?? [],
		];
		$this->plugin = realpath(sys_get_temp_dir()) . '/wm-resilience-' . bin2hex(random_bytes(6));
		mkdir($this->plugin . '/output', 0777, true);
		mkdir($this->plugin . '/configs');
		symlink(dirname(__DIR__, 2) . '/lib', $this->plugin . '/lib');
		$GLOBALS['config']['rra_path']    = $this->plugin . '/rra';
		$GLOBALS['__test_config_options'] = ['weathermap_thumbsize' => '50', 'weathermap_output_format' => 'png'];
		$GLOBALS['__test_cacti_log']      = [];
	});

	afterEach(function (): void {
		$GLOBALS['__test_config_options']     = $this->options;
		$GLOBALS['weathermap_error_suppress'] = $this->saved['suppress'];
		$GLOBALS['weathermap_warncount']      = $this->saved['warns'];
		$GLOBALS['weathermap_map']            = $this->saved['map'];
		$GLOBALS['__test_cacti_log']          = $this->saved['log'];
		chdir($this->cwd);

		if ($this->saved['rra_path'] === null) {
			unset($GLOBALS['config']['rra_path']);
		} else {
			$GLOBALS['config']['rra_path'] = $this->saved['rra_path'];
		}

		if (is_file($this->plugin . '/output/.weathermap-render.lock')) {
			unlink($this->plugin . '/output/.weathermap-render.lock');
		}

		foreach (['output', 'configs'] as $directory) {
			array_map('unlink', glob($this->plugin . '/' . $directory . '/*') ?: []);
			rmdir($this->plugin . '/' . $directory);
		}

		unlink($this->plugin . '/lib');
		rmdir($this->plugin);
	});

	it('renders the other maps when one map fails, and keeps its previous output', function (): void {
		file_put_contents($this->plugin . '/output/hash1.html', 'previous map 1');
		// A temporary image left by an earlier run that stopped part way.
		file_put_contents($this->plugin . '/output/hash1.tmp.png', 'partial');
		$map = "WIDTH 120\nHEIGHT 80\nNODE a\n\tPOSITION 60 40\n";

		wm_resilience_poll($this->plugin, [1 => $map, 2 => $map], function (int $id): array {
			if ($id === 1) {
				throw new RuntimeException('settings unavailable');
			}

			return [];
		});

		$log = implode("\n", $GLOBALS['__test_cacti_log']);

		expect(file_get_contents($this->plugin . '/output/hash1.html'))->toBe('previous map 1')
			->and($this->plugin . '/output/hash2.png')->toBeFile()
			->and($this->plugin . '/output/hash2.thumb.png')->toBeFile()
			->and(file_get_contents($this->plugin . '/output/hash2.html'))->toContain('weathermap_hash2_imap')
			->and($log)->toContain('Map rendering failed: settings unavailable [WMPOLL14]')
			->and(getcwd())->toBe($this->cwd)
			->and(glob($this->plugin . '/output/*tmp*'))->toBe([]);
	});

	it('holds the render lock while it writes output', function (): void {
		$held = null;
		$lock = $this->plugin . '/output/.weathermap-render.lock';

		wm_resilience_poll($this->plugin, [1 => "WIDTH 120\nHEIGHT 80\n"], function () use (&$held, $lock): array {
			$probe = fopen($lock, 'c');
			$held  = !flock($probe, LOCK_EX | LOCK_NB);
			fclose($probe);

			return [];
		});

		$probe = fopen($lock, 'c');

		expect($held)->toBeTrue()
			->and(flock($probe, LOCK_EX | LOCK_NB))->toBeTrue();

		fclose($probe);
	});
});

describe('weathermap_replace_output', function (): void {
	beforeEach(function (): void {
		$this->dir = sys_get_temp_dir() . '/wm-replace-' . bin2hex(random_bytes(6));
		mkdir($this->dir);
	});

	afterEach(function (): void {
		chmod($this->dir, 0700);

		foreach (glob($this->dir . '/*') ?: [] as $entry) {
			is_dir($entry) ? rmdir($entry) : unlink($entry);
		}

		rmdir($this->dir);
	});

	it('replaces the file and leaves no temporary file', function (): void {
		file_put_contents($this->dir . '/map.html', 'old');

		expect(weathermap_replace_output($this->dir . '/map.html', 'new'))->toBeTrue()
			->and(file_get_contents($this->dir . '/map.html'))->toBe('new')
			->and(glob($this->dir . '/*'))->toBe([$this->dir . '/map.html']);
	});

	it('keeps the old file when the directory cannot be written', function (): void {
		file_put_contents($this->dir . '/map.html', 'old');
		chmod($this->dir, 0500);

		if (is_writable($this->dir)) {
			$this->markTestSkipped('The test runs with permissions that ignore the directory mode.');
		}

		set_error_handler(fn () => true);

		try {
			$replaced = weathermap_replace_output($this->dir . '/map.html', 'new');
		} finally {
			restore_error_handler();
		}

		expect($replaced)->toBeFalse()
			->and(file_get_contents($this->dir . '/map.html'))->toBe('old');
	});

	it('removes its temporary file when the target cannot be replaced', function (): void {
		mkdir($this->dir . '/map.html');

		set_error_handler(fn () => true);

		try {
			$replaced = weathermap_replace_output($this->dir . '/map.html', 'new');
		} finally {
			restore_error_handler();
		}

		expect($replaced)->toBeFalse()
			->and(glob($this->dir . '/*'))->toBe([$this->dir . '/map.html']);
	});

	it('writes a data file through a temporary file', function (): void {
		$map = new class() {
			/**
			 * Write a stand-in data file the way WeatherMap::WriteDataFile() does.
			 *
			 * @param string $filename The file to write.
			 *
			 * @return void
			 */
			public function WriteDataFile($filename) {
				file_put_contents($filename, "N_a\t1.000000\t2.000000\r\n");
			}
		};

		weathermap_write_data_file($map, $this->dir . '/map.results.txt');

		expect(file_get_contents($this->dir . '/map.results.txt'))->toBe("N_a\t1.000000\t2.000000\r\n")
			->and(glob($this->dir . '/*'))->toBe([$this->dir . '/map.results.txt']);
	});
});

describe('weathermap_check_cron', function (): void {
	it('follows crontab rules for weekdays, months and short schedules', function (): void {
		// Sunday 7 June 2026, 10:15.
		$sunday = mktime(10, 15, 0, 6, 7, 2026);
		// Wednesday 3 June 2026, 10:15.
		$wednesday = mktime(10, 15, 0, 6, 3, 2026);

		expect(weathermap_check_cron($sunday, '15 10 * * 7'))->toBeTrue()
			->and(weathermap_check_cron($sunday, '15 10 * * 0'))->toBeTrue()
			->and(weathermap_check_cron($wednesday, '15 10 * * 7'))->toBeFalse()
			// Day of month and day of week both set: either one matches.
			->and(weathermap_check_cron($wednesday, '15 10 1 * 3'))->toBeTrue()
			->and(weathermap_check_cron($wednesday, '15 10 3 * 1'))->toBeTrue()
			->and(weathermap_check_cron($wednesday, '15 10 1 * 1'))->toBeFalse()
			// */2 in the month field means January, March, May, ...
			->and(weathermap_check_cron($wednesday, '15 10 * */2 *'))->toBeFalse()
			->and(weathermap_check_cron(mktime(10, 15, 0, 5, 6, 2026), '15 10 * */2 *'))->toBeTrue()
			// Missing fields count as *, and surrounding spaces are ignored.
			->and(weathermap_check_cron($wednesday, '15'))->toBeTrue()
			->and(weathermap_check_cron($wednesday, ' 15 10 * * * '))->toBeTrue()
			->and(weathermap_check_cron($wednesday, '16'))->toBeFalse();
	});
});

describe('weathermap_translate_id', function (): void {
	it('returns -1 for an unknown map so the viewer does not treat it as map 0', function (): void {
		if (!function_exists('weathermap_translate_id')) {
			$source = (string) file_get_contents(dirname(__DIR__, 2) . '/weathermap-cacti-plugin.php');
			$start  = strpos($source, 'function weathermap_translate_id(');
			expect($start)->not->toBeFalse();
			$end = strpos($source, "\n}\n", $start) + 2;
			eval(substr($source, $start, $end - $start)); // NOSONAR - loads the plugin's own function source without its page bootstrap
		}

		$stub = $GLOBALS['__test_db_fetch_cell_prepared'] ?? null;

		try {
			$GLOBALS['__test_db_fetch_cell_prepared'] = fn () => false;
			$missing = weathermap_translate_id('0123456789abcdef0123');

			$GLOBALS['__test_db_fetch_cell_prepared'] = fn () => '12';
			$found = weathermap_translate_id('core.conf');
		} finally {
			$GLOBALS['__test_db_fetch_cell_prepared'] = $stub;
		}

		expect($missing)->toBe(-1)->and($found)->toBe(12);
	});
});
