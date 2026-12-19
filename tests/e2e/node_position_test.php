<?php
/*
 * Copyright (C) 2004-2026 The Cacti Group.
 * Licensed under the GNU General Public License, version 2 or later.
 */

it('rejects an array assigned to a scalar node position field', function (string $field): void {
	require_once dirname(__DIR__, 2) . '/lib/WeatherMap.class.php';

	$node = new WeatherMapNode();
	expect(function () use ($node, $field) {
		$node->$field = [];
	})->toThrow(TypeError::class);
})->with(['x', 'y', 'original_x', 'original_y', 'relative_to', 'relative_resolved', 'polar']);

it('keeps an unset link coordinate nullable and rejects an array', function (string $field): void {
	require_once dirname(__DIR__, 2) . '/lib/WeatherMap.class.php';

	$link = new WeatherMapLink();
	expect($link->$field)->toBeNull();
	expect(function () use ($link, $field) {
		$link->$field = [];
	})->toThrow(TypeError::class);
})->with(['x', 'y']);

it('resolves offsets against an anchor without rewriting their configured values', function (bool $polar, string $x, string $y, array $expected): void {
	require_once dirname(__DIR__, 2) . '/lib/WeatherMap.class.php';

	$anchor = new WeatherMapNode();
	$anchor->x = '040';
	$anchor->y = 50.5;
	$node = new WeatherMapNode();
	$node->relative_to = 'anchor';
	$node->relative_resolved = false;
	$node->polar = $polar;
	$node->original_x = $node->x = $x;
	$node->original_y = $node->y = $y;

	$node->resolveRelativePosition($anchor);

	expect([$node->x, $node->y])->toBe($expected);
	expect($node->relative_resolved)->toBeTrue();
	expect([$node->original_x, $node->original_y])->toBe([$x, $y]);
	expect([$anchor->x, $anchor->y])->toBe(['040', 50.5]);
})->with([
	'Cartesian' => [false, '-005', '+010', [35, 60.5]],
	'polar north' => [true, '0', '010', [40.0, 40.5]],
]);

it('keeps a polar position inherited from an included template across an editor save', function (): void {
	require_once dirname(__DIR__, 2) . '/setup.php';
	require_once dirname(__DIR__, 2) . '/lib/WeatherMap.class.php';

	$dir = sys_get_temp_dir() . '/wm-inherited-position-' . bin2hex(random_bytes(6));
	mkdir($dir, 0700);
	$file = $dir . '/map.conf';
	$template = $dir . '/template.conf';
	$cwd = getcwd();

	try {
		chdir(dirname(__DIR__, 2));
		file_put_contents($template, "NODE anchor\n POSITION 40 50\nNODE proto\n POSITION anchor 30r10\n");
		file_put_contents($file, "INCLUDE $template\nNODE child\n TEMPLATE proto\n");
		$map = new WeatherMap();
		expect($map->ReadConfig($file))->toBeTrue();
		$child = $map->nodes['child'];
		$before = [$child->x, $child->y];
		expect($child->y)->toEqualWithDelta(50 - 10 * cos(deg2rad(30)), 0.000001);

		expect($map->WriteConfig($file))->toBeTrue();
		expect(file_get_contents($file))->toMatch('/^NODE child\R[ \t]+TEMPLATE proto\R\s*(?=^\S|\z)/m');
		$reloaded = new WeatherMap();
		expect($reloaded->ReadConfig($file))->toBeTrue();
		$child = $reloaded->nodes['child'];
		expect([$child->x, $child->y])->toBe($before);
	} finally {
		chdir($cwd);
		foreach (glob($dir . '/{*,.*}', GLOB_BRACE) as $path) {
			if (is_file($path)) {
				unlink($path);
			}
		}
		rmdir($dir);
	}
});

