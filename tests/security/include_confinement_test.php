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
 * INCLUDE reads only .conf files from the plugin's configs directory or from
 * the directory of the map being read. Nothing else in the engine is loaded,
 * so refusals reach the cacti_log() stub.
 */

function wm_test_include_confinement_directory(): string {
		$dir = sys_get_temp_dir() . '/wm-include-' . bin2hex(random_bytes(6));
		mkdir($dir);
		$GLOBALS['__wm_include_confinement_cleanup'][] = $dir;

		return $dir;

}

function wm_test_include_confinement_write(string $path, string $text): string {
		file_put_contents($path, $text);
		$GLOBALS['__wm_include_confinement_cleanup'][] = $path;

		return $path;

}

function wm_test_include_confinement_read(string $input): WeatherMap {
		$map = new WeatherMap();
		$map->ReadConfig($input);
	
		return $map;

}

function wm_test_include_confinement_log(): string {
		return implode("\n", $GLOBALS['__test_cacti_log']);

}

/**
 * Run ReadConfig (and optional WriteConfig) in a clean PHP process without editor functions loaded.
 *
 * @param string      $input     Config path or raw config text.
 * @param string|null $writePath Optional config path to attempt WriteConfig() against.
 *
 * @return array{title:string,included_files:array,include_directives:array,refused_includes:array,warncount:int,log:string,write_ok:?bool}
 */
function wm_test_include_confinement_subprocess(string $input, ?string $writePath = null): array {
		$plugin = dirname(__DIR__, 2);
		$script = tempnam(sys_get_temp_dir(), 'wm-inc-sub-');
		file_put_contents($script, '<?php
require ' . var_export(__DIR__ . '/../bootstrap-unit.php', true) . ';
require_once ' . var_export($plugin . '/lib/WeatherMap.class.php', true) . ';
chdir(' . var_export($plugin, true) . ');
$GLOBALS["__test_cacti_log"] = [];
$GLOBALS["weathermap_warncount"] = 0;
$map = new WeatherMap();
$map->ReadConfig(' . var_export($input, true) . ');
$writeOk = null;
$wp = ' . var_export($writePath, true) . ';
if ($wp !== null) {
	$writeOk = $map->WriteConfig($wp);
}
echo json_encode([
	"title" => $map->title,
	"included_files" => $map->included_files,
	"include_directives" => $map->include_directives,
	"refused_includes" => $map->refused_includes,
	"warncount" => $GLOBALS["weathermap_warncount"],
	"log" => implode("\n", $GLOBALS["__test_cacti_log"]),
	"write_ok" => $writeOk,
]);
');
		try {
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>/dev/null', $lines, $status);
			expect($status)->toBe(0);
			$data = json_decode(implode("\n", $lines), true);
			expect($data)->toBeArray();
			return $data;
		} finally {
			@unlink($script);
		}
}

beforeEach(function () {
	$GLOBALS['__wm_include_confinement_cleanup'] = [];

		$this->plugin = dirname(__DIR__, 2);
		$this->cwd    = getcwd();
		chdir($this->plugin);
		require_once $this->plugin . '/setup.php';
		require_once $this->plugin . '/lib/WeatherMap.class.php';
		$GLOBALS['__test_cacti_log']     = [];
		$GLOBALS['weathermap_warncount'] = 0;
	
});

function wm_test_include_confinement_remove(string $path): void {
	if (is_link($path) || is_file($path)) {
		unlink($path);
	} elseif (is_dir($path)) {
		foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
			wm_test_include_confinement_remove($path . '/' . $entry);
		}
		rmdir($path);
	}
}

afterEach(function () {
		foreach (array_reverse($GLOBALS['__wm_include_confinement_cleanup'] ?? []) as $path) {
			wm_test_include_confinement_remove($path);
		}
		$GLOBALS['__wm_include_confinement_cleanup'] = [];

		chdir($this->cwd);
	
});

it('include next to the map is honoured', function () {
		$dir = wm_test_include_confinement_directory();
		wm_test_include_confinement_write($dir . '/shared.conf', "TITLE From shared include\n");
		$root = wm_test_include_confinement_write($dir . '/map.conf', "WIDTH 200\nHEIGHT 200\nINCLUDE $dir/shared.conf\n");

		$map = wm_test_include_confinement_read($root);

		expect($map->title)->toBe('From shared include');
		expect($map->included_files)->toBe([$dir . '/shared.conf']);
		expect($GLOBALS['weathermap_warncount'])->toBe(0);
	
});

it('relative include inside plugin configs is honoured', function () {
		$name = 'wm-include-' . bin2hex(random_bytes(6)) . '.conf';
		wm_test_include_confinement_write($this->plugin . '/configs/' . $name, "TITLE From configs\n");
		$root = wm_test_include_confinement_write(wm_test_include_confinement_directory() . '/map.conf', "INCLUDE configs/$name\n");

		$map = wm_test_include_confinement_read($root);

		expect($map->title)->toBe('From configs');
		expect($GLOBALS['weathermap_warncount'])->toBe(0);
	
});

