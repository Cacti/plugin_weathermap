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

/*
 * The helpers behind the editor and INCLUDE hardening, run in the main test
 * process. tests/Security/EditorConfigHardeningTest.php and
 * IncludeConfinementTest.php drive the same code through the editor actions
 * and the config reader.
 */

beforeAll(function (): void {
	$plugin = dirname(__DIR__, 2);

	require_once $plugin . '/setup.php';
	require_once $plugin . '/lib/WeatherMap.class.php';
	require_once $plugin . '/lib/editor.inc.php';
});

beforeEach(function (): void {
	// The map reader loads its data source plugins relative to the plugin directory.
	$this->cwd = getcwd();
	chdir(dirname(__DIR__, 2));
});

afterEach(function (): void {
	chdir($this->cwd);
	$GLOBALS['__test_request']         = [];
	$GLOBALS['__test_nfilter_request'] = [];
});

it('accepts only one-word node names without quotes, markup or backslashes', function (mixed $name, bool $valid): void {
	expect(wm_editor_valid_node_name($name))->toBe($valid);
})->with([
	['core-1', true],
	['site_é.2', true],
	['core"1', false],
	["core'1", false],
	['core<b>', false],
	['core\\1', false],
	["core\n1", false],
	["core\t1", false],
	['core 1', false],
	['core:N', false],
	['', false],
	[null, false],
	[['core'], false],
]);

it('removes line breaks from editor text and file names', function (): void {
	expect(wm_editor_sanitize_string("Core\r\nEdge"))->toBe('CoreEdge')
		->and(wm_editor_sanitize_uri("images/a.png\nb.png"))->toBe('images/a.pngb.png')
		->and(wm_editor_sanitize_uri('a%0D%0Ab.png'))->toBe('ab.png')
		->and(wm_editor_sanitize_file("output/core.html\nx.html", ['html']))->toBe('output/core.htmlx.html');
});

it('explains a skipped INCLUDE only for maps that have one', function (): void {
	$clean = new WeatherMap();
	expect(wm_editor_skipped_include_notice($clean))->toBe('');

	$skipped = new WeatherMap();
	$skipped->refused_includes = ['/elsewhere/<b>.conf'];
	$notice = wm_editor_skipped_include_notice($skipped);

	expect(wm_editor_skipped_include_text())->toContain('INCLUDE')
		->and($notice)->toContain("id='wm-skipped-include'")
		->and($notice)->toContain(html_escape(wm_editor_skipped_include_text()))
		->and($notice)->not->toContain('<b>');

	// The editor page prints the notice for the map it loaded.
	expect(file_get_contents(dirname(__DIR__, 2) . '/weathermap-cacti-plugin-editor.php'))->toContain('wm_editor_skipped_include_notice($map)');

	// The editor script gets the same text for a refused save.
	ob_start();
	getEditorJs();
	$script = ob_get_clean();
	expect($script)->toContain('"skippedInclude":' . json_encode(wm_editor_skipped_include_text(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
});

it('accepts a bandwidth only when it is the whole value', function (): void {
	expect(wm_editor_validate_bandwidth('100M'))->toBeTrue()
		->and(wm_editor_validate_bandwidth('1.5G'))->toBeTrue()
		->and(wm_editor_validate_bandwidth("100M\n"))->toBeFalse()
		->and(wm_editor_validate_bandwidth('100M 10M'))->toBeFalse();
});

it('applies a listed style choice and ignores any other value', function (): void {
	$map = new WeatherMap();
	$map->ReadConfig("NODE a\n POSITION 10 10\nNODE b\n POSITION 50 50\nLINK l\n NODES a b\n");
	$rows = [['link', 'arrowstyle', 'mapstyle_arrowstyle', ['classic', 'compact']], ['link', 'overlibwidth', 'mapstyle_linkwidth', 'int']];

	$GLOBALS['__test_request'] = ['mapstyle_arrowstyle' => "compact\nSET x 1", 'mapstyle_linkwidth' => '0'];
	handle_inheritance($map, $rows);
	expect($map->links['DEFAULT']->arrowstyle)->toBe('classic');

	$GLOBALS['__test_request'] = ['mapstyle_arrowstyle' => 'compact', 'mapstyle_linkwidth' => '250px'];
	handle_inheritance($map, $rows);
	expect($map->links['DEFAULT']->arrowstyle)->toBe('compact')
		->and($map->links['DEFAULT']->overlibwidth)->toBe(250)
		->and($map->links['l']->arrowstyle)->toBe('compact');
});

it('escapes link end names in the editor JSON', function (): void {
	$map = new WeatherMap();
	$map->ReadConfig("NODE a\"<i>\n POSITION 10 10\nNODE b\n POSITION 50 50\nLINK l\n NODES a\"<i> b\n");
	$json = $map->links['l']->asJSON();

	expect($json)->toContain('"a":' . js_escape('a"<i>') . ',')
		->and($json)->toContain('"b":' . js_escape('b') . ',')
		->and($json)->not->toContain('<');
});

it('allows INCLUDE only for .conf files in configs/ or beside the map', function (): void {
	$dir = sys_get_temp_dir() . '/wm-include-helper-' . bin2hex(random_bytes(6));
	$out = sys_get_temp_dir() . '/wm-include-helper-' . bin2hex(random_bytes(6));
	mkdir($dir);
	mkdir($out);
	$inConfigs = dirname(__DIR__, 2) . '/configs/wm-include-helper-' . bin2hex(random_bytes(6)) . '.conf';
	$files     = [$dir . '/map.conf', $dir . '/beside.conf', $dir . '/beside.txt', $out . '/other.conf', $inConfigs];

	try {
		foreach ($files as $file) {
			file_put_contents($file, "WIDTH 100\n");
		}

		$map = new WeatherMap();
		$map->ReadConfig($dir . '/map.conf');

		expect($map->include_allowed($dir . '/beside.conf'))->toBeTrue()
			->and($map->include_allowed($inConfigs))->toBeTrue()
			->and($map->include_allowed($dir . '/beside.txt'))->toBeFalse()
			->and($map->include_allowed($out . '/other.conf'))->toBeFalse()
			->and($map->include_allowed($dir . '/missing.conf'))->toBeFalse();

		// An existing include that is skipped blocks saving; the map file is left as it was.
		$refused = $dir . '/refused.conf';
		file_put_contents($refused, "INCLUDE " . $out . "/other.conf\nTITLE Root\n");
		$files[] = $refused;
		$GLOBALS['weathermap_error_suppress'] = [''];
		$blocked = new WeatherMap();
		$blocked->ReadConfig($refused);
		expect($blocked->refused_includes)->toBe([$out . '/other.conf'])
			->and($blocked->WriteConfig($refused))->toBeFalse()
			->and(file_get_contents($refused))->toBe("INCLUDE " . $out . "/other.conf\nTITLE Root\n");
		$GLOBALS['weathermap_error_suppress'] = [];

		$fragment = new WeatherMap();
		$fragment->ReadConfig("WIDTH 100\nHEIGHT 100\n");

		expect($fragment->include_allowed($inConfigs))->toBeTrue()
			->and($fragment->include_allowed($dir . '/beside.conf'))->toBeFalse();
	} finally {
		foreach ($files as $file) {
			if (is_file($file)) {
				unlink($file);
			}
		}

		rmdir($dir);
		rmdir($out);
	}
});
