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
 * Editor output and editor saves: link endpoint names stay inside their
 * JavaScript strings, and a value entered in the editor stays on its own
 * configuration line.
 */

define('wm_test_editor_config_hardening_ODD_NODE', 'core"<i>x</i>');
define('wm_test_editor_config_hardening_INJECTED', "\nSET wm_injected 1\n");
define('wm_test_editor_config_hardening_INJECTED_TABS', "\nSET\twm_injected\t1\n");

function wm_test_editor_config_hardening_map(): WeatherMap {
		$map          = new WeatherMap;
		$map->context = 'editor';
		expect($map->ReadConfig(test()->file))->toBeTrue();
	
		return $map;

}

function wm_test_editor_config_hardening_request(string $action, array $extra = []): void {
		$map                       = wm_test_editor_config_hardening_map();
		$GLOBALS['__test_request'] = array_merge([
			'action'          => $action,
			'history_id'      => str_repeat('a', 32),
			'config_revision' => WeathermapConfig\snapshotRevision($map->config_revision, $map->config_dependencies, $map->config_root_identity),
		], $extra);
		http_response_code(200);

}

function wm_test_editor_config_hardening_assertNotInjected(): void {
		$text = file_get_contents(test()->file);
	
		expect($text)->not->toMatch('/^\s*SET\s+wm_injected/m');
		expect(wm_test_editor_config_hardening_map()->get_hint('wm_injected'))->toBeNull();

}

function wm_test_editor_config_hardening_styleForm(WeatherMap $map): array {
		return [
			'mapstyle_htmlstyle'    => $map->htmlstyle,
			'mapstyle_keystyle'     => 'classic',
			'mapstyle_linklabels'   => $map->links['DEFAULT']->labelstyle,
			'mapstyle_linkwidth'    => (string) $map->links['DEFAULT']->overlibwidth,
			'mapstyle_linkheight'   => (string) $map->links['DEFAULT']->overlibheight,
			'mapstyle_arrowstyle'   => $map->links['DEFAULT']->arrowstyle,
			'mapstyle_nodefont'     => (string) $map->nodes['DEFAULT']->labelfont,
			'mapstyle_nodewidth'    => (string) $map->nodes['DEFAULT']->overlibwidth,
			'mapstyle_nodeheight'   => (string) $map->nodes['DEFAULT']->overlibheight,
			'mapstyle_defaultwidth' => (string) $map->links['DEFAULT']->width,
		];

}

function wm_test_editor_config_hardening_setStyle(array $changes): void {
		wm_test_editor_config_hardening_request('set_map_style', array_merge(wm_test_editor_config_hardening_styleForm(wm_test_editor_config_hardening_map()), $changes));
		$GLOBALS['__test_nfilter_request'] = ['mapstyle_legendfont' => (string) wm_test_editor_config_hardening_map()->keyfont];
		setMapStyle(test()->file);
		expect(http_response_code())->toBe(200);

}

function wm_test_editor_config_hardening_nodeForm(array $changes = []): array {
		return array_merge(['node_name' => 'a', 'node_new_name' => 'a', 'node_label' => 'A', 'node_infourl' => '',
			'node_hover' => '', 'node_x' => 40, 'node_y' => 50, 'node_iconfilename' => '--NONE--'], $changes);

}

function wm_test_editor_config_hardening_mapTextFields(): array {
		return ['title' => ['map_title'], 'legend' => ['map_legend'], 'timestamp' => ['map_stamp']];

}

function wm_test_editor_config_hardening_mapWithSkippedInclude(): string {
		$outside = sys_get_temp_dir() . '/wm-editor-outside-' . bin2hex(random_bytes(6)) . '.conf';
		file_put_contents($outside, "NODE proto\n LABEL Shared\n");
		file_put_contents(test()->file, "INCLUDE $outside\nNODE a\n TEMPLATE proto\n POSITION 40 50\n");
		// The skipped INCLUDE and the template it would define are expected warnings.
		$GLOBALS['weathermap_error_suppress'] = ['', 'WMWARN40'];
	
		return $outside;

}

function wm_test_editor_config_hardening_unsafeNodeNames(): array {
		return [
			'double quote' => ['core"1'],
			'single quote' => ["core'1"],
			'markup'       => ['core<b>'],
			'backslash'    => ['core\\1'],
			'newline'      => ['core' . wm_test_editor_config_hardening_INJECTED],
			'tab'          => ["core\t1"],
			'empty'        => [''],
			'compass colon' => ['core:N'],
		];

}

