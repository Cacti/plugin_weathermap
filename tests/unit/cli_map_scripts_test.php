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

/**
 * Run cacti-integrate.php and convert-to-dsstats.php as programs, with the
 * Cacti tables they read held in SQLite, and check the map they write.
 */

/**
 * Run a command line script in a separate Cacti tree, from in.conf to out.conf.
 *
 * @param string   $script  File name in cli/.
 * @param string[] $options Extra command line options.
 *
 * @return array{0: int, 1: string} The exit code and the script's output.
 */
function wm_test_run_cli_script(string $script, array $options = []): array {
	$plugin = dirname(__DIR__, 2);
	$root   = test()->root;
	$setup  = [
		'CREATE TABLE host (id INTEGER, description TEXT, hostname TEXT)',
		'CREATE TABLE data_template (id INTEGER, hash TEXT)',
		'CREATE TABLE data_local (id INTEGER, data_template_id INTEGER, host_id INTEGER, snmp_query_id INTEGER, snmp_index TEXT)',
		'CREATE TABLE data_template_data (id INTEGER, local_data_id INTEGER, data_source_path TEXT)',
		'CREATE TABLE data_template_rrd (id INTEGER, local_data_id INTEGER)',
		'CREATE TABLE graph_templates_item (id INTEGER, local_graph_id INTEGER, task_item_id INTEGER)',
		'CREATE TABLE snmp_query (id INTEGER)',
		'CREATE TABLE host_snmp_cache (host_id INTEGER, snmp_query_id INTEGER, field_name TEXT, field_value TEXT, snmp_index TEXT)',
		"INSERT INTO host VALUES (1, 'edge-1', '192.0.2.1'), (2, 'edge-2', '192.0.2.2')",
		"INSERT INTO data_template VALUES (41, 'fd841e8bb822927289b7acbc031f3d7e')",
		"INSERT INTO data_local VALUES (501, 41, 1, 7, '3')",
		"INSERT INTO data_template_data VALUES (1, 501, '<path_rra>/1/501.rrd')",
		'INSERT INTO data_template_rrd VALUES (601, 501)',
		'INSERT INTO graph_templates_item VALUES (1, 701, 601)',
		"INSERT INTO data_local VALUES (502, 41, 1, 7, '4')",
		"INSERT INTO data_template_data VALUES (2, 502, '<path_rra>/1/502.rrd')",
		"INSERT INTO host_snmp_cache VALUES (1, 7, 'ifName', 'Gi0/4', '4')",
		'INSERT INTO snmp_query VALUES (7)',
		"INSERT INTO host_snmp_cache VALUES (1, 7, 'ifName', 'Gi0/3', '3'), (1, 7, 'ifSpeed', '1000000000', '3')",
	];

	$check = '<?php require ' . var_export($plugin . '/tests/bootstrap-unit.php', true) . ';'
		. '$config["base_path"] = ' . var_export($root, true) . '; $config["rra_path"] = ' . var_export($root . '/rra', true) . ';'
		. '$GLOBALS["__test_config_options"]["path_rrdtool"] = PHP_BINARY;'
		. '$db = new PDO("sqlite::memory:"); $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);'
		. 'foreach (' . var_export($setup, true) . ' as $sql) $db->exec($sql);'
		. '$rows = static function ($sql, $params) use ($db) { $query = $db->prepare($sql); $query->execute($params); return $query->fetchAll(PDO::FETCH_ASSOC); };'
		. '$GLOBALS["__test_db_fetch_assoc"] = static fn () => [["data_source_stats_hourly_last"]];'
		. '$GLOBALS["__test_db_fetch_row_prepared"] = static fn ($sql, $params) => $rows($sql, $params)[0] ?? [];'
		. '$GLOBALS["__test_db_fetch_cell_prepared"] = static fn ($sql, $params) => ($row = $rows($sql, $params)) ? reset($row[0]) : "";'
		. 'require ' . var_export($plugin . '/setup.php', true) . ';';

	file_put_contents($root . '/include/cli_check.php', $check);
	copy($plugin . '/cli/' . $script, $root . '/plugins/weathermap/cli/' . $script);

	$command = array_merge([PHP_BINARY, '-d', 'display_errors=1', $root . '/plugins/weathermap/cli/' . $script, '--input=' . $root . '/in.conf', '--output=' . $root . '/out.conf'], $options);
	exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $lines, $status);

	return [$status, implode("\n", $lines)];
}

