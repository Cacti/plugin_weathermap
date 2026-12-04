<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

require_once __DIR__ . '/../Helpers/DataSourceHarness.php';
require_once dirname(__DIR__, 2) . '/lib/WeatherMapBase.class.php';
require_once dirname(__DIR__, 2) . '/lib/datasources/WeatherMapDataSource_fping.php';

describe('fping -C summaries', function (): void {
	beforeEach(function (): void {
		$this->map    = new WeatherMapBase();
		$this->item   = new WeatherMapBase();
		$this->source = new WeatherMapDataSource_fping();
		$this->source->Init($this->map);
		$this->source->fping_cmd = tempnam(sys_get_temp_dir(), 'wm-fping-');
	});

	afterEach(function (): void {
		unlink($this->source->fping_cmd);
	});

	it('reads the matching summary through the datasource', function (string $target, int $count, string $output, array $data, array $notes): void {
		// fping writes its summary to stderr, even when all probes time out.
		file_put_contents($this->source->fping_cmd, "#!/bin/sh\nprintf '%s' " . escapeshellarg($output) . " >&2\n");
		chmod($this->source->fping_cmd, 0700);
		$this->map->add_hint('fping_ping_count', $count);

		expect($this->source->ReadData('fping:' . $target, $this->map, $this->item))->toBe($data)
			->and($this->item->notes)->toBe($notes);
	})->with([
		'mixed replies using the default five probes' => ['router.test', 0,
			"other.test : 1 2 3 4 5\nrouter.test   :  12.50  -  0.00\t-  2.50\n",
			[5.0, 40, 0], ['fping_min' => '0.00', 'fping_max' => '12.50']],
		'IPv6 target with a single zero-time reply and no final newline' => ['2001:db8::1', 1,
			'2001:db8::1 : 0.00', [0.0, 0, 0], ['fping_min' => '0.00', 'fping_max' => '0.00']],
		'fractional average and loss' => ['router.test', 8, 'router.test : 1.25 1.25 - 1.25 1.25 1.25 1.25 1.25',
			[1.25, 12.5, 0], ['fping_min' => '1.25', 'fping_max' => '1.25']],
		'all probes lost' => ['router.test', 3, "router.test : - - -\n",
			[0, 100, 0], ['fping_min' => 999999, 'fping_max' => 0]],
		'last complete matching summary wins' => ['router.test', 2,
			"router.test : 4 8\nrouter.test : 1 3\nrouter.test : 9\n",
			[2.0, 0, 0], ['fping_min' => '1', 'fping_max' => '3']],
		'long summary' => ['router.test', 1024, 'router.test : ' . str_repeat('1.25 ', 1024),
			[1.25, 0, 0], ['fping_min' => '1.25', 'fping_max' => '1.25']],
		'foreign and malformed summaries' => ['router.test', 2,
			"routerXtest : 1 2\nrouter.test : 2\nrouter.test : 1 2 3\nrouter.test : 1 bad\n",
			[null, null, 0], []],
		'empty output' => ['router.test', 2, '', [null, null, 0], []],
	]);
});
