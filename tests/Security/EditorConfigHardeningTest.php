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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Editor output and editor saves: link endpoint names stay inside their
 * JavaScript strings, and a value entered in the editor stays on its own
 * configuration line.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EditorConfigHardeningTest extends TestCase {
	/** A node name holding a quote and markup, which the config parser accepts. */
	private const ODD_NODE = 'core"<i>x</i>';

	/** The line each injection attempt tries to add; a harmless map hint. */
	private const INJECTED = "\nSET wm_injected 1\n";

	/** The same line without spaces, for fields that already drop spaces. */
	private const INJECTED_TABS = "\nSET\twm_injected\t1\n";

	private string $directory;
	private string $file;
	private string $cwd;

	protected function setUp(): void {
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
	}

	protected function tearDown(): void {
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
		chdir($this->cwd);
	}

	private function map(): WeatherMap {
		$map          = new WeatherMap;
		$map->context = 'editor';
		self::assertTrue($map->ReadConfig($this->file));

		return $map;
	}

	private function request(string $action, array $extra = []): void {
		$map                       = $this->map();
		$GLOBALS['__test_request'] = array_merge([
			'action'          => $action,
			'history_id'      => str_repeat('a', 32),
			'config_revision' => WeathermapConfig\snapshotRevision($map->config_revision, $map->config_dependencies, $map->config_root_identity),
		], $extra);
		http_response_code(200);
	}

	/** The saved file has no line that the injected value started. */
	private function assertNotInjected(): void {
		$text = file_get_contents($this->file);

		self::assertDoesNotMatchRegularExpression('/^\s*SET\s+wm_injected/m', $text);
		self::assertNull($this->map()->get_hint('wm_injected'));
	}

	/** @return array<string, string> The map style form as the editor posts it for this map. */
	private function styleForm(WeatherMap $map): array {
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

	private function setStyle(array $changes): void {
		$this->request('set_map_style', array_merge($this->styleForm($this->map()), $changes));
		$GLOBALS['__test_nfilter_request'] = ['mapstyle_legendfont' => (string) $this->map()->keyfont];
		setMapStyle($this->file);
		self::assertSame(200, http_response_code());
	}

	private function nodeForm(array $changes = []): array {
		return array_merge(['node_name' => 'a', 'node_new_name' => 'a', 'node_label' => 'A', 'node_infourl' => '',
			'node_hover' => '', 'node_x' => 40, 'node_y' => 50, 'node_iconfilename' => '--NONE--'], $changes);
	}

	public function testLinkEndpointNamesStayInsideTheirScriptStrings(): void {
		$node = self::ODD_NODE;
		file_put_contents($this->file, "NODE $node\n POSITION 40 50\nNODE b\n POSITION 200 100\nLINK l1\n NODES $node b\n");
		$link = $this->map()->links['l1'];

		foreach ([$link->asJS(), $link->asJSON()] as $script) {
			self::assertStringContainsString(js_escape($node), $script);
			self::assertStringNotContainsString('<', $script);
			self::assertStringNotContainsString('"<', $script);
		}

		self::assertStringContainsString('a:' . js_escape($node) . ',', $link->asJS());
		self::assertStringContainsString('"a":' . js_escape($node) . ',', $link->asJSON());
		self::assertStringContainsString('"b":' . js_escape('b') . ',', $link->asJSON());
	}

	public function testKeyStyleAcceptsOnlyTheStylesTheParserReads(): void {
		$this->setStyle(['mapstyle_keystyle' => 'vertical']);
		self::assertStringContainsString('KEYSTYLE  DEFAULT vertical', file_get_contents($this->file));
		self::assertSame('vertical', $this->map()->keystyle['DEFAULT']);

		$this->setStyle(['mapstyle_keystyle' => 'TAGS']);
		self::assertSame('tags', $this->map()->keystyle['DEFAULT']);

		$this->setStyle(['mapstyle_keystyle' => 'classic' . self::INJECTED]);
		$this->assertNotInjected();
		self::assertSame('tags', $this->map()->keystyle['DEFAULT']);

		$this->setStyle(['mapstyle_keystyle' => 'sideways']);
		self::assertSame('tags', $this->map()->keystyle['DEFAULT']);
	}

	public function testLinkLabelAndArrowStylesAcceptOnlyTheirChoices(): void {
		$this->setStyle(['mapstyle_linklabels' => 'bits', 'mapstyle_arrowstyle' => 'compact']);
		self::assertSame('bits', $this->map()->links['DEFAULT']->labelstyle);
		self::assertSame('compact', $this->map()->links['DEFAULT']->arrowstyle);

		$this->setStyle(['mapstyle_linklabels' => 'percent' . self::INJECTED, 'mapstyle_arrowstyle' => 'classic' . self::INJECTED]);
		$this->assertNotInjected();
		self::assertSame('bits', $this->map()->links['DEFAULT']->labelstyle);
		self::assertSame('compact', $this->map()->links['DEFAULT']->arrowstyle);
	}

	/** @return array<string, array{string}> */
	public static function mapTextFields(): array {
		return ['title' => ['map_title'], 'legend' => ['map_legend'], 'timestamp' => ['map_stamp']];
	}

	#[DataProvider('mapTextFields')]
	public function testMapTextStaysOnOneLine(string $field): void {
		$form = ['map_title' => 'Core', 'map_legend' => 'Load', 'map_stamp' => 'Updated', 'map_htmlfile' => '', 'map_pngfile' => '',
			'map_width' => 600, 'map_height' => 300, 'map_bgfile' => '--NONE--', 'map_linkdefaultbwin' => '100M', 'map_linkdefaultbwout' => '100M'];
		$form[$field] = 'Core' . self::INJECTED . "\r";
		$this->request('set_map_properties', $form);
		setMapProperties($this->file);

		self::assertSame(200, http_response_code());
		$this->assertNotInjected();
		$map = $this->map();
		self::assertSame('CoreSET wm_injected 1', ['map_title' => $map->title, 'map_legend' => $map->keytext['DEFAULT'], 'map_stamp' => $map->stamptext][$field]);
	}

	public function testMapFileNamesStayOnOneLine(): void {
		$this->request('set_map_properties', ['map_title' => 'Core', 'map_legend' => 'Load', 'map_stamp' => 'Updated',
			'map_htmlfile' => 'output/core.html' . self::INJECTED_TABS . 'x.html', 'map_pngfile' => 'core%0ASET%09wm_injected%091%0A.png',
			'map_width' => 600, 'map_height' => 300, 'map_bgfile' => 'images/backgrounds/blueboard1024.png' . self::INJECTED_TABS . 'b.png',
			'map_linkdefaultbwin' => '100M', 'map_linkdefaultbwout' => '100M']);
		setMapProperties($this->file);

		// The joined background name does not exist, so this save is refused; nothing may be added either way.
		$this->assertNotInjected();

		// A line break inside an existing image name is dropped and the joined name is saved.
		$this->request('set_map_properties', ['map_title' => 'Core', 'map_legend' => 'Load', 'map_stamp' => 'Updated',
			'map_htmlfile' => "output/co\nre.html", 'map_pngfile' => 'output/co%0Are.png', 'map_width' => 600, 'map_height' => 300,
			'map_bgfile' => "images/backgrounds/blue\r\nboard1024.png", 'map_linkdefaultbwin' => '100M', 'map_linkdefaultbwout' => '100M']);
		setMapProperties($this->file);

		self::assertSame(200, http_response_code());
		$map = $this->map();
		self::assertSame('output/core.html', $map->htmloutputfile);
		self::assertSame('output/core.png', $map->imageoutputfile);
		self::assertSame('images/backgrounds/blueboard1024.png', $map->background);
	}

	public function testNodeLabelAndIconStayOnOneLine(): void {
		$this->request('set_node_properties', $this->nodeForm(['node_label' => 'A' . self::INJECTED]));
		setNodeProperties($this->file);

		self::assertSame(200, http_response_code());
		$this->assertNotInjected();
		self::assertSame('ASET wm_injected 1', $this->map()->nodes['a']->label);

		$this->request('set_node_properties', $this->nodeForm(['node_iconfilename' => "images/backgrounds/blue\nboard1024.png"]));
		setNodeProperties($this->file);

		self::assertSame(200, http_response_code());
		self::assertSame('images/backgrounds/blueboard1024.png', $this->map()->nodes['a']->iconfile);
	}

	public function testLinkBandwidthStaysOnOneLine(): void {
		$form = ['link_name' => 'a-b', 'link_width' => 7, 'link_infourl' => '', 'link_hover' => '', 'link_commentin' => '', 'link_commentout' => '',
			'link_commentposin' => 95, 'link_commentposout' => 5, 'link_target' => '', 'viastyle' => 'curved'];
		$this->request('set_link_properties', $form + ['link_bandwidth_in' => '20M', 'link_bandwidth_out' => '30M']);
		setLinkProperties($this->file);
		self::assertSame(200, http_response_code());
		self::assertSame('20M', $this->map()->links['a-b']->max_bandwidth_in_cfg);

		$this->request('set_link_properties', $form + ['link_bandwidth_in' => "100M\n", 'link_bandwidth_out' => "100M\n"]);
		setLinkProperties($this->file);

		$link = $this->map()->links['a-b'];
		self::assertSame('20M', $link->max_bandwidth_in_cfg);
		self::assertSame('30M', $link->max_bandwidth_out_cfg);
		self::assertDoesNotMatchRegularExpression('/^\s*100M\s*$/m', file_get_contents($this->file));
	}

	/** Write a map whose INCLUDE names an existing file outside the allowed directories, and return that file. */
	private function mapWithSkippedInclude(): string {
		$outside = sys_get_temp_dir() . '/wm-editor-outside-' . bin2hex(random_bytes(6)) . '.conf';
		file_put_contents($outside, "NODE proto\n LABEL Shared\n");
		file_put_contents($this->file, "INCLUDE $outside\nNODE a\n TEMPLATE proto\n POSITION 40 50\n");
		// The skipped INCLUDE and the template it would define are expected warnings.
		$GLOBALS['weathermap_error_suppress'] = ['', 'WMWARN40'];

		return $outside;
	}

	public function testMapWithASkippedIncludeIsNotRewritten(): void {
		$outside = $this->mapWithSkippedInclude();

		try {
			$before = file_get_contents($this->file);
			$this->request('set_node_properties', $this->nodeForm(['node_label' => 'Edited']));
			setNodeProperties($this->file);

			self::assertSame(422, http_response_code());
			self::assertSame($before, file_get_contents($this->file));
		} finally {
			unlink($outside);
		}
	}

	public function testMapWithASkippedIncludeStillLoadsForActionsThatDoNotSave(): void {
		$outside = $this->mapWithSkippedInclude();

		try {
			// Editor settings and the image library load the map with the page token but never save it.
			$this->request('editor_settings');
			$map          = new WeatherMap;
			$map->context = 'editor';

			self::assertTrue(wm_editor_read_config($map, $this->file, true));
			self::assertSame(200, http_response_code());
			self::assertSame([$outside], $map->refused_includes);
			self::assertStringContainsString('wm-skipped-include', wm_editor_skipped_include_notice($map));
		} finally {
			unlink($outside);
		}
	}

	public function testCopyingAMapWithASkippedIncludeIsRefusedCleanly(): void {
		$outside = $this->mapWithSkippedInclude();
		$copy    = $this->directory . '/copy.conf';

		try {
			$GLOBALS['mapdir']         = $this->directory;
			$GLOBALS['__test_request'] = ['sourcemap' => 'map.conf'];
			http_response_code(200);

			self::assertFalse(newMapCopy($copy));
			self::assertSame(422, http_response_code());
			self::assertFileDoesNotExist($copy);
		} finally {
			unlink($outside);
		}
	}

	public function testColourSaveOnAMapWithASkippedIncludeExplainsTheRefusal(): void {
		$outside = $this->mapWithSkippedInclude();

		try {
			$before = file_get_contents($this->file);
			$this->request('set_map_colours');
			$GLOBALS['__test_nfilter_request'] = ['config_revision' => $GLOBALS['__test_request']['config_revision'], 'colours_json' => '{}'];
			ob_start();
			wm_editor_colours($this->file, 'set_map_colours');
			$reply = json_decode(ob_get_clean(), true);

			self::assertSame(422, http_response_code());
			self::assertSame(wm_editor_skipped_include_text(), $reply['error']);
			self::assertSame($before, file_get_contents($this->file));
		} finally {
			unlink($outside);
		}
	}

	public function testLinkCommentsStayOnOneLine(): void {
		$this->request('set_link_properties', ['link_name' => 'a-b', 'link_width' => 7, 'link_infourl' => '', 'link_hover' => '',
			'link_commentin' => 'in' . self::INJECTED, 'link_commentout' => 'out' . self::INJECTED, 'link_commentposin' => 95,
			'link_commentposout' => 5, 'link_target' => '', 'link_bandwidth_in' => '100M', 'link_bandwidth_out' => '100M', 'viastyle' => 'curved']);
		setLinkProperties($this->file);

		self::assertSame(200, http_response_code());
		$this->assertNotInjected();
		self::assertSame('inSET wm_injected 1', $this->map()->links['a-b']->comments[IN]);
	}

	/** @return array<string, array{string}> */
	public static function unsafeNodeNames(): array {
		return [
			'double quote' => ['core"1'],
			'single quote' => ["core'1"],
			'markup'       => ['core<b>'],
			'backslash'    => ['core\\1'],
			'newline'      => ['core' . self::INJECTED],
			'tab'          => ["core\t1"],
			'empty'        => [''],
			'compass colon' => ['core:N'],
		];
	}

	#[DataProvider('unsafeNodeNames')]
	public function testRenameRefusesUnsafeNodeNames(string $name): void {
		$this->request('set_node_properties', $this->nodeForm(['node_new_name' => $name]));
		setNodeProperties($this->file);

		$this->assertNotInjected();
		$map = $this->map();
		self::assertArrayHasKey('a', $map->nodes);
		self::assertArrayNotHasKey($name, $map->nodes);
		self::assertSame('a', $map->links['a-b']->a->name);
	}

	public function testRenameStillAcceptsOrdinaryNodeNames(): void {
		$this->request('set_node_properties', $this->nodeForm(['node_new_name' => 'core-1.site_é']));
		setNodeProperties($this->file);

		self::assertSame(200, http_response_code());
		$map = $this->map();
		self::assertArrayHasKey('core-1.site_é', $map->nodes);
		self::assertSame('core-1.site_é', $map->links['a-b']->a->name);
	}
}
