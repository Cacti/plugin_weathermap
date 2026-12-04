<?php
/*
 * Copyright (C) 2004-2026 The Cacti Group.
 * Licensed under the GNU General Public License, version 2 or later.
 */

use PHPUnit\Framework\TestCase;

final class EditorVectorGeometryTest extends TestCase {
	private string $cwd;

	protected function setUp(): void {
		$this->cwd = getcwd();
		chdir(dirname(__DIR__, 2));
		require_once 'lib/geometry.php';
		require_once 'lib/WMPoint.class.php';
		require_once 'lib/WMVector.class.php';
	}

	protected function tearDown(): void {
		chdir($this->cwd);
	}

	public function testDiagonalParallelLinksKeepTheirOffsetsAfterSaveAndReload(): void {
		require_once 'lib/editor.inc.php';
		require_once 'lib/WeatherMap.class.php';
		$directory = sys_get_temp_dir() . '/wm-tidy-' . bin2hex(random_bytes(8));
		mkdir($directory, 0700);
		$path = $directory . '/map.conf';
		try {
			file_put_contents($path, "NODE a\n POSITION 10 10\n ICON 10 10 box\nNODE b\n POSITION 310 410\n ICON 10 10 box\nLINK first\n NODES a b\nLINK second\n NODES a b\n");
			$map = new WeatherMap();
			self::assertTrue($map->ReadConfig($path));
			$map->DrawMap('null');
			retidy_links($map, true);
			self::assertTrue($map->WriteConfig($path));
			$saved = new WeatherMap();
			self::assertTrue($saved->ReadConfig($path));
			foreach (['first' => '0:0', 'second' => '12:-9'] as $name => $offset) {
				self::assertSame($offset, $saved->links[$name]->a_offset);
				self::assertSame($offset, $saved->links[$name]->b_offset);
				self::assertSame('1', $saved->links[$name]->get_hint('_tidied'));
			}
		} finally {
			if (is_file($path)) {
				unlink($path);
			}
			$lock = $directory . '/.weathermap-config.lock';
			if (is_file($lock)) {
				unlink($lock);
			}
			rmdir($directory);
		}
	}

	public function testSegmentRetainsEndpointIdentityAndItsOriginalDirection(): void {
		$a = new WMPoint(3, 2);
		$b = new WMPoint(6, 6);
		$segment = new WMLineSegment(p1: $a, p2: $b);
		$b->translate(2, 1);

		self::assertSame($a, $segment->point1);
		self::assertSame($b, $segment->point2);
		self::assertSame('{(3,2)--(8,7)}', (string) $segment);
		self::assertSame(3, $segment->vector->dx);
		self::assertSame(4, $segment->vector->dy);
	}

	public function testLegacyVectorComponentsKeepTheirSpellingAndNumericResults(): void {
		require_once 'lib/WeatherMap.functions.php';
		$legacy = 'O:8:"WMVector":2:{s:2:"dx";s:3:"003";s:2:"dy";i:4;}';
		$vector = unserialize($legacy, ['allowed_classes' => [WMVector::class]]);
		self::assertSame($legacy, serialize($vector));
		self::assertSame(25, $vector->squaredLength());
		self::assertSame(5.0, $vector->length());
		self::assertSame(4 / 3, $vector->getSlope());
		self::assertEqualsWithDelta(-53.130102, $vector->getAngle(), 0.000001);
		$vector->flip();
		self::assertSame('[-3.000000,-4.000000]', $vector->asString());
		$vector->rotate(M_PI);
		self::assertEqualsWithDelta(3, $vector->dx, 0.000001);
		self::assertEqualsWithDelta(4, $vector->dy, 0.000001);

		$zero = new WMVector();
		$zero->normalise();
		self::assertSame(0, $zero->length());
		self::assertSame(0, $zero->squaredLength());
		self::assertSame(1e10, $zero->getSlope());
		self::assertEquals($zero, $zero->getNormal());
	}

	public function testVectorRejectsAnArrayComponent(): void {
		$vector = new WMVector();
		$this->expectException(TypeError::class);
		$vector->dx = [];
	}

	public function testSegmentRejectsAVectorAsAnEndpoint(): void {
		$segment = new WMLineSegment(new WMPoint(), new WMPoint());
		$this->expectException(TypeError::class);
		$segment->point2 = $segment->vector;
	}
}
