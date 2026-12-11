<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

require_once __DIR__ . '/../Helpers/DataSourceHarness.php';
require_once dirname(__DIR__, 2) . '/lib/datasources/WeatherMapDataSource_cacti.php';
require_once dirname(__DIR__, 2) . '/lib/datasources/WeatherMapDataSource_wmdata.php';
require_once dirname(__DIR__, 2) . '/lib/datasources/WeatherMapDataSource_mrtg.php';
require_once dirname(__DIR__, 2) . '/lib/datasources/WeatherMapDataSource_tabfile.php';

/**
 * Build an item for the MRTG reader, which reads its match hints from the item.
 *
 * @return object
 */
function wm_test_hinted_item() {
	return new class {
		public $name = 'testitem';

		public function get_hint($name) {
			return '';
		}
	};
}

describe('datasource ReadData runs without a fatal error', function () {
	it('cacti datasource returns a three element array', function () {
		$ds   = new WeatherMapDataSource_cacti();
		$map  = new stdClass();
		$item = wm_test_item();

		$result = $ds->ReadData('cacti:123', $map, $item);

		expect($result)->toBeArray()->toHaveCount(3);
	});

	it('wmdata datasource reads a value out of its tab separated file', function () {
		$datafile = tempnam(sys_get_temp_dir(), 'wmdata');
		file_put_contents($datafile, "othername\t1\t2\nmyname\t100\t200\n");

		$ds   = new WeatherMapDataSource_wmdata();
		$map  = new stdClass();
		$item = wm_test_item();

		$result = $ds->ReadData('wmdata:' . $datafile . ':myname', $map, $item);

		unlink($datafile);

		expect($result)->toBeArray()->toHaveCount(3);
		expect($result[IN])->toEqual('100');
		expect($result[OUT])->toEqual('200');
		expect($result[2])->toBeGreaterThan(0);
	});

	it('wmdata datasource returns nulls when the named value is absent', function () {
		$datafile = tempnam(sys_get_temp_dir(), 'wmdata');
		file_put_contents($datafile, "othername\t1\t2\n");

		$ds   = new WeatherMapDataSource_wmdata();
		$map  = new stdClass();
		$item = wm_test_item();

		$result = $ds->ReadData('wmdata:' . $datafile . ':missing', $map, $item);

		unlink($datafile);

		expect($result[IN])->toBeNull();
		expect($result[OUT])->toBeNull();
	});

	it('wmdata datasource survives a target naming a file that is not there', function () {
		$ds   = new WeatherMapDataSource_wmdata();
		$map  = new stdClass();
		$item = wm_test_item();

		$result = $ds->ReadData('wmdata:/nonexistent/path/file.txt:name', $map, $item);

		expect($result)->toBeArray()->toHaveCount(3);
		expect($result[IN])->toBeNull();
	});

	it('wmdata Recognise accepts a wmdata target and rejects others', function () {
		$ds = new WeatherMapDataSource_wmdata();

		expect($ds->Recognise('wmdata:/tmp/file.txt:name'))->toBeTrue();
		expect($ds->Recognise('cacti:123'))->toBeFalse();
	});

	it('mrtg datasource reads a local file', function () {
		$base = tempnam(sys_get_temp_dir(), 'wmmrtg');
		$file = $base . '.html';
		file_put_contents($file, "<!-- cuin d 5 -->\n<!-- cuout d 6 -->\n");

		$ds   = new WeatherMapDataSource_mrtg();
		$map  = new stdClass();
		$item = wm_test_hinted_item();

		$result = $ds->ReadData($file, $map, $item);

		unlink($file);
		unlink($base);

		expect($result[IN])->toEqual(40)
			->and($result[OUT])->toEqual(48);
	});

	it('tabfile datasource reads a local file', function () {
		$base = tempnam(sys_get_temp_dir(), 'wmtab');
		$file = $base . '.txt';
		file_put_contents($file, "testitem\t1\t2\n");

		$ds   = new WeatherMapDataSource_tabfile();
		$map  = new stdClass();
		$item = wm_test_item();

		$result = $ds->ReadData($file, $map, $item);

		unlink($file);
		unlink($base);

		expect($result[IN])->toEqual('1')
			->and($result[OUT])->toEqual('2');
	});

	it('file datasources refuse URL targets so the poller cannot be used for SSRF', function () {
		$map  = new stdClass();
		$item = wm_test_hinted_item();
		$mrtg = 'data://text/plain,' . rawurlencode('<!-- cuin d 5 -->') . '.html';
		$tab  = 'data://text/plain,' . rawurlencode("testitem\t1\t2") . '.txt';

		$ds = new WeatherMapDataSource_mrtg();
		expect($ds->ReadData($mrtg, $map, $item)[IN])->toBeNull();

		$ds = new WeatherMapDataSource_tabfile();
		expect($ds->ReadData($tab, $map, $item)[IN])->toBeNull();

		expect(wm_is_local_target_path('https://10.0.0.5/x.html'))->toBeFalse()
			->and(wm_is_local_target_path('php://filter/resource=/etc/passwd.txt'))->toBeFalse()
			->and(wm_is_local_target_path('\\\\10.0.0.5\\share\\core.html'))->toBeFalse()
			->and(wm_is_local_target_path('//10.0.0.5/share/core.txt'))->toBeFalse()
			->and(wm_is_local_target_path("/tmp/a\0.txt"))->toBeFalse()
			->and(wm_is_local_target_path('C:\\mrtg\\core.html'))->toBeTrue()
			->and(wm_is_local_target_path('/var/www/mrtg/core.html'))->toBeTrue();
	});
});
