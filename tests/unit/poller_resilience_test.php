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

require_once __DIR__ . '/../helpers/PollerFixture.php';

describe('weathermap_run_maps', function (): void {
	beforeEach(function (): void {
		$this->fixture = wm_poller_fixture();
		$this->plugin  = $this->fixture['plugin'];
		$this->map     = "WIDTH 120\nHEIGHT 80\nNODE a\n\tPOSITION 60 40\n";
	});

	afterEach(function (): void {
		wm_poller_fixture_remove($this->fixture);
	});

	it('renders the other maps when one map fails, and keeps its previous output', function (): void {
		file_put_contents($this->plugin . '/output/hash1.html', 'previous map 1');
		// A temporary image left by an earlier run that stopped part way.
		file_put_contents($this->plugin . '/output/hash1.tmp.png', 'partial');

		wm_poller_poll($this->plugin, [1 => $this->map, 2 => $this->map], function (string $sql): array {
			if (str_ends_with(trim($sql), 'WHERE mapid = 1')) {
				throw new RuntimeException('settings unavailable');
			}

			return [];
		});

		expect(file_get_contents($this->plugin . '/output/hash1.html'))->toBe('previous map 1')
			->and($this->plugin . '/output/hash2.png')->toBeFile()
			->and($this->plugin . '/output/hash2.thumb.png')->toBeFile()
			->and(file_get_contents($this->plugin . '/output/hash2.html'))->toContain('weathermap_hash2_imap')
			->and(getcwd())->toBe($this->fixture['cwd'])
			->and(glob($this->plugin . '/output/*tmp*'))->toBe([]);
	});

	it('applies settings for all maps and for the map group on a scheduled run', function (): void {
		$calls = $GLOBALS['__test_set_config_option_calls'] ?? [];
		$GLOBALS['__test_set_config_option_calls'] = [];

		try {
			$warnings = wm_poller_poll($this->plugin, [1 => $this->map . "\tICON images/wm-missing-icon.png\n"], fn (string $sql): array => match (true) {
				str_contains($sql, 'mapid = 0 AND groupid = 0') => [['mapid' => 0, 'groupid' => 0, 'optname' => 'nowarn_WMWARN38', 'optvalue' => '1']],
				str_contains($sql, 'mapid = 0 AND groupid = 2') => [['mapid' => 0, 'groupid' => 2, 'optname' => 'nowarn_WMRRD03', 'optvalue' => '1']],
				default                                         => [],
			}, false);

			$started = array_column($GLOBALS['__test_set_config_option_calls'], 'value', 'name');
		} finally {
			$GLOBALS['__test_set_config_option_calls'] = $calls;
		}

		expect($warnings[1])->toBe(0)
			->and($started['weathermap_last_started_file'] ?? null)->toBe('[Map 1] map1.conf')
			->and($started['weathermap_last_finished_file'] ?? null)->toBe('[Map 1] map1.conf');
	});

	it('writes the configured extra output files inside the output directory only', function (): void {
		if (!function_exists('get_selected_theme')) {
			/**
			 * Cacti's theme lookup, used when a standalone HTMLOUTPUTFILE is written.
			 */
			function get_selected_theme(): string {
				return 'modern';
			}
		}

		$warnings = wm_poller_poll($this->plugin, [
			1 => "HTMLOUTPUTFILE inside.html\nIMAGEOUTPUTFILE copy.png\nDATAOUTPUTFILE data.txt\n" . $this->map,
			2 => "HTMLOUTPUTFILE ../escape.html\nIMAGEOUTPUTFILE ../escape.png\nDATAOUTPUTFILE escape.php\n" . $this->map,
		]);

		expect(file_get_contents($this->plugin . '/output/inside.html'))->toContain('<map')
			->and(file_get_contents($this->plugin . '/output/copy.png'))->toBe(file_get_contents($this->plugin . '/output/hash1.png'))
			->and($this->plugin . '/output/data.txt')->toBeFile()
			// one warning for each of map 2's three refused paths
			->and($warnings[2] - $warnings[1])->toBe(3)
			->and($this->plugin . '/escape.html')->not->toBeFile()
			->and($this->plugin . '/escape.png')->not->toBeFile()
			->and($this->plugin . '/output/escape.php')->not->toBeFile()
			->and(glob($this->plugin . '/output/*tmp*'))->toBe([]);
	});

	it('holds the render lock while it writes output, and a non-waiting run skips', function (): void {
		$held    = null;
		$skipped = null;
		$plugin  = $this->plugin;
		$lock    = $plugin . '/output/.weathermap-render.lock';

		wm_poller_poll($plugin, [1 => $this->map], function () use (&$held, &$skipped, $lock, $plugin): array {
			$probe = fopen($lock, 'c');
			$held  = !flock($probe, LOCK_EX | LOCK_NB);
			fclose($probe);

			if ($skipped === null) {
				$skipped = weathermap_run_maps($plugin, true, [1], false);
			}

			return [];
		});

		$probe = fopen($lock, 'c');

		expect($held)->toBeTrue()
			->and($skipped)->toBeFalse()
			->and(flock($probe, LOCK_EX | LOCK_NB))->toBeTrue();

		fclose($probe);
	});

	it('renders without the lock when the lock file cannot be opened', function (): void {
		mkdir($this->plugin . '/output/.weathermap-render.lock');

		set_error_handler(fn () => true);

		try {
			wm_poller_poll($this->plugin, [1 => $this->map]);
		} finally {
			restore_error_handler();
		}

		expect($this->plugin . '/output/hash1.png')->toBeFile();
	});
});