beforeEach(function () {
		$this->cwd = getcwd();
		chdir(dirname(__DIR__, 2));
		require_once 'setup.php';
		require_once 'lib/WeatherMap.class.php';
		require_once 'lib/editor.inc.php';
		require_once 'lib/editor.actions.php';
		$this->directory = sys_get_temp_dir() . '/wm-editor-hardening-' . bin2hex(random_bytes(6));
		mkdir($this->directory);
		$this->file = $this->directory . '/map.conf';
		file_put_contents($this->file, "WIDTH 600\nHEIGHT 300\nNODE a\n LABEL A\n POSITION 40 50\nNODE b\n LABEL B\n POSITION 200 100\nLINK a-b\n NODES a b\n");
		session_start();
		$_SESSION                          = [];
		$_SERVER['REQUEST_METHOD']         = 'POST';
		$GLOBALS['__test_nfilter_request'] = [];
	
});

afterEach(function () {
		foreach (glob($this->directory . '/{*,.*}', GLOB_BRACE) as $file) {
			if (is_file($file) || is_link($file)) {
				unlink($file);
			}
		}

		rmdir($this->directory);
		$history = WeathermapEditorHistory\storagePath();

		if (is_file($history) || is_link($history)) {
			unlink($history);
		}

		session_destroy();
		$GLOBALS['weathermap_error_suppress'] = [];
		chdir($this->cwd);
	
});

it('link endpoint names stay inside their script strings', function () {
		$node = wm_test_editor_config_hardening_ODD_NODE;
		file_put_contents($this->file, "NODE $node\n POSITION 40 50\nNODE b\n POSITION 200 100\nLINK l1\n NODES $node b\n");
		$link = wm_test_editor_config_hardening_map()->links['l1'];

		foreach ([$link->asJS(), $link->asJSON()] as $script) {
			expect($script)->toContain(js_escape($node));
			expect($script)->not->toContain('<');
			expect($script)->not->toContain('"<');
		}

		expect($link->asJS())->toContain('a:' . js_escape($node) . ',');
		expect($link->asJSON())->toContain('"a":' . js_escape($node) . ',');
		expect($link->asJSON())->toContain('"b":' . js_escape('b') . ',');
	
});

it('key style accepts only the styles the parser reads', function () {
		wm_test_editor_config_hardening_setStyle(['mapstyle_keystyle' => 'vertical']);
		expect(file_get_contents($this->file))->toContain('KEYSTYLE  DEFAULT vertical');
		expect(wm_test_editor_config_hardening_map()->keystyle['DEFAULT'])->toBe('vertical');

		wm_test_editor_config_hardening_setStyle(['mapstyle_keystyle' => 'TAGS']);
		expect(wm_test_editor_config_hardening_map()->keystyle['DEFAULT'])->toBe('tags');

		wm_test_editor_config_hardening_setStyle(['mapstyle_keystyle' => 'classic' . wm_test_editor_config_hardening_INJECTED]);
		wm_test_editor_config_hardening_assertNotInjected();
		expect(wm_test_editor_config_hardening_map()->keystyle['DEFAULT'])->toBe('tags');

		wm_test_editor_config_hardening_setStyle(['mapstyle_keystyle' => 'sideways']);
		expect(wm_test_editor_config_hardening_map()->keystyle['DEFAULT'])->toBe('tags');
	
});

it('link label and arrow styles accept only their choices', function () {
		wm_test_editor_config_hardening_setStyle(['mapstyle_linklabels' => 'bits', 'mapstyle_arrowstyle' => 'compact']);
		expect(wm_test_editor_config_hardening_map()->links['DEFAULT']->labelstyle)->toBe('bits');
		expect(wm_test_editor_config_hardening_map()->links['DEFAULT']->arrowstyle)->toBe('compact');

		wm_test_editor_config_hardening_setStyle(['mapstyle_linklabels' => 'percent' . wm_test_editor_config_hardening_INJECTED, 'mapstyle_arrowstyle' => 'classic' . wm_test_editor_config_hardening_INJECTED]);
		wm_test_editor_config_hardening_assertNotInjected();
		expect(wm_test_editor_config_hardening_map()->links['DEFAULT']->labelstyle)->toBe('bits');
		expect(wm_test_editor_config_hardening_map()->links['DEFAULT']->arrowstyle)->toBe('compact');
	
});

