<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2026 The Cacti Group, Inc.                                |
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
*/

function wm_test_node_cache_e2e_remove(string $path): void {
	if (is_dir($path) && !is_link($path)) {
		chmod($path, 0700);

		foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
			wm_test_node_cache_e2e_remove($path . '/' . $entry);
		}

		rmdir($path);
	} elseif (is_link($path) || file_exists($path)) {
		unlink($path);
	}
}

function wm_test_node_cache_e2e_scratch_dir(): string {
	$dir = sys_get_temp_dir() . '/wm-node-cache-e2e-' . bin2hex(random_bytes(6));
	mkdir($dir, 0700, true);
	$GLOBALS['__wm_node_cache_e2e_cleanup'][] = $dir;

	return $dir;
}

function wm_test_node_cache_e2e_draw_map(string $dir): WeatherMap {
	$plugin = dirname(__DIR__, 2);
	chdir($plugin);
	require_once dirname(__DIR__) . '/bootstrap-unit.php';
	require_once $plugin . '/lib/WeatherMap.class.php';

	$config = $dir . '/e2e.conf';
	file_put_contents($config, "WIDTH 200\nHEIGHT 100\n\nNODE A\n\tLABEL Alpha\n\tPOSITION 40 50\n\nNODE B\n\tLABEL Beta\n\tPOSITION 160 50\n\nLINK AB\n\tNODES A B\n");

	$map = new WeatherMap();
	expect($map->ReadConfig($config))->toBeTrue();

	ob_start();

	try {
		$map->DrawMap($dir . '/e2e.png');
	} finally {
		ob_end_clean();
	}

	expect($dir . '/e2e.png')->toBeFile();

	return $map;
}

function wm_test_node_cache_e2e_write(WeatherMap $map, string $cachedir): void {
	foreach (['A', 'B'] as $name) {
		expect($map->nodes[$name]->image)->toBeInstanceOf(GdImage::class);
		$map->nodes[$name]->update_cache($cachedir, $map->configfile);
	}
}

beforeEach(function () {
	$this->cwd                              = getcwd();
	$GLOBALS['__wm_node_cache_e2e_cleanup'] = [];
});

afterEach(function () {
	foreach (array_reverse($GLOBALS['__wm_node_cache_e2e_cleanup'] ?? []) as $path) {
		wm_test_node_cache_e2e_remove($path);
	}
	$GLOBALS['__wm_node_cache_e2e_cleanup'] = [];
	chdir($this->cwd);
});

it('rendered nodes are cached under version one names and stale versions are pruned', function () {
	$work     = wm_test_node_cache_e2e_scratch_dir();
	$cachedir = wm_test_node_cache_e2e_scratch_dir();
	$outside  = wm_test_node_cache_e2e_scratch_dir();
	$map      = wm_test_node_cache_e2e_draw_map($work);

	$kept = 'node_' . str_repeat('c', 32) . '.png';
	file_put_contents($cachedir . '/node_v2_' . str_repeat('a', 64) . '.png', 'stale');
	file_put_contents($cachedir . '/' . $kept, 'current version, other node');
	file_put_contents($cachedir . '/notes.txt', 'unrelated');
	file_put_contents($outside . '/target.png', 'keep');
	symlink($outside . '/target.png', $cachedir . '/node_v3_0b.png');

	wm_test_node_cache_e2e_write($map, $cachedir);

	foreach (['A', 'B'] as $name) {
		$legacy = $cachedir . '/node_' . md5($map->configfile . '/' . $name) . '.png'; // NOSONAR: the version 1 file name
		expect($cachedir . '/' . wm_node_cache_name($map->configfile, $name))->toBe($legacy);
		expect(getimagesize($legacy)[2])->toBe(IMAGETYPE_PNG);
	}

	expect($cachedir . '/node_v2_' . str_repeat('a', 64) . '.png')->not->toBeFile();
	expect($cachedir . '/' . $kept)->toBeFile();
	expect($cachedir . '/notes.txt')->toBeFile();
	expect(is_link($cachedir . '/node_v3_0b.png'))->toBeTrue();
	expect(file_get_contents($outside . '/target.png'))->toBe('keep');

	// The prune runs once per directory per process, not on every node write.
	file_put_contents($cachedir . '/node_v2_0c.png', 'stale');
	wm_test_node_cache_e2e_write($map, $cachedir);
	expect($cachedir . '/node_v2_0c.png')->toBeFile();

	$names  = array_values(array_diff((array) scandir($cachedir), ['.', '..']));
	$cached = array_values(array_filter($names, fn (string $file): bool => wm_node_cache_version($file) === WM_NODE_CACHE_VERSION));
	sort($cached);
	$expected = [$kept, wm_node_cache_name($map->configfile, 'A'), wm_node_cache_name($map->configfile, 'B')];
	sort($expected);
	expect($cached)->toBe($expected);
});

it('unremovable stale file is reported and nodes still cached', function () {
	if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
		test()->markTestSkipped('root ignores directory permissions');
	}

	$work     = wm_test_node_cache_e2e_scratch_dir();
	$cachedir = wm_test_node_cache_e2e_scratch_dir();
	$stale    = $cachedir . '/node_v2_0a.png';
	file_put_contents($stale, 'stale');

	// Run in a fresh PHP process so prior editor tests cannot define show_editor_startpage() or suppress wm_warn().
	$plugin = dirname(__DIR__, 2);
	$script = $work . '/run-unremovable.php';
	$code   = '<?php '
		. 'chdir(' . var_export($plugin, true) . '); '
		. 'require ' . var_export(dirname(__DIR__) . '/bootstrap-unit.php', true) . '; '
		. 'require ' . var_export($plugin . '/lib/WeatherMap.class.php', true) . '; '
		. '$GLOBALS["__test_cacti_log"] = []; '
		. '$GLOBALS["weathermap_error_suppress"] = []; '
		. '$conf = ' . var_export($work . '/e2e.conf', true) . '; '
		. 'file_put_contents($conf, "WIDTH 200\nHEIGHT 100\n\nNODE A\n\tLABEL Alpha\n\tPOSITION 40 50\n\nNODE B\n\tLABEL Beta\n\tPOSITION 160 50\n\nLINK AB\n\tNODES A B\n"); '
		. '$map = new WeatherMap(); '
		. 'if (!$map->ReadConfig($conf)) { exit(2); } '
		. 'ob_start(); $map->DrawMap(' . var_export($work . '/e2e.png', true) . '); ob_end_clean(); '
		. 'chmod(' . var_export($cachedir, true) . ', 0500); '
		. 'set_error_handler(static fn (): bool => true); '
		. 'try { $map->nodes["A"]->update_cache(' . var_export($cachedir, true) . ', $map->configfile); } '
		. 'finally { restore_error_handler(); } '
		. 'chmod(' . var_export($cachedir, true) . ', 0700); '
		. '$map->nodes["B"]->update_cache(' . var_export($cachedir, true) . ', $map->configfile); '
		. 'echo json_encode(["log" => $GLOBALS["__test_cacti_log"], "b" => wm_node_cache_name($map->configfile, "B")]);';
	file_put_contents($script, $code);

	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $output, $status);
	expect($status)->toBe(0);
	$payload = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

	expect($stale)->toBeFile();
	expect(array_filter($payload['log'], fn (string $line): bool => str_contains($line, 'Failed to remove stale node cache file ' . $stale)))->toHaveCount(1);
	expect($cachedir . '/' . $payload['b'])->toBeFile();
});
