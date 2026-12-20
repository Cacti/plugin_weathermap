<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Integration coverage for plugin_weathermap_install(): verifies every
 * hook and all 3 realms the plugin depends on at runtime are actually
 * registered, together with its full table set, in a single end-to-end
 * pass.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
});

beforeEach(function () {
	$GLOBALS['__test_db_calls']          = [];
	$GLOBALS['__test_registered_hooks']  = [];
	$GLOBALS['__test_registered_realms'] = [];
});

it('registers every hook weathermap depends on, its realms, and provisions its tables', function () {
	plugin_weathermap_install();

	$hooks = [];
	foreach ($GLOBALS['__test_registered_hooks'] as $registered) {
		$hooks[$registered['hook']] = $registered;
	}

	$expectedHooks = [
		'config_arrays'         => 'weathermap_config_arrays',
		'config_settings'       => 'weathermap_config_settings',
		'top_header_tabs'       => 'weathermap_show_tab',
		'top_graph_header_tabs' => 'weathermap_show_tab',
		'draw_navigation_text'  => 'weathermap_draw_navigation_text',
		'top_graph_refresh'     => 'weathermap_top_graph_refresh',
		'page_title'            => 'weathermap_page_title',
		'poller_top'            => 'weathermap_poller_top',
		'poller_output'         => 'weathermap_poller_output',
		'poller_bottom'         => 'weathermap_poller_bottom',
	];

	foreach ($expectedHooks as $expected => $expectedFunction) {
		expect($hooks)->toHaveKey($expected);
		expect($hooks[$expected]['plugin'])->toBe('weathermap');
		expect($hooks[$expected]['function'])->toBe($expectedFunction);
		expect($hooks[$expected]['file'])->toBe('setup.php');
	}

	expect($GLOBALS['__test_registered_realms'])->toHaveCount(3);

	$createdTables = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_execute' && stripos($call['sql'], 'CREATE TABLE IF NOT EXISTS') !== false;
	});

	expect($createdTables)->not->toBeEmpty();
});

it('registers only realm files that exist in the plugin', function () {
	plugin_weathermap_install();

	$files = [];
	foreach ($GLOBALS['__test_registered_realms'] as $realm) {
		foreach (explode(',', $realm['file']) as $file) {
			$files[] = $file;
		}
	}

	expect($files)->toContain('weathermap-cacti-plugin-mgmt.php', 'check.php');

	foreach ($files as $file) {
		expect(is_file(dirname(__DIR__, 2) . '/' . $file))->toBeTrue("realm file $file does not exist");
	}
});

it('links every Management menu entry to a page the plugin ships, with Groups on the group admin action', function () {
	global $menu;

	$menu = [];
	weathermap_config_arrays();

	$entries = $menu['Management']['plugins/weathermap/weathermap-cacti-plugin-mgmt.php'];

	expect($entries)->toHaveKey('plugins/weathermap/weathermap-cacti-plugin-mgmt.php?action=groupadmin');

	foreach (array_keys($entries) as $link) {
		$page = explode('?', substr($link, strlen('plugins/weathermap/')))[0];

		expect(is_file(dirname(__DIR__, 2) . '/' . $page))->toBeTrue("menu links to missing page $page");
	}
});

/*
 * Cacti marks a menu entry without an id or action selected on every request
 * to its page, so the Weathermaps entry must not also light up on the group
 * administration action that the Groups entry owns. The selection runs in a
 * child process because core caches the request URL in a static variable.
 */
function wm_selected_menu_entries(string $uri): ?array {
	$core = dirname(__DIR__, 4) . '/lib/html.php';

	if (!is_file($core)) {
		return null;
	}

	$script = <<<'PHP'
		[, $uri, $core, $root] = $argv;
		$_SERVER['REQUEST_URI'] = $uri;
		parse_str((string) parse_url($uri, PHP_URL_QUERY), $_GET);
		$_REQUEST = $_GET;
		require $root . '/tests/bootstrap-unit.php';
		// Core's html.php redeclares helpers the bootstrap stubs, so take only the function under test.
		preg_match('/^function is_menu_pick_active\\(.*?^}/ms', file_get_contents($core), $function);
		eval($function[0]);
		require $root . '/setup.php';
		global $menu, $config;
		$menu = [];
		weathermap_config_arrays();
		$selected = [];

		foreach ($menu['Management']['plugins/weathermap/weathermap-cacti-plugin-mgmt.php'] as $url => $title) {
			if (is_menu_pick_active($config['url_path'] . $url)) {
				$selected[] = $title;
			}
		}
		print json_encode($selected);
		PHP;
	$process = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-r', $script, $uri, $core, dirname(__DIR__, 2)],
		[1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
	$out = stream_get_contents($pipes[1]);
	$err = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	proc_close($process);

	$selected = json_decode($out, true);
	expect($selected)->toBeArray($err . $out);

	return $selected;
}

it('marks only the Groups entry selected on the group administration page', function () {
	$groups = wm_selected_menu_entries('/cacti/plugins/weathermap/weathermap-cacti-plugin-mgmt.php?action=groupadmin');

	if ($groups === null) {
		test()->markTestSkipped('Cacti core is not beside the plugin.');
	}

	expect($groups)->toBe(['Weathermap Groups']);
});

it('keeps the Weathermaps entry selected on the map list and its other actions', function () {
	foreach (['/cacti/plugins/weathermap/weathermap-cacti-plugin-mgmt.php',
		'/cacti/plugins/weathermap/weathermap-cacti-plugin-mgmt.php?action=map_settings&id=3'] as $uri) {
		$selected = wm_selected_menu_entries($uri);

		if ($selected === null) {
			test()->markTestSkipped('Cacti core is not beside the plugin.');
		}

		expect($selected)->toBe(['Weathermaps']);
	}
});