it('preserves node positions and hotspots across an editor move and reload', function (): void {
	require_once dirname(__DIR__, 2) . '/setup.php';
	require_once dirname(__DIR__, 2) . '/lib/WeatherMap.class.php';
	require_once dirname(__DIR__, 2) . '/lib/editor.inc.php';
	require_once dirname(__DIR__, 2) . '/lib/editor.actions.php';

	$cwd = getcwd();
	$request = $GLOBALS['__test_nfilter_request'] ?? null;
	$dir = sys_get_temp_dir() . '/wm-position-' . bin2hex(random_bytes(6));
	mkdir($dir, 0700);
	$file = $dir . '/map.conf';

	try {
		chdir(dirname(__DIR__, 2));
		file_put_contents($file, <<<'CONF'
WIDTH 200
HEIGHT 160
NODE anchor
 POSITION 40 50
NODE prototype
 POSITION 0 +020
NODE inherited
 TEMPLATE prototype
NODE fixed
 POSITION 35 60
NODE coincident
 TEMPLATE fixed
 POSITION anchor -005 +010
NODE radial
 POSITION offset 30r10
NODE offset
 POSITION anchor -005 +010
 ICON 10 10 box
 INFOURL https://example.invalid/offset

CONF
		);

		$map = new WeatherMap();
		$fresh = new WeatherMapNode();
		expect([$fresh->original_x, $fresh->original_y, $fresh->relative_to, $fresh->relative_resolved, $fresh->polar])
			->toBe([null, null, null, null, false]);
		expect($map->ReadConfig($file))->toBeTrue();
		$default = $map->nodes['DEFAULT'];
		expect([$default->x, $default->y])->toBe([null, null]);
		expect([$default->original_x, $default->original_y, $default->relative_to, $default->relative_resolved, $default->polar])
			->toBe([0, 0, '', false, false]);
		$offset = $map->nodes['offset'];
		expect([$offset->original_x, $offset->original_y])->toBe(['-005', '+010']);
		expect([$offset->x, $offset->y])->toBe([35, 60]);
		expect($offset->relative_resolved)->toBeTrue();
		expect([$map->nodes['inherited']->x, $map->nodes['inherited']->y])->toBe(['0', '+020']);
		expect($map->nodes['radial']->polar)->toBeTrue();
		expect($map->nodes['radial']->y)->toEqualWithDelta(60 - 10 * cos(deg2rad(30)), 0.000001);

		$GLOBALS['__test_nfilter_request'] = [
			'config_revision' => WeathermapConfig\snapshotRevision($map->config_revision, $map->config_dependencies, $map->config_root_identity),
			'node_name' => 'anchor',
			'x' => '80',
			'y' => '70',
		];
		moveNode($file, 0);

		$saved = file_get_contents($file);
		expect($saved)->toMatch('/NODE inherited\s+TEMPLATE prototype\s*(?:\n\s*NODE |$)/');
		expect($saved)->toContain('POSITION 0 +020', 'POSITION anchor -005 +010', 'POSITION offset 30r10');
		$reloaded = new WeatherMap();
		expect($reloaded->ReadConfig($file))->toBeTrue();
		$offset = $reloaded->nodes['offset'];
		expect([$offset->x, $offset->y])->toBe([75, 80]);
		$coincident = $reloaded->nodes['coincident'];
		expect([$coincident->relative_to, $coincident->original_x, $coincident->original_y])
			->toBe(['anchor', '-005', '+010']);
		expect([$coincident->x, $coincident->y])->toBe([75, 80]);
		expect($reloaded->nodes['radial']->y)->toEqualWithDelta(80 - 10 * cos(deg2rad(30)), 0.000001);

		$reloaded->rrdtool = PHP_BINARY;
		$reloaded->ReadData();
		$reloaded->DrawMap($dir . '/map.png');
		$document = new DOMDocument();
		$document->loadHTML($reloaded->MakeHTML(), LIBXML_NOERROR | LIBXML_NOWARNING);
		$areas = (new DOMXPath($document))->query('//area[@href="https://example.invalid/offset"]');
		expect($areas->length)->toBe(1);
		expect($areas->item(0)->getAttribute('coords'))->toBe('70,75,80,85');
	} finally {
		chdir($cwd);
		if ($request === null) {
			unset($GLOBALS['__test_nfilter_request']);
		} else {
			$GLOBALS['__test_nfilter_request'] = $request;
		}
		foreach (glob($dir . '/{*,.*}', GLOB_BRACE) as $path) {
			if (is_file($path)) {
				unlink($path);
			}
		}
		rmdir($dir);
	}
});
