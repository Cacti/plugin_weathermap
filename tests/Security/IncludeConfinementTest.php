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

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * INCLUDE reads only .conf files from the plugin's configs directory or from
 * the directory of the map being read. Nothing else in the engine is loaded,
 * so refusals reach the cacti_log() stub.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class IncludeConfinementTest extends TestCase {
	private string $plugin;
	private string $cwd;
	/** @var list<string> */
	private array $cleanup = [];

	protected function setUp(): void {
		$this->plugin = dirname(__DIR__, 2);
		$this->cwd    = getcwd();
		chdir($this->plugin);
		require_once $this->plugin . '/setup.php';
		require_once $this->plugin . '/lib/WeatherMap.class.php';
		$GLOBALS['__test_cacti_log']     = [];
		$GLOBALS['weathermap_warncount'] = 0;
	}

	protected function tearDown(): void {
		foreach (array_reverse($this->cleanup) as $path) {
			if (is_link($path) || is_file($path)) {
				unlink($path);
			} elseif (is_dir($path)) {
				rmdir($path);
			}
		}

		chdir($this->cwd);
	}

	private function directory(): string {
		$dir = sys_get_temp_dir() . '/wm-include-' . bin2hex(random_bytes(6));
		mkdir($dir);
		$this->cleanup[] = $dir;

		return $dir;
	}

	private function write(string $path, string $text): string {
		file_put_contents($path, $text);
		$this->cleanup[] = $path;

		return $path;
	}

	private function read(string $input): WeatherMap {
		$map = new WeatherMap();
		$map->ReadConfig($input);

		return $map;
	}

	private function log(): string {
		return implode("\n", $GLOBALS['__test_cacti_log']);
	}

	public function testIncludeNextToTheMapIsHonoured(): void {
		$dir = $this->directory();
		$this->write($dir . '/shared.conf', "TITLE From shared include\n");
		$root = $this->write($dir . '/map.conf', "WIDTH 200\nHEIGHT 200\nINCLUDE $dir/shared.conf\n");

		$map = $this->read($root);

		self::assertSame('From shared include', $map->title);
		self::assertSame([$dir . '/shared.conf'], $map->included_files);
		self::assertSame(0, $GLOBALS['weathermap_warncount']);
	}

	public function testRelativeIncludeInsidePluginConfigsIsHonoured(): void {
		$name = 'wm-include-' . bin2hex(random_bytes(6)) . '.conf';
		$this->write($this->plugin . '/configs/' . $name, "TITLE From configs\n");
		$root = $this->write($this->directory() . '/map.conf', "INCLUDE configs/$name\n");

		$map = $this->read($root);

		self::assertSame('From configs', $map->title);
		self::assertSame(0, $GLOBALS['weathermap_warncount']);
	}

	public function testIncludeOutsideTheAllowedDirectoriesIsRefused(): void {
		$outside = $this->directory();
		$this->write($outside . '/other.conf', "TITLE Outside\n");
		$root = $this->write($this->directory() . '/map.conf', "TITLE Inside\nINCLUDE $outside/other.conf\n");

		$map = $this->read($root);

		self::assertSame('Inside', $map->title);
		self::assertSame([], $map->included_files);
		self::assertSame(1, $GLOBALS['weathermap_warncount']);
		self::assertStringContainsString('INCLUDE', $this->log());
		self::assertStringContainsString('configs directory', $this->log());
		// The directive is kept so that saving the map does not drop it silently.
		self::assertSame(["$outside/other.conf"], $map->include_directives);
	}

	public function testIncludeThatClimbsOutOfTheMapDirectoryIsRefused(): void {
		$parent = $this->directory();
		$child  = $parent . '/maps';
		mkdir($child);
		$this->cleanup[] = $child;
		$this->write($parent . '/above.conf', "TITLE Above\n");
		$root = $this->write($child . '/map.conf', "TITLE Inside\nINCLUDE $child/../above.conf\n");

		$map = $this->read($root);

		self::assertSame('Inside', $map->title);
		self::assertSame(1, $GLOBALS['weathermap_warncount']);
	}

	public function testIncludeWithoutConfExtensionIsRefused(): void {
		$dir = $this->directory();
		$this->write($dir . '/notes.txt', "TITLE Not a map file\n");
		$root = $this->write($dir . '/map.conf', "TITLE Inside\nINCLUDE $dir/notes.txt\n");

		$map = $this->read($root);

		self::assertSame('Inside', $map->title);
		self::assertSame(1, $GLOBALS['weathermap_warncount']);
		self::assertStringNotContainsString('Not a map file', $this->log());
	}

	public function testSymlinkedIncludeLeavingTheDirectoryIsRefused(): void {
		$outside = $this->directory();
		$target  = $this->write($outside . '/target.conf', "TITLE Through a link\n");
		$dir     = $this->directory();
		symlink($target, $dir . '/alias.conf');
		$this->cleanup[] = $dir . '/alias.conf';
		$root = $this->write($dir . '/map.conf', "TITLE Inside\nINCLUDE $dir/alias.conf\n");

		$map = $this->read($root);

		self::assertSame('Inside', $map->title);
		self::assertSame(1, $GLOBALS['weathermap_warncount']);
	}

	public function testConfigTextIncludesOnlyFromPluginConfigs(): void {
		$name = 'wm-include-' . bin2hex(random_bytes(6)) . '.conf';
		$this->write($this->plugin . '/configs/' . $name, "TITLE From configs\n");
		$elsewhere = $this->write($this->directory() . '/elsewhere.conf', "TITLE Elsewhere\n");

		$honoured = $this->read("WIDTH 100\nINCLUDE configs/$name\n");
		self::assertSame('From configs', $honoured->title);
		self::assertSame(0, $GLOBALS['weathermap_warncount']);

		// A config fragment has no directory of its own, so only configs/ applies.
		$refused = $this->read("WIDTH 100\nINCLUDE $elsewhere\n");
		self::assertNotSame('Elsewhere', $refused->title);
		self::assertSame(1, $GLOBALS['weathermap_warncount']);
	}

	public function testMapWithASkippedIncludeIsNotSaved(): void {
		$outside = $this->directory();
		$this->write($outside . '/shared.conf', "TITLE Outside\n");
		$root   = $this->write($this->directory() . '/map.conf', "INCLUDE $outside/shared.conf\nTITLE Inside\n");
		$before = file_get_contents($root);

		$map = $this->read($root);

		self::assertSame(["$outside/shared.conf"], $map->refused_includes);
		self::assertFalse($map->WriteConfig($root));
		self::assertSame($before, file_get_contents($root));
		self::assertStringContainsString('Not saving the map', $this->log());
	}

	public function testMapWithAMissingIncludeCanStillBeSaved(): void {
		$dir  = $this->directory();
		$root = $this->write($dir . '/map.conf', "INCLUDE $dir/missing.conf\nTITLE Inside\n");

		$map = $this->read($root);

		self::assertSame([], $map->refused_includes);
		$this->cleanup[] = $dir . '/.weathermap-config.lock';
		self::assertTrue($map->WriteConfig($root));
		self::assertStringContainsString("INCLUDE $dir/missing.conf", file_get_contents($root));
	}

	public function testMissingIncludeStillReportsNotFound(): void {
		$dir  = $this->directory();
		$root = $this->write($dir . '/map.conf', "INCLUDE $dir/missing.conf\n");

		$this->read($root);

		self::assertSame(1, $GLOBALS['weathermap_warncount']);
		self::assertStringContainsString('not found', $this->log());
	}
}
