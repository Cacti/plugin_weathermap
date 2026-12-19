<?php
/*
 * Copyright (C) 2004-2026 The Cacti Group.
 * Licensed under the GNU General Public License, version 2 or later.
 */

beforeEach(function () {
		$this->cwd = getcwd();
		chdir(dirname(__DIR__, 2));
		require_once 'lib/geometry.php';
		require_once 'lib/WMPoint.class.php';
		require_once 'lib/WMVector.class.php';
	
});

afterEach(function () {
		chdir($this->cwd);
	
});

it('diagonal parallel links keep their offsets after save and reload', function () {
		require_once 'lib/editor.inc.php';
		require_once 'lib/WeatherMap.class.php';
		$directory = sys_get_temp_dir() . '/wm-tidy-' . bin2hex(random_bytes(8));
		mkdir($directory, 0700);
		$path = $directory . '/map.conf';
		try {
			file_put_contents($path, "NODE a\n POSITION 10 10\n ICON 10 10 box\nNODE b\n POSITION 310 410\n ICON 10 10 box\nLINK first\n NODES a b\nLINK second\n NODES a b\n");
			$map = new WeatherMap();
			expect($map->ReadConfig($path))->toBeTrue();
			$map->DrawMap('null');
			retidy_links($map, true);
			expect($map->WriteConfig($path))->toBeTrue();
			$saved = new WeatherMap();
			expect($saved->ReadConfig($path))->toBeTrue();
			foreach (['first' => '0:0', 'second' => '12:-9'] as $name => $offset) {
				expect($saved->links[$name]->a_offset)->toBe($offset);
				expect($saved->links[$name]->b_offset)->toBe($offset);
				expect($saved->links[$name]->get_hint('_tidied'))->toBe('1');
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
	
});

it('segment retains endpoint identity and its original direction', function () {
		$a = new WMPoint(3, 2);
		$b = new WMPoint(6, 6);
		$segment = new WMLineSegment(p1: $a, p2: $b);
		$b->translate(2, 1);

		expect($segment->point1)->toBe($a);
		expect($segment->point2)->toBe($b);
		expect((string) $segment)->toBe('{(3,2)--(8,7)}');
		expect($segment->vector->dx)->toBe(3);
		expect($segment->vector->dy)->toBe(4);
	
});

it('legacy vector components keep their spelling and numeric results', function () {
		require_once 'lib/WeatherMap.functions.php';
		$legacy = 'O:8:"WMVector":2:{s:2:"dx";s:3:"003";s:2:"dy";i:4;}';
		$vector = unserialize($legacy, ['allowed_classes' => [WMVector::class]]);
		expect(serialize($vector))->toBe($legacy);
		expect($vector->squaredLength())->toBe(25);
		expect($vector->length())->toBe(5.0);
		expect($vector->getSlope())->toBe(4 / 3);
		expect($vector->getAngle())->toEqualWithDelta(-53.130102, 0.000001);
		$vector->flip();
		expect($vector->asString())->toBe('[-3.000000,-4.000000]');
		$vector->rotate(M_PI);
		expect($vector->dx)->toEqualWithDelta(3, 0.000001);
		expect($vector->dy)->toEqualWithDelta(4, 0.000001);

		$zero = new WMVector();
		$zero->normalise();
		expect($zero->length())->toBe(0);
		expect($zero->squaredLength())->toBe(0);
		expect($zero->getSlope())->toBe(1e10);
		expect($zero->getNormal())->toEqual($zero);
	
});

it('vector rejects an array component', function () {
		$vector = new WMVector();
		expect(function () use ($vector): void {
			$vector->dx = [];
		})->toThrow(TypeError::class);
	
});

it('segment rejects a vector as an endpoint', function () {
		$segment = new WMLineSegment(new WMPoint(), new WMPoint());
		expect(function () use ($segment): void {
			$segment->point2 = $segment->vector;
		})->toThrow(TypeError::class);
	
});