/**
 * Run a command line script on a map and read the map it writes.
 *
 * @param string   $script  File name in cli/.
 * @param string   $config  Input map.
 * @param string[] $options Extra command line options.
 *
 * @return array{0: WeatherMap, 1: string} The written map and the script's output.
 */
function wm_test_cli_map_script(string $script, string $config, array $options = []): array {
	$root = test()->root;
	file_put_contents($root . '/in.conf', $config);
	[$status, $output] = wm_test_run_cli_script($script, $options);

	expect($status)->toBe(0, $output);
	expect($output)->not->toContain('Warning:');

	$map = new WeatherMap;
	expect($map->ReadConfig($root . '/out.conf'))->toBeTrue();

	return [$map, $output];
}

beforeEach(function () {
	if (!extension_loaded('pdo_sqlite')) {
		test()->markTestSkipped('The Cacti tables of the scripts are held in pdo_sqlite.');
	}

	$plugin    = dirname(__DIR__, 2);
	$this->cwd = getcwd();
	chdir($plugin);
	require_once 'setup.php';
	require_once 'lib/WeatherMap.class.php';
	$this->root = sys_get_temp_dir() . '/wm-cli-' . bin2hex(random_bytes(6));
	mkdir($this->root . '/plugins/weathermap/cli', 0700, true);
	mkdir($this->root . '/include');
	symlink($plugin . '/lib', $this->root . '/plugins/weathermap/lib');
	copy($plugin . '/INFO', $this->root . '/plugins/weathermap/INFO');
});

afterEach(function () {
	chdir($this->cwd);

	foreach (array_merge(glob($this->root . '/plugins/weathermap/cli/*') ?: [], glob($this->root . '/include/*') ?: [], glob($this->root . '/{*,.*}.{conf,lock}', GLOB_BRACE) ?: []) as $file) {
		unlink($file);
	}

	unlink($this->root . '/plugins/weathermap/lib');
	unlink($this->root . '/plugins/weathermap/INFO');

	foreach (['/plugins/weathermap/cli', '/plugins/weathermap', '/plugins', '/include', ''] as $directory) {
		rmdir($this->root . $directory);
	}
});

it('fills in the device address, graph links and targets of a map', function (array $options, string $target) {
	[$map] = wm_test_cli_map_script('cacti-integrate.php',
		"NODE a\n POSITION 10 10\n SET hostname edge-1\nNODE b\n POSITION 90 90\n SET address 192.0.2.2\nLINK a-b\n NODES a b\n SET out_interface Gi0/3\n", $options);

	expect($map->nodes['a']->get_hint('cacti_id'))->toBe('1');
	expect($map->nodes['a']->get_hint('address'))->toBe('192.0.2.1');
	expect($map->nodes['b']->get_hint('hostname'))->toBe('edge-2');
	expect(array_column($map->links['a-b']->targets, 4))->toBe([str_replace('ROOT', $this->root, $target)]);
	expect($map->links['a-b']->infourl[IN])->toContain('local_graph_id=701');
	expect($map->links['a-b']->overliburl[OUT][0])->toContain('graph_image.php?local_graph_id=701');
})->with([
	'default' => [[], 'ROOT/rra/1/501.rrd:traffic_in:traffic_out'],
	'rrdtool' => [['--target-rrdtool'], 'ROOT/rra/1/501.rrd:traffic_in:traffic_out'],
	'dsstats' => [['--target-dsstats'], '8*dsstats:501:traffic_in:traffic_out'],
]);

it('converts rrdtool targets to dsstats targets with the same multiplier', function () {
	$rrd    = $this->root . '/rra/1/501.rrd:traffic_in:traffic_out';
	$config = "NODE a\n POSITION 10 10\nNODE b\n POSITION 90 90\n";
	$expect = [
		''                   => '8*dsstats:501:traffic_in:traffic_out',
		'-'                  => '-8*dsstats:501:traffic_in:traffic_out',
		'gauge:'             => 'dsstats:501:traffic_in:traffic_out',
		'-gauge:'            => '-dsstats:501:traffic_in:traffic_out',
		'scale:0.5:'         => '0.5*dsstats:501:traffic_in:traffic_out',
		'scale:0.000000125:' => '0.000000125*dsstats:501:traffic_in:traffic_out',
		'-scale:0.1:'        => '-0.1*dsstats:501:traffic_in:traffic_out',
	];

	foreach (array_keys($expect) as $index => $prefix) {
		$config .= "LINK l$index\n NODES a b\n TARGET $prefix$rrd\n";
	}

	[$map, $output] = wm_test_cli_map_script('convert-to-dsstats.php', $config);
	$written        = [];

	foreach (array_keys($expect) as $index => $prefix) {
		$written[$prefix] = $map->links['l' . $index]->targets[0][4];
	}

	expect($written)->toBe($expect);
	expect($output)->toContain('7 rrd-based targets, 7 were actually converted.');
});

