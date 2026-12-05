<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group, Howard Jones                   |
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
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class RelativeFontPathTest extends TestCase {
	private string $root;
	private string $cwd;

	protected function setUp(): void {
		require_once dirname(__DIR__, 2) . '/lib/WeatherMap.functions.php';
		$this->cwd  = getcwd();
		$this->root = realpath(sys_get_temp_dir()) . '/wm-font-path-' . bin2hex(random_bytes(5));
		mkdir($this->root . '/work', 0700, true);
		mkdir($this->root . '/maps/fonts', 0700, true);
		copy(dirname(__DIR__, 2) . '/docs/example/Vera.ttf', $this->root . '/work/Vera.ttf');
		copy(dirname(__DIR__, 2) . '/docs/example/Vera.ttf', $this->root . '/maps/fonts/Map.ttf');
		file_put_contents($this->root . '/maps/test.conf', "\n");
	}

	protected function tearDown(): void {
		chdir($this->cwd);

		foreach (['work/Vera.ttf', 'maps/fonts/Map.ttf', 'maps/test.conf'] as $file) {
			unlink($this->root . '/' . $file);
		}

		foreach (['work', 'maps/fonts', 'maps', ''] as $dir) {
			rmdir($this->root . ($dir === '' ? '' : '/' . $dir));
		}
	}

	public function testResolvesRelativePathFromWorkingDirectory(): void {
		chdir($this->root . '/work');

		foreach (['Vera.ttf', './Vera.ttf'] as $name) {
			self::assertSame($this->root . '/work/Vera.ttf', wm_font_file($name));
		}
	}

	public function testResolvesRelativePathFromMapConfigDirectory(): void {
		chdir($this->root . '/work');
		$config = $this->root . '/maps/test.conf';

		self::assertSame($this->root . '/maps/fonts/Map.ttf', wm_font_file('fonts/Map.ttf', $config));
		self::assertSame('fonts/Map.ttf', wm_font_file('fonts/Map.ttf'));
	}

	public function testResolvesRelativePathFromPluginDirectory(): void {
		chdir($this->root . '/work');
		$expected = realpath(dirname(__DIR__, 2) . '/docs/example/VeraBd.ttf');

		self::assertSame($expected, wm_font_file('./docs/example/VeraBd.ttf'));
	}

	public function testLeavesAbsoluteMissingAndFaceNamePathsUnchanged(): void {
		chdir($this->root . '/work');

		foreach (['/custom/font.ttf', '../custom.ttf', 'Vera', 'missing/Vera.ttf', 'C:\\Fonts\\Vera.ttf', 'phar://' . $this->root . '/work/Vera.ttf', 'ht' . 'tp://example.invalid/Vera.ttf', 'file://' . $this->root . '/work/Vera.ttf', ''] as $name) {
			self::assertSame($name, wm_font_file($name));
		}
	}

	public function testDoesNotResolveADirectory(): void {
		chdir($this->root);

		self::assertSame('work', wm_font_file('work'));
	}

	/** A FONTDEFINE written relative to the map file must work for reading, measuring and every drawing path. */
	public function testMapRendersRelativeFontFromItsConfigDirectory(): void {
		$plugin = dirname(__DIR__, 2);
		chdir($plugin);
		require_once $plugin . '/lib/WeatherMap.class.php';
		require_once $plugin . '/lib/WeatherMap.notes.php';
		copy($plugin . '/docs/example/Vera.ttf', $this->root . '/maps/Vera.ttf');
		file_put_contents($this->root . '/maps/test.conf', "FONTDEFINE 100 ./Vera.ttf 9\n");

		try {
			$map = new WeatherMap();
			chdir($this->root . '/work');
			self::assertTrue($map->ReadConfig($this->root . '/maps/test.conf'));
			self::assertArrayHasKey(100, $map->fonts);
			self::assertSame('./Vera.ttf', $map->fonts[100]->file);

			[$one]  = $map->myimagestringsize(100, 'Font');
			[$two]  = $map->myimagestringsize(100, "Font\nFont");
			self::assertGreaterThan(0, $one);
			self::assertEqualsWithDelta($one, $two, 0.01);

			$map->width  = 150;
			$map->height = 50;
			$map->image  = imagecreatetruecolor(150, 50);
			$colour      = imagecolorallocate($map->image, 255, 255, 255);
			$map->myimagestring($map->image, 100, 5, 25, 'Font', $colour);
			self::assertGreaterThan(0, array_sum(array_map(fn ($x) => imagecolorat($map->image, $x, 20), range(5, 40))));

			$link = new WeatherMapLink();
			$link->Reset($map);
			$link->commentfont = 100;
			$link->curvepoints = [[0, 0, 0], [1000, 0, 1000]];
			self::assertTrue($link->DrawCurvedComment($map->image, 'AV', $colour, 7, 20));

			self::assertSame(100, wm_note_font_id($map, 100));

			$node             = new WeatherMapNode();
			$node->proclabel  = 'Note';
			$node->labelfont  = 100;
			$node->labelfontcolour = [0, 0, 0];
			$node->centre_x   = 20;
			$node->centre_y   = 10;
			$node->x          = 20;
			$node->y          = 10;
			$display          = wm_note_display_image($map, [$node]);
			self::assertNotFalse($display);
		} finally {
			chdir($this->cwd);
			unlink($this->root . '/maps/Vera.ttf');
		}
	}

	/** The map's own directory wins over the working directory, so the result does not depend on how the process started. */
	public function testMapDirectoryIsTriedBeforeWorkingDirectory(): void {
		$plugin = dirname(__DIR__, 2);
		mkdir($this->root . '/work/fonts', 0700);
		copy($plugin . '/docs/example/VeraBd.ttf', $this->root . '/work/fonts/Map.ttf');

		try {
			chdir($this->root . '/work');
			$config = $this->root . '/maps/test.conf';

			self::assertSame($this->root . '/maps/fonts/Map.ttf', wm_font_file('fonts/Map.ttf', $config));
			self::assertSame($this->root . '/work/fonts/Map.ttf', wm_font_file('fonts/Map.ttf'));
		} finally {
			unlink($this->root . '/work/fonts/Map.ttf');
			rmdir($this->root . '/work/fonts');
		}
	}

	/** A FONTDEFINE in an INCLUDEd file is checked against the same path the main map draws with. */
	public function testIncludedFontDefineUsesTheMainMapDirectory(): void {
		$plugin = dirname(__DIR__, 2);
		chdir($plugin);
		require_once $plugin . '/lib/WeatherMap.class.php';
		mkdir($this->root . '/maps/inc', 0700);
		file_put_contents($this->root . '/maps/inc/inc.conf', "FONTDEFINE 100 fonts/Map.ttf 9\n");
		file_put_contents($this->root . '/maps/main.conf', 'INCLUDE ' . $this->root . "/maps/inc/inc.conf\n");

		try {
			$map = new WeatherMap();
			chdir($this->root . '/work');
			self::assertTrue($map->ReadConfig($this->root . '/maps/main.conf'));
			self::assertArrayHasKey(100, $map->fonts, 'The font beside the main map is accepted although the include lives elsewhere');

			[$width] = $map->myimagestringsize(100, 'Font');
			self::assertGreaterThan(0, $width, 'Drawing resolves the same font validation accepted');
		} finally {
			chdir($this->cwd);
			unlink($this->root . '/maps/inc/inc.conf');
			rmdir($this->root . '/maps/inc');
			unlink($this->root . '/maps/main.conf');
		}
	}

	/** A font that exists only beside the include is not accepted, because drawing would not find it. */
	public function testIncludedFontDefineBesideTheIncludeOnlyIsRejected(): void {
		$plugin = dirname(__DIR__, 2);
		chdir($plugin);
		require_once $plugin . '/lib/WeatherMap.class.php';
		mkdir($this->root . '/maps/inc', 0700);
		copy($plugin . '/docs/example/Vera.ttf', $this->root . '/maps/inc/Only.ttf');
		file_put_contents($this->root . '/maps/inc/inc.conf', "FONTDEFINE 100 Only.ttf 9\n");
		file_put_contents($this->root . '/maps/main.conf', 'INCLUDE ' . $this->root . "/maps/inc/inc.conf\n");

		try {
			$map = new WeatherMap();
			chdir($this->root . '/work');
			// GD warns about the font it cannot open; the map must still skip it.
			$gdWarnings = 0;
			set_error_handler(static function (int $level, string $message) use (&$gdWarnings): bool {
				$gdWarnings += str_contains($message, 'imagettfbbox') ? 1 : 0;

				return true;
			});

			try {
				$map->ReadConfig($this->root . '/maps/main.conf');
			} finally {
				restore_error_handler();
			}
			self::assertArrayNotHasKey(100, $map->fonts);
			self::assertSame(1, $gdWarnings);
		} finally {
			chdir($this->cwd);
			unlink($this->root . '/maps/inc/Only.ttf');
			unlink($this->root . '/maps/inc/inc.conf');
			rmdir($this->root . '/maps/inc');
			unlink($this->root . '/maps/main.conf');
		}
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testResolvedPathOpensInGd(): void {
		if (!function_exists('imagettfbbox')) {
			self::markTestSkipped('GD with FreeType is required.');
		}

		chdir($this->root . '/work');
		$bounds = imagettfbbox(9, 0, wm_font_file('./Vera.ttf'), 'Ignore me');

		self::assertIsArray($bounds);
		self::assertGreaterThan(0, $bounds[2] - $bounds[0]);
	}
}
