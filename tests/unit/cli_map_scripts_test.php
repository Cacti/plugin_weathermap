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
 * Run a command line script on a map in a separate Cacti tree.
 *
 * @param string   $script  File name in cli/.
 * @param string   $config  Input map.
 * @param string[] $options Extra command line options.
 *
 * @return array{0: WeatherMap, 1: string} The written map and the script's output.
 */
function wm_test_cli_map_script(string $script, string $config, array $options = []): array {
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
		'INSERT INTO snmp_query VALUES (7)',
		"INSERT INTO host_snmp_cache VALUES (1, 7, 'ifName', 'Gi0/3', '3'), (1, 7, 'ifSpeed', '1000000000', '3')",
	];

	$check = '<?php require ' . var_export($plugin . '/tests/bootstrap-unit.php', true) . ';'
		. '$config["base_path"] = ' . var_export($root, true) . '; $config["rra_path"] = ' . var_export($root . '/rra', true) . ';'
		. '$GLOBALS["__test_config_options"]["path_rrdtool"] = PHP_BINARY;'
		. '$db = new PDO("sqlite::memory:"); $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);'
		. 'foreach (' . var_export($setup, true) . ' as $sql) $db->exec($sql);'
		. '$rows = static function ($sql, $params) use ($db) { $query = $db->prepare($sql); $query->execute($params); return $query->fetchAll(PDO::FETCH_ASSOC); };'
		. '$GLOBALS["__test_db_fetch_row_prepared"] = static fn ($sql, $params) => $rows($sql, $params)[0] ?? [];'
		. '$GLOBALS["__test_db_fetch_cell_prepared"] = static fn ($sql, $params) => ($row = $rows($sql, $params)) ? reset($row[0]) : "";'
		. 'require ' . var_export($plugin . '/setup.php', true) . ';';

	file_put_contents($root . '/include/cli_check.php', $check);
	copy($plugin . '/cli/' . $script, $root . '/plugins/weathermap/cli/' . $script);
	file_put_contents($root . '/in.conf', $config);

	$command = array_merge([PHP_BINARY, '-d', 'display_errors=1', $root . '/plugins/weathermap/cli/' . $script, '--input=' . $root . '/in.conf', '--output=' . $root . '/out.conf'], $options);
	exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $lines, $status);
	$output = implode("\n", $lines);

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
		''           => '8*dsstats:501:traffic_in:traffic_out',
		'-'          => '-8*dsstats:501:traffic_in:traffic_out',
		'gauge:'     => 'dsstats:501:traffic_in:traffic_out',
		'-gauge:'    => '-dsstats:501:traffic_in:traffic_out',
		'scale:0.5:' => '0.500000*dsstats:501:traffic_in:traffic_out',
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
	expect($output)->toContain('5 rrd-based targets, 5 were actually converted.');
});

it('loads the data source plugins from another working directory', function () {
	chdir($this->root);
	$map = new WeatherMap;

	expect($map->datasourceclasses)->toHaveKey('WeatherMapDataSource_rrd');
	expect($map->plugins['data']['WeatherMapDataSource_rrd'])->toBeInstanceOf(WeatherMapDataSource::class);
});