describe('weathermap_lock_render', function (): void {
	it('renders without the lock when the file cannot be locked, whether or not it waits', function (bool $wait): void {
		// Memory streams have no lock support, like some network filesystems.
		$handle = fopen('php://memory', 'r+');

		expect(weathermap_lock_render($handle, $wait))->toBeFalse()
			->and(is_resource($handle))->toBeFalse();
	})->with([true, false]);

	it('locks a lock file', function (): void {
		$file = tmpfile();

		expect(weathermap_lock_render($file, false))->toBe($file);

		fclose($file);
	});
});

describe('weathermap_open_render_lock', function (): void {
	it('opens a lock file it cannot write read-only, which flock() still accepts', function (): void {
		$file = sys_get_temp_dir() . '/wm-render-lock-' . bin2hex(random_bytes(6));
		touch($file);
		chmod($file, 0400);

		try {
			if (is_writable($file)) {
				test()->markTestSkipped('The test runs with permissions that ignore the file mode.');
			}

			$handle = weathermap_open_render_lock($file);

			expect($handle)->not->toBeFalse()
				->and(flock($handle, LOCK_EX | LOCK_NB))->toBeTrue();

			fclose($handle);
		} finally {
			chmod($file, 0600);
			unlink($file);
		}
	});
});

describe('weathermap_write_html', function (): void {
	beforeEach(function (): void {
		$this->dir = sys_get_temp_dir() . '/wm-html-' . bin2hex(random_bytes(6));
		mkdir($this->dir);
		$this->log = $GLOBALS['__test_cacti_log'] ?? [];
		$GLOBALS['__test_cacti_log'] = [];
	});

	afterEach(function (): void {
		wm_poller_fixture_rmtree($this->dir);
		$GLOBALS['__test_cacti_log'] = $this->log;
	});

	it('writes the page, and names why it could not', function (): void {
		weathermap_write_html($this->dir . '/map.html', '<p>map</p>');

		// An existing entry that cannot be replaced.
		mkdir($this->dir . '/busy.html');
		// A temporary name that cannot be created, so a new page cannot be written.
		mkdir($this->dir . '/new.html.tmp' . getmypid());
		// A directory that does not exist.
		set_error_handler(fn () => true);

		try {
			weathermap_write_html($this->dir . '/busy.html', '<p>busy</p>');
			weathermap_write_html($this->dir . '/new.html', '<p>new</p>');
			weathermap_write_html($this->dir . '/missing/map.html', '<p>missing</p>');
		} finally {
			restore_error_handler();
		}

		// wm_warn() reports each failure; the files show nothing was half written.
		expect(file_get_contents($this->dir . '/map.html'))->toBe('<p>map</p>')
			->and(is_dir($this->dir . '/busy.html'))->toBeTrue()
			->and(file_exists($this->dir . '/new.html'))->toBeFalse()
			->and(file_exists($this->dir . '/missing'))->toBeFalse()
			->and(glob($this->dir . '/*.html.tmp*'))->toBe([$this->dir . '/new.html.tmp' . getmypid()]);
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
			test()->markTestSkipped('The test runs with permissions that ignore the directory mode.');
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

	it('removes the temporary data file when the target cannot be replaced', function (): void {
		mkdir($this->dir . '/map.results.txt');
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

		set_error_handler(fn () => true);

		try {
			weathermap_write_data_file($map, $this->dir . '/map.results.txt');
		} finally {
			restore_error_handler();
		}

		expect(glob($this->dir . '/*'))->toBe([$this->dir . '/map.results.txt']);
	});

	it('removes the temporary data file when writing it fails part way', function (): void {
		$map = new class() {
			/**
			 * Start a data file, then fail the way a write error part way would.
			 *
			 * @param string $filename The file to write.
			 *
			 * @return void
			 */
			public function WriteDataFile($filename) {
				file_put_contents($filename, "N_a\t1.0");

				throw new RuntimeException('write failed');
			}
		};

		expect(fn () => weathermap_write_data_file($map, $this->dir . '/map.results.txt'))->toThrow(RuntimeException::class)
			->and(glob($this->dir . '/*'))->toBe([]);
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