it('map file names stay on one line', function () {
		wm_test_editor_config_hardening_request('set_map_properties', ['map_title' => 'Core', 'map_legend' => 'Load', 'map_stamp' => 'Updated',
			'map_htmlfile' => 'output/core.html' . wm_test_editor_config_hardening_INJECTED_TABS . 'x.html', 'map_pngfile' => 'core%0ASET%09wm_injected%091%0A.png',
			'map_width' => 600, 'map_height' => 300, 'map_bgfile' => 'images/backgrounds/blueboard1024.png' . wm_test_editor_config_hardening_INJECTED_TABS . 'b.png',
			'map_linkdefaultbwin' => '100M', 'map_linkdefaultbwout' => '100M']);
		setMapProperties($this->file);

		// The joined background name does not exist, so this save is refused; nothing may be added either way.
		wm_test_editor_config_hardening_assertNotInjected();

		// A line break inside an existing image name is dropped and the joined name is saved.
		wm_test_editor_config_hardening_request('set_map_properties', ['map_title' => 'Core', 'map_legend' => 'Load', 'map_stamp' => 'Updated',
			'map_htmlfile' => "output/co\nre.html", 'map_pngfile' => 'output/co%0Are.png', 'map_width' => 600, 'map_height' => 300,
			'map_bgfile' => "images/backgrounds/blue\r\nboard1024.png", 'map_linkdefaultbwin' => '100M', 'map_linkdefaultbwout' => '100M']);
		setMapProperties($this->file);

		expect(http_response_code())->toBe(200);
		$map = wm_test_editor_config_hardening_map();
		expect($map->htmloutputfile)->toBe('output/core.html');
		expect($map->imageoutputfile)->toBe('output/core.png');
		expect($map->background)->toBe('images/backgrounds/blueboard1024.png');
	
});

it('node label and icon stay on one line', function () {
		wm_test_editor_config_hardening_request('set_node_properties', wm_test_editor_config_hardening_nodeForm(['node_label' => 'A' . wm_test_editor_config_hardening_INJECTED]));
		setNodeProperties($this->file);

		expect(http_response_code())->toBe(200);
		wm_test_editor_config_hardening_assertNotInjected();
		expect(wm_test_editor_config_hardening_map()->nodes['a']->label)->toBe('ASET wm_injected 1');

		wm_test_editor_config_hardening_request('set_node_properties', wm_test_editor_config_hardening_nodeForm(['node_iconfilename' => "images/backgrounds/blue\nboard1024.png"]));
		setNodeProperties($this->file);

		expect(http_response_code())->toBe(200);
		expect(wm_test_editor_config_hardening_map()->nodes['a']->iconfile)->toBe('images/backgrounds/blueboard1024.png');
	
});

it('link bandwidth stays on one line', function () {
		$form = ['link_name' => 'a-b', 'link_width' => 7, 'link_infourl' => '', 'link_hover' => '', 'link_commentin' => '', 'link_commentout' => '',
			'link_commentposin' => 95, 'link_commentposout' => 5, 'link_target' => '', 'viastyle' => 'curved'];
		wm_test_editor_config_hardening_request('set_link_properties', $form + ['link_bandwidth_in' => '20M', 'link_bandwidth_out' => '30M']);
		setLinkProperties($this->file);
		expect(http_response_code())->toBe(200);
		expect(wm_test_editor_config_hardening_map()->links['a-b']->max_bandwidth_in_cfg)->toBe('20M');

		wm_test_editor_config_hardening_request('set_link_properties', $form + ['link_bandwidth_in' => "100M\n", 'link_bandwidth_out' => "100M\n"]);
		setLinkProperties($this->file);

		$link = wm_test_editor_config_hardening_map()->links['a-b'];
		expect($link->max_bandwidth_in_cfg)->toBe('20M');
		expect($link->max_bandwidth_out_cfg)->toBe('30M');
		expect(file_get_contents($this->file))->not->toMatch('/^\s*100M\s*$/m');
	
});

it('map with a skipped include is not rewritten', function () {
		$outside = wm_test_editor_config_hardening_mapWithSkippedInclude();

		try {
			$before = file_get_contents($this->file);
			wm_test_editor_config_hardening_request('set_node_properties', wm_test_editor_config_hardening_nodeForm(['node_label' => 'Edited']));
			setNodeProperties($this->file);

			expect(http_response_code())->toBe(422);
			expect(file_get_contents($this->file))->toBe($before);
		} finally {
			unlink($outside);
		}
	
});

it('map with a skipped include still loads for actions that do not save', function () {
		$outside = wm_test_editor_config_hardening_mapWithSkippedInclude();

		try {
			// Editor settings and the image library load the map with the page token but never save it.
			wm_test_editor_config_hardening_request('editor_settings');
			$map          = new WeatherMap;
			$map->context = 'editor';

			expect(wm_editor_read_config($map, $this->file, true))->toBeTrue();
			expect(http_response_code())->toBe(200);
			expect($map->refused_includes)->toBe([$outside]);
			expect(wm_editor_skipped_include_notice($map))->toContain('wm-skipped-include');
		} finally {
			unlink($outside);
		}
	
});

