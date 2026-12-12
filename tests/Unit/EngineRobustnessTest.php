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

/* Map configs and data files that used to throw part way through a poller run,
 * and data sources that read the wrong value or never ran. */

require_once __DIR__ . '/../Helpers/DataSourceHarness.php';

if (!function_exists('cacti_snmp_get')) {
	/**
	 * Answer an SNMP read from the test's $GLOBALS['__test_cacti_snmp_get'] callback.
	 *
	 * @return mixed What the callback returns for the call's arguments.
	 */
	function cacti_snmp_get($hostname, $community, $oid, $version, $auth_user = '', $auth_pass = '',
		$auth_proto = '', $priv_pass = '', $priv_proto = '', $context = '', $port = 161, $timeout_ms = 500, $retries = 0) {
		return ($GLOBALS['__test_cacti_snmp_get'])(func_get_args());
	}
}

/**
 * Build a map or item stand-in that answers get_hint() from a list.
 *
 * @param array<string, string> $hints Hint name => value.
 *
 * @return object
 */
function wm_robust_hints(array $hints = []) {
	return new class($hints) {
		public $name = 'testitem';
		public $context = 'cacti';
		public $added = [];

		/**
		 * @param array<string, string> $hints Hint name => value.
		 */
		public function __construct(private array $hints) {}

		/**
		 * @param string $name    The hint name.
		 * @param mixed  $default Returned when the hint is not set.
		 *
		 * @return mixed The hint value or the default.
		 */
		public function get_hint($name, $default = null) {
			return $this->hints[$name] ?? $default;
		}

		/**
		 * Record a hint the data source sets.
		 *
		 * @param string $name  The hint name.
		 * @param mixed  $value The hint value.
		 *
		 * @return void
		 */
		public function add_hint($name, $value) {
			$this->added[$name] = $value;
		}
	};
}

/**
 * Read a map config from a temporary file.
 *
 * @param string $config The configuration text.
 *
 * @return WeatherMap The parsed map.
 */
function wm_robust_read(string $config): WeatherMap {
	$file = tempnam(sys_get_temp_dir(), 'wmrobust');
	$cwd  = getcwd();
	file_put_contents($file, $config);

	// The engine finds its data source classes relative to the plugin directory.
	chdir(dirname(__DIR__, 2));

	try {
		$map = new WeatherMap();
		$map->ReadConfig($file);

		return $map;
	} finally {
		unlink($file);
		chdir($cwd);
	}
}

beforeAll(function (): void {
	require_once dirname(__DIR__, 2) . '/setup.php';
	require_once dirname(__DIR__, 2) . '/lib/WeatherMap.class.php';
	foreach (['wmdata', 'tabfile', 'mrtg', 'snmp2c', 'snmp3', 'dsstats'] as $source) {
		require_once dirname(__DIR__, 2) . "/lib/datasources/WeatherMapDataSource_$source.php";
	}
});

describe('map config parsing', function (): void {
	it('ignores SET after a LINK whose NODES are unknown', function (): void {
		$map = wm_robust_read("NODE a\n\tPOSITION 10 10\nLINK l1\n\tNODES a typo\n\tSET foo bar\n");

		expect($map->nodes)->toHaveKey('a')
			->and(isset($map->links['l1']->a))->toBeFalse();
	});

	it('accepts a signed pixel offset on a link end', function (): void {
		$map = wm_robust_read("NODE a\n\tPOSITION 20 50\nNODE b\n\tPOSITION 80 50\nLINK l\n\tNODES a:+5:-3 b\n");

		expect($map->links['l']->a->name)->toBe('a')
			->and($map->links['l']->a_offset)->toBe('+5:-3')
			->and($map->links['l']->b->name)->toBe('b');
	});

	it('renders a token that names an array or object as [UNKNOWN]', function (): void {
		$map = wm_robust_read("NODE a\n\tPOSITION 20 50\nNODE b\n\tPOSITION 80 50\nLINK l\n\tNODES a b\n");

		expect($map->ProcessString('{map:nodes}', $map))->toBe('[UNKNOWN]')
			->and($map->ProcessString('{link:l:a}', $map))->toBe('[UNKNOWN]')
			->and($map->ProcessString('{map:width}', $map))->toBe((string) $map->width);
	});

	it('formats a time value that is not a number as zero', function (): void {
		expect(mysprintf('%t', '[UNKNOWN]'))->toBe('0s')
			->and(mysprintf('%T', 'up'))->toBe('0s')
			->and(mysprintf('%t', '3661'))->toBe('1h 1m 1s');
	});

	it('draws a thumbnail for a map with no size', function (): void {
		$dir = sys_get_temp_dir() . '/wmrobust-' . bin2hex(random_bytes(6));
		mkdir($dir);

		try {
			$map = wm_robust_read("WIDTH 0\nHEIGHT 0\n");
			$map->configfile = '';
			$map->DrawMap($dir . '/map.png', $dir . '/thumb.png', 100);

			expect($dir . '/thumb.png')->toBeFile();
		} finally {
			array_map('unlink', glob($dir . '/*') ?: []);
			rmdir($dir);
		}
	});
});