it('converts dsstats targets back to rrdtool targets', function () {
	$names  = ':traffic_in:traffic_out';
	$rrd    = $this->root . '/rra/1/501.rrd' . $names;
	$expect = [
		'8*dsstats:501' . $names           => $rrd,
		'-8*dsstats:501' . $names          => '-' . $rrd,
		'dsstats:501' . $names             => 'gauge:' . $rrd,
		'-dsstats:last:501' . $names       => '-gauge:' . $rrd,
		'8*dsstats:wm:501' . $names        => $rrd,
		'0.000000125*dsstats:501' . $names => 'scale:0.000000125:' . $rrd,
		'-0.5*dsstats:501' . $names        => '-scale:0.5:' . $rrd,
		// These have no counterpart: another statistic, an unknown data source, no DSStats.
		'8*dsstats:dailypeak:501' . $names => '8*dsstats:dailypeak:501' . $names,
		'8*dsstats:999' . $names            => '8*dsstats:999' . $names,
		'static:1M:2M'                      => 'static:1M:2M',
	];
	$config = "NODE a\n POSITION 10 10\nNODE b\n POSITION 90 90\n";

	foreach (array_keys($expect) as $index => $target) {
		$config .= "LINK l$index\n NODES a b\n TARGET $target\n";
	}

	[$map, $output] = wm_test_cli_map_script('convert-to-dsstats.php', $config, ['--reverse']);

	expect(array_values(array_map(static fn ($link) => $link->targets[0][4], array_filter($map->links, static fn ($link) => isset($link->a)))))->toBe(array_values($expect));
	expect($output)->toContain('9 DSStats-based targets, 7 were actually converted.');

	// A map that reads another statistic by default has no counterpart either.
	[$map] = wm_test_cli_map_script('convert-to-dsstats.php', "SET dsstats_default_type dailyaverage\n" . $config, ['--reverse']);
	expect($map->links['l0']->targets[0][4])->toBe('8*dsstats:501' . $names);
});

it('replaces the targets of a link with --overwrite-targets and adds a graph link once', function () {
	$graph  = '/cacti/graph_image.php?local_graph_id=9';
	$config = "NODE a\n POSITION 10 10\n SET hostname edge-1\nNODE b\n POSITION 90 90\nLINK a-b\n NODES a b\n SET out_interface Gi0/3\n OVERLIBGRAPH $graph\n TARGET 8*dsstats:501:traffic_in:traffic_out\nLINK lost\n NODES a b\n SET out_interface Gi0/9\n TARGET static:1M:2M\n BANDWIDTH 5M\n"
		. "LINK part\n NODES a b\n SET out_interface Gi0/3:::Gi0/9\n TARGET static:3M:4M static:5M:6M\n BANDWIDTH 7M\n";

	for ($run = 1; $run <= 2; $run++) {
		[$map]  = wm_test_cli_map_script('cacti-integrate.php', $config, ['--overwrite-targets']);
		$config = (string) file_get_contents($this->root . '/out.conf');

		expect(array_column($map->links['a-b']->targets, 4))->toBe([$this->root . '/rra/1/501.rrd:traffic_in:traffic_out']);

		foreach ([IN, OUT] as $direction) {
			expect($map->links['a-b']->overliburl[$direction])->toHaveCount(2);
			expect($map->links['a-b']->overliburl[$direction][0])->toBe($graph);
		}

		// A data source is missing for these links, so they stay complete.
		expect(array_column($map->links['lost']->targets, 4))->toBe(['static:1M:2M'])
			->and($map->links['lost']->max_bandwidth_in)->toEqual(5000000);
		expect(array_column($map->links['part']->targets, 4))->toBe(['static:3M:4M', 'static:5M:6M'])
			->and($map->links['part']->max_bandwidth_in)->toEqual(7000000);
	}
});