it('copying a map with a skipped include is refused cleanly', function () {
		$outside = wm_test_editor_config_hardening_mapWithSkippedInclude();
		$copy    = $this->directory . '/copy.conf';

		try {
			$GLOBALS['mapdir']         = $this->directory;
			$GLOBALS['__test_request'] = ['sourcemap' => 'map.conf'];
			http_response_code(200);

			expect(newMapCopy($copy))->toBeFalse();
			expect(http_response_code())->toBe(422);
			expect($copy)->not->toBeFile();
		} finally {
			unlink($outside);
		}
	
});

it('colour save on a map with a skipped include explains the refusal', function () {
		$outside = wm_test_editor_config_hardening_mapWithSkippedInclude();

		try {
			$before = file_get_contents($this->file);
			wm_test_editor_config_hardening_request('set_map_colours');
			$GLOBALS['__test_nfilter_request'] = ['config_revision' => $GLOBALS['__test_request']['config_revision'], 'colours_json' => '{}'];
			ob_start();
			wm_editor_colours($this->file, 'set_map_colours');
			$reply = json_decode(ob_get_clean(), true);

			expect(http_response_code())->toBe(422);
			expect($reply['error'])->toBe(wm_editor_skipped_include_text());
			expect(file_get_contents($this->file))->toBe($before);
		} finally {
			unlink($outside);
		}
	
});

it('link comments stay on one line', function () {
		wm_test_editor_config_hardening_request('set_link_properties', ['link_name' => 'a-b', 'link_width' => 7, 'link_infourl' => '', 'link_hover' => '',
			'link_commentin' => 'in' . wm_test_editor_config_hardening_INJECTED, 'link_commentout' => 'out' . wm_test_editor_config_hardening_INJECTED, 'link_commentposin' => 95,
			'link_commentposout' => 5, 'link_target' => '', 'link_bandwidth_in' => '100M', 'link_bandwidth_out' => '100M', 'viastyle' => 'curved']);
		setLinkProperties($this->file);

		expect(http_response_code())->toBe(200);
		wm_test_editor_config_hardening_assertNotInjected();
		expect(wm_test_editor_config_hardening_map()->links['a-b']->comments[IN])->toBe('inSET wm_injected 1');
	
});

it('rename still accepts ordinary node names', function () {
		wm_test_editor_config_hardening_request('set_node_properties', wm_test_editor_config_hardening_nodeForm(['node_new_name' => 'core-1.site_é']));
		setNodeProperties($this->file);

		expect(http_response_code())->toBe(200);
		$map = wm_test_editor_config_hardening_map();
		expect($map->nodes)->toHaveKey('core-1.site_é');
		expect($map->links['a-b']->a->name)->toBe('core-1.site_é');
	
});

it('map text stays on one line', function (string $field) {
	$form = [
		'map_title' => 'Core', 'map_legend' => 'Load', 'map_stamp' => 'Updated',
		'map_htmlfile' => '', 'map_pngfile' => '', 'map_width' => 600, 'map_height' => 300,
		'map_bgfile' => '--NONE--', 'map_linkdefaultbwin' => '100M', 'map_linkdefaultbwout' => '100M',
	];
	$form[$field] = 'Core' . wm_test_editor_config_hardening_INJECTED . "\r";
	wm_test_editor_config_hardening_request('set_map_properties', $form);
	setMapProperties($this->file);

	expect(http_response_code())->toBe(200);
	wm_test_editor_config_hardening_assertNotInjected();
	$map = wm_test_editor_config_hardening_map();
	expect(['map_title' => $map->title, 'map_legend' => $map->keytext['DEFAULT'], 'map_stamp' => $map->stamptext][$field])
		->toBe('CoreSET wm_injected 1');
})->with(wm_test_editor_config_hardening_mapTextFields());

it('rename refuses unsafe node names', function (string $name) {
	wm_test_editor_config_hardening_request('set_node_properties', wm_test_editor_config_hardening_nodeForm(['node_new_name' => $name]));
	setNodeProperties($this->file);

	wm_test_editor_config_hardening_assertNotInjected();
	$map = wm_test_editor_config_hardening_map();
	expect($map->nodes)->toHaveKey('a')
		->and($map->nodes)->not->toHaveKey($name)
		->and($map->links['a-b']->a->name)->toBe('a');
})->with(wm_test_editor_config_hardening_unsafeNodeNames());