describe('file data sources', function (): void {
	beforeEach(function (): void {
		$this->base = tempnam(sys_get_temp_dir(), 'wmrobust');
		$this->file = $this->base . '.txt';
	});

	afterEach(function (): void {
		unlink($this->base);

		if (is_file($this->file)) {
			unlink($this->file);
		}
	});

	it('reads an unknown wmdata field as no value', function (): void {
		file_put_contents($this->file, "N_a\tU\t5\nN_b\t\t7\n");
		$map  = new stdClass();
		$item = wm_test_item();

		$a = (new WeatherMapDataSource_wmdata())->ReadData('wmdata:' . $this->file . ':N_a', $map, $item);
		$b = (new WeatherMapDataSource_wmdata())->ReadData('wmdata:' . $this->file . ':N_b', $map, $item);

		expect($a[IN])->toBeNull()->and($a[OUT])->toBe('5')
			->and($b[IN])->toBeNull()->and($b[OUT])->toBe('7');
	});

	it('matches a tab file item name literally', function (): void {
		file_put_contents($this->file, "coreXr1\t1\t2\na(b\t3\t4\n");
		$map    = new stdClass();
		$dotted = wm_test_item('core.r1');
		$paren  = wm_test_item('a(b');

		$dotted = (new WeatherMapDataSource_tabfile())->ReadData($this->file, $map, $dotted);
		$paren  = (new WeatherMapDataSource_tabfile())->ReadData($this->file, $map, $paren);

		expect($dotted[IN])->toBeNull()
			->and($paren[IN])->toEqual('3')
			->and($paren[OUT])->toEqual('4');
	});

	it('matches MRTG value and period hints literally', function (): void {
		$file = $this->base . '.html';
		file_put_contents($file, "<!-- c/uin d.1 5 -->\n<!-- c/uout d.1 6 -->\n<!-- c/uin dX1 9 -->\n");
		$map  = new stdClass();
		$item = wm_robust_hints(['mrtg_value' => 'c/u', 'mrtg_period' => 'd.1']);

		try {
			$result = (new WeatherMapDataSource_mrtg())->ReadData($file, $map, $item);
		} finally {
			unlink($file);
		}

		expect($result[IN])->toEqual(40)->and($result[OUT])->toEqual(48);
	});
});

describe('SNMP data sources', function (): void {
	beforeEach(function (): void {
		$this->calls = [];
		$GLOBALS['__test_cacti_snmp_get'] = function (array $args) {
			$this->calls[] = $args;

			return $this->reply;
		};
	});

	afterEach(function (): void {
		unset($GLOBALS['__test_cacti_snmp_get']);
	});

	it('converts the microsecond snmp_timeout hint to milliseconds', function (): void {
		expect(wm_snmp_timeout_ms(1000000))->toBe(1000)
			->and(wm_snmp_timeout_ms(2500))->toBe(2)
			->and(wm_snmp_timeout_ms(10))->toBe(1);
	});

	it('treats Cacti\'s U reply as a failed read', function (): void {
		expect(wm_snmp_failed('U'))->toBeTrue()
			->and(wm_snmp_failed(false))->toBeTrue()
			->and(wm_snmp_failed(''))->toBeTrue()
			->and(wm_snmp_failed('0'))->toBeFalse()
			->and(wm_snmp_failed('12345'))->toBeFalse();
	});

	it('reads SNMPv2c values with a millisecond timeout', function (): void {
		$this->reply = '42';
		$map  = wm_robust_hints(['snmp_timeout' => '2000000']);
		$item = wm_robust_hints();

		$result = (new WeatherMapDataSource_snmp2c())->ReadData('snmp2c:public:192.0.2.1:1.3.6.1.2.1.2.2.1.10.1:1.3.6.1.2.1.2.2.1.16.1', $map, $item);

		expect($result[IN])->toBe(42.0)
			->and($result[OUT])->toBe(42.0)
			->and($this->calls[0][11])->toBe(2000)
			->and($this->calls[1][11])->toBe(2000)
			->and($item->added['snmp_in_raw'])->toBe('42')
			->and($item->added['snmp_out_raw'])->toBe('42');
	});

	it('counts an unanswered SNMPv2c host toward snmp_abort_count', function (): void {
		$this->reply = 'U';
		$map    = wm_robust_hints(['snmp_abort_count' => '1']);
		$source = new WeatherMapDataSource_snmp2c();
		$target = 'snmp2c:public:192.0.2.1:1.3.6.1.2.1.2.2.1.10.1:1.3.6.1.2.1.2.2.1.16.1';
		$item   = wm_robust_hints();

		$first  = $source->ReadData($target, $map, $item);
		$second = $source->ReadData($target, $map, $item);

		expect($first[IN])->toBeNull()
			->and($first[OUT])->toBeNull()
			->and($second[IN])->toBeNull()
			->and($this->calls)->toHaveCount(2);
	});

	it('reads SNMPv3 values with a millisecond timeout and counts failures', function (): void {
		$map    = wm_robust_hints(['snmp3_p1_username' => 'mon', 'snmp_abort_count' => '1']);
		$source = new WeatherMapDataSource_snmp3();
		$target = 'snmp3:p1:192.0.2.1:1.3.6.1.2.1.2.2.1.10.1:-';
		$item   = wm_robust_hints();
		$source->Init($map);

		$this->reply = '7';
		$ok = $source->ReadData($target, $map, $item);

		$this->reply = 'U';
		$failed  = $source->ReadData($target, $map, $item);
		$skipped = $source->ReadData($target, $map, $item);

		expect($ok[IN])->toBe(7.0)
			->and($this->calls[0][11])->toBe(1000)
			->and($failed[IN])->toBeNull()
			->and($skipped[IN])->toBeNull()
			->and($this->calls)->toHaveCount(2);
	});
});