it('leaves a kept link as it is and keeps a bandwidth when Cacti has no speed', function () {
	$config = "NODE a\n POSITION 10 10\n SET hostname edge-1\nNODE b\n POSITION 90 90\nLINK part\n NODES a b\n SET out_interface Gi0/3:::Gi0/9\n TARGET static:3M:4M\n BANDWIDTH 7M\n INFOURL /mine\n"
		. "LINK slow\n NODES a b\n SET out_interface Gi0/4\n TARGET static:1M:2M\n BANDWIDTH 5M 6M\n WIDTH 9\nLINK both\n NODES a b\n SET out_interface Gi0/3:::Gi0/4\n BANDWIDTH 8M\n"
		. "LINK half\n NODES a b\n SET out_interface Gi0/3:::Gi0/9\n BANDWIDTH 8M\n WIDTH 9\n";

	[$map] = wm_test_cli_map_script('cacti-integrate.php', $config, ['--overwrite-targets', '--speed-width-map']);
	$part  = $map->links['part'];
	$slow  = $map->links['slow'];

	expect(array_column($part->targets, 4))->toBe(['static:3M:4M'])
		->and($part->infourl[IN])->toBe('/mine')
		->and($part->overliburl)->toBe([IN => [], OUT => []])
		->and($part->max_bandwidth_in)->toEqual(7000000);
	expect(array_column($slow->targets, 4))->toBe([$this->root . '/rra/1/502.rrd:traffic_in:traffic_out'])
		->and([$slow->max_bandwidth_in, $slow->max_bandwidth_out])->toEqual([5000000, 6000000])
		->and($slow->width)->toEqual(9);

	// The speed of one interface is not the speed of the link.
	expect($map->links['both']->targets)->toHaveCount(2)
		->and($map->links['both']->max_bandwidth_in)->toEqual(8000000);
	expect($map->links['half']->targets)->toHaveCount(1)
		->and($map->links['half']->max_bandwidth_in)->toEqual(8000000)
		->and($map->links['half']->width)->toEqual(9);
});

it('converts to the last value when the map reads averages or peaks by default', function (string $default, string $type) {
	$rrd    = $this->root . '/rra/1/501.rrd:traffic_in:traffic_out';
	$header = "SET dsstats_default_type $default\nNODE a\n POSITION 10 10\nNODE b\n POSITION 90 90\nLINK l\n NODES a b\n TARGET ";

	[$map] = wm_test_cli_map_script('convert-to-dsstats.php', $header . $rrd . "\n");
	$target = $map->links['l']->targets[0][4];
	expect($target)->toBe("8*dsstats:{$type}501:traffic_in:traffic_out");

	[$map] = wm_test_cli_map_script('convert-to-dsstats.php', $header . $target . "\n", ['--reverse']);
	expect($map->links['l']->targets[0][4])->toBe($rrd);
})->with([
	'average'    => ['dailyaverage', 'last:'],
	'peak'       => ['weeklypeak', 'last:'],
	'last value' => ['last', ''],
	'wm'         => ['wm', ''],
]);

it('stops without a readable input file and leaves the output file alone', function (string $script, string $input) {
	file_put_contents($this->root . '/out.conf', "NODE kept\n POSITION 10 10\n");

	if ($input === 'unreadable') {
		file_put_contents($this->root . '/in.conf', "NODE a\n POSITION 10 10\n");
		chmod($this->root . '/in.conf', 0);

		if (is_readable($this->root . '/in.conf')) {
			test()->markTestSkipped('This user can read every file.');
		}
	}

	[$status, $output] = wm_test_run_cli_script($script);

	expect($status)->toBe(1);
	expect($output)->toContain('Could not read configuration from ' . $this->root . '/in.conf')->not->toContain('Wrote');
	expect(file_get_contents($this->root . '/out.conf'))->toBe("NODE kept\n POSITION 10 10\n");
})->with(['cacti-integrate.php', 'convert-to-dsstats.php', 'map-tidyup.php'])->with(['missing', 'unreadable']);

it('reads a map file for a command line script', function () {
	$map = new WeatherMap;
	expect(weathermap_read_input_map($map, $this->root . '/in.conf'))->toBeFalse();
	expect(weathermap_read_input_map($map, $this->root))->toBeFalse();

	file_put_contents($this->root . '/in.conf', "NODE a\n POSITION 10 10\n");
	expect(weathermap_read_input_map($map, $this->root . '/in.conf'))->toBeTrue();
	expect($map->nodes)->toHaveKey('a');
});

it('loads the data source plugins from another working directory', function () {
	chdir($this->root);
	$map = new WeatherMap;

	expect($map->datasourceclasses)->toHaveKey('WeatherMapDataSource_rrd');
	expect($map->plugins['data']['WeatherMapDataSource_rrd'])->toBeInstanceOf(WeatherMapDataSource::class);
});