it('include outside the allowed directories is refused', function () {
		$outside = wm_test_include_confinement_directory();
		wm_test_include_confinement_write($outside . '/other.conf', "TITLE Outside\n");
		$root = wm_test_include_confinement_write(wm_test_include_confinement_directory() . '/map.conf', "TITLE Inside\nINCLUDE $outside/other.conf\n");

		$res = wm_test_include_confinement_subprocess($root);

		expect($res['title'])->toBe('Inside');
		expect($res['included_files'])->toBe([]);
		expect($res['warncount'])->toBe(1);
		expect($res['log'])->toContain('INCLUDE');
		expect($res['log'])->toContain('configs directory');
		// The directive is kept so that saving the map does not drop it silently.
		expect($res['include_directives'])->toBe(["$outside/other.conf"]);
	
});

it('include that climbs out of the map directory is refused', function () {
		$parent = wm_test_include_confinement_directory();
		$child  = $parent . '/maps';
		mkdir($child);
		$this->cleanup[] = $child;
		wm_test_include_confinement_write($parent . '/above.conf', "TITLE Above\n");
		$root = wm_test_include_confinement_write($child . '/map.conf', "TITLE Inside\nINCLUDE $child/../above.conf\n");

		$map = wm_test_include_confinement_read($root);

		expect($map->title)->toBe('Inside');
		expect($GLOBALS['weathermap_warncount'])->toBe(1);
	
});

it('include without conf extension is refused', function () {
		$dir = wm_test_include_confinement_directory();
		wm_test_include_confinement_write($dir . '/notes.txt', "TITLE Not a map file\n");
		$root = wm_test_include_confinement_write($dir . '/map.conf', "TITLE Inside\nINCLUDE $dir/notes.txt\n");

		$map = wm_test_include_confinement_read($root);

		expect($map->title)->toBe('Inside');
		expect($GLOBALS['weathermap_warncount'])->toBe(1);
		expect(wm_test_include_confinement_log())->not->toContain('Not a map file');
	
});

it('symlinked include leaving the directory is refused', function () {
		$outside = wm_test_include_confinement_directory();
		$target  = wm_test_include_confinement_write($outside . '/target.conf', "TITLE Through a link\n");
		$dir     = wm_test_include_confinement_directory();
		symlink($target, $dir . '/alias.conf');
		$this->cleanup[] = $dir . '/alias.conf';
		$root = wm_test_include_confinement_write($dir . '/map.conf', "TITLE Inside\nINCLUDE $dir/alias.conf\n");

		$map = wm_test_include_confinement_read($root);

		expect($map->title)->toBe('Inside');
		expect($GLOBALS['weathermap_warncount'])->toBe(1);
	
});

it('config text includes only from plugin configs', function () {
		$name = 'wm-include-' . bin2hex(random_bytes(6)) . '.conf';
		wm_test_include_confinement_write($this->plugin . '/configs/' . $name, "TITLE From configs\n");
		$elsewhere = wm_test_include_confinement_write(wm_test_include_confinement_directory() . '/elsewhere.conf', "TITLE Elsewhere\n");

		$honoured = wm_test_include_confinement_read("WIDTH 100\nINCLUDE configs/$name\n");
		expect($honoured->title)->toBe('From configs');
		expect($GLOBALS['weathermap_warncount'])->toBe(0);

		// A config fragment has no directory of its own, so only configs/ applies.
		$refused = wm_test_include_confinement_read("WIDTH 100\nINCLUDE $elsewhere\n");
		expect($refused->title)->not->toBe('Elsewhere');
		expect($GLOBALS['weathermap_warncount'])->toBe(1);
	
});

it('map with a skipped include is not saved', function () {
		$outside = wm_test_include_confinement_directory();
		wm_test_include_confinement_write($outside . '/shared.conf', "TITLE Outside\n");
		$root   = wm_test_include_confinement_write(wm_test_include_confinement_directory() . '/map.conf', "INCLUDE $outside/shared.conf\nTITLE Inside\n");
		$before = file_get_contents($root);

		$res = wm_test_include_confinement_subprocess($root, $root);

		expect($res['refused_includes'])->toBe(["$outside/shared.conf"]);
		expect($res['write_ok'])->toBeFalse();
		expect(file_get_contents($root))->toBe($before);
		expect($res['log'])->toContain('Not saving the map');
	
});

it('map with a missing include can still be saved', function () {
		$dir  = wm_test_include_confinement_directory();
		$root = wm_test_include_confinement_write($dir . '/map.conf', "INCLUDE $dir/missing.conf\nTITLE Inside\n");

		$map = wm_test_include_confinement_read($root);

		expect($map->refused_includes)->toBe([]);
		$this->cleanup[] = $dir . '/.weathermap-config.lock';
		expect($map->WriteConfig($root))->toBeTrue();
		expect(file_get_contents($root))->toContain("INCLUDE $dir/missing.conf");
	
});

it('missing include still reports not found', function () {
		$dir  = wm_test_include_confinement_directory();
		$root = wm_test_include_confinement_write($dir . '/map.conf', "INCLUDE $dir/missing.conf\n");

		$res = wm_test_include_confinement_subprocess($root);

		expect($res['warncount'])->toBe(1);
		expect($res['log'])->toContain('not found');
	
});