describe('DSStats data source', function (): void {
	afterEach(function (): void {
		unset($GLOBALS['__test_db_fetch_assoc'], $GLOBALS['__test_db_fetch_assoc_prepared'],
			$GLOBALS['__test_db_fetch_cell_prepared'], $GLOBALS['__test_db_execute_prepared']);
	});

	it('starts when the DSStats tables exist', function (): void {
		$map = wm_robust_hints();

		$GLOBALS['__test_db_fetch_assoc'] = fn () => [['Tables_in_cacti' => 'data_source_stats_hourly_last']];
		$present = (new WeatherMapDataSource_dsstats())->Init($map);

		$GLOBALS['__test_db_fetch_assoc'] = fn () => [['Tables_in_cacti' => 'host']];
		$absent = (new WeatherMapDataSource_dsstats())->Init($map);

		expect($present)->toBeTrue()->and($absent)->toBeFalse();
	});

	it('reads Cacti statistics only while DSStats is enabled', function (): void {
		$options = $GLOBALS['__test_config_options'] ?? [];
		$queried = 0;
		$GLOBALS['__test_db_fetch_assoc_prepared'] = function () use (&$queried) {
			$queried++;

			return [['name' => 'traffic_in', 'result' => '10'], ['name' => 'traffic_out', 'result' => '20']];
		};

		$map  = wm_robust_hints();
		$item = new WeatherMapNode();
		$item->owner = new stdClass();
		$item->owner->dsinfocache = [5 => []];

		try {
			$GLOBALS['__test_config_options']['dsstats_enable'] = 'on';
			$enabled = (new WeatherMapDataSource_dsstats())->ReadData('dsstats:5:traffic_in:traffic_out', $map, $item);

			$GLOBALS['__test_config_options']['dsstats_enable'] = '';
			$disabled = (new WeatherMapDataSource_dsstats())->ReadData('dsstats:5:traffic_in:traffic_out', $map, $item);
		} finally {
			$GLOBALS['__test_config_options'] = $options;
		}

		expect($enabled[IN])->toBe('10')->and($enabled[OUT])->toBe('20')
			->and($disabled[IN])->toBeNull()->and($disabled[OUT])->toBeNull()
			->and($queried)->toBe(1);
	});

	it('queues a missing wm value under its RRD file name', function (): void {
		$inserted = [];
		$GLOBALS['__test_db_fetch_assoc_prepared'] = fn () => [];
		$GLOBALS['__test_db_fetch_cell_prepared']  = fn ($sql) => str_contains($sql, 'data_source_path') ? '<path_rra>/edge_traffic_in_5.rrd' : '';
		$GLOBALS['__test_db_execute_prepared']     = function ($sql, $params) use (&$inserted) {
			$inserted[] = $params;

			return true;
		};

		$map  = wm_robust_hints();
		$item = new WeatherMapNode();
		$item->owner = new stdClass();
		$item->owner->dsinfocache = [5 => []];

		(new WeatherMapDataSource_dsstats())->ReadData('dsstats:wm:5:traffic_in:traffic_out', $map, $item);

		expect($inserted)->toBe([
			['<path_rra>/edge_traffic_in_5.rrd', 'traffic_in', '5'],
			['<path_rra>/edge_traffic_in_5.rrd', 'traffic_out', '5'],
		]);
	});
});
