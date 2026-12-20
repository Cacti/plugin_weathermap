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

/**
 * Render docs/example/example.conf through ReadConfig, DrawMap and MakeHTML.
 *
 * @param string $plugin Absolute plugin root.
 *
 * @return array{0: WeatherMap, 1: string, 2: string} The map, the viewer fragment and the standalone page.
 */
function wm_test_doc_hover_render_example(string $plugin): array {
	$cwd = getcwd();
	chdir($plugin);
	require_once $plugin . '/setup.php';
	require_once $plugin . '/lib/WeatherMap.class.php';

	if (!function_exists('get_selected_theme')) {
		/**
		 * Stand in for Cacti's theme lookup used by standalone HTML.
		 *
		 * @return string The theme directory name.
		 */
		function get_selected_theme() {
			return 'modern';
		}
	}

	$savedErrorSuppress                  = $GLOBALS['weathermap_error_suppress'] ?? null;
	$GLOBALS['weathermap_error_suppress'] = [];
	$GLOBALS['weathermap_warncount']      = 0;
	$map                             = new WeatherMap();
	$map->rrdtool                    = PHP_BINARY;
	chdir($plugin . '/docs/example');

	try {
		if (!$map->ReadConfig('example.conf')) {
			throw new RuntimeException('Cannot parse docs/example/example.conf');
		}

		// DrawMap picks the image writer from the extension, so the temporary file needs .png.
		$temporary = tempnam(sys_get_temp_dir(), 'wm-example-');
		$output    = $temporary . '.png';
		unlink($temporary);

		try {
			$map->DrawMap($output);
		} finally {
			if (is_file($output)) {
				unlink($output);
			}
		}

		$map->imageuri = 'example.png';

		return [$map, $map->MakeHTML(), $map->MakeHTML('weathermap_example_imap', true)];
	} finally {
		if ($savedErrorSuppress === null) {
			unset($GLOBALS['weathermap_error_suppress']);
		} else {
			$GLOBALS['weathermap_error_suppress'] = $savedErrorSuppress;
		}
		chdir($cwd);
	}
}

/**
 * Parse an HTML fragment or page without emitting libxml warnings.
 *
 * @param string $html Markup to parse.
 *
 * @return DOMDocument The parsed document.
 */
function wm_test_doc_hover_parse(string $html): DOMDocument {
	$document = new DOMDocument();
	$previous = libxml_use_internal_errors(true);
	$document->loadHTML('<?xml encoding="UTF-8">' . $html);
	libxml_clear_errors();
	libxml_use_internal_errors($previous);

	return $document;
}

/**
 * Return the image-map areas for links that carry a hover attribute.
 *
 * @param DOMDocument $document  Parsed page.
 * @param string      $attribute Attribute that marks a hover area.
 *
 * @return DOMElement[] Matching LINK areas.
 */
function wm_test_doc_hover_link_areas(DOMDocument $document, string $attribute = 'data-hover'): array {
	$areas = [];

	foreach ($document->getElementsByTagName('area') as $area) {
		if (str_starts_with($area->getAttribute('id'), 'LINK:') && $area->hasAttribute($attribute)) {
			$areas[] = $area;
		}
	}

	return $areas;
}

it('example config renders viewer hover without overlib', function () {
	$plugin                         = dirname(__DIR__, 2);
	[$map, $fragment, $standalone]  = wm_test_doc_hover_render_example($plugin);

	expect($map->htmlstyle)->toBe('overlib')
		->and($GLOBALS['weathermap_warncount'])->toBe(0, 'example.conf renders without warnings');

	foreach ([$fragment, $standalone] as $html) {
		expect(stripos($html, 'overlib('))->toBeFalse();
		expect(stripos($html, 'overlib.js'))->toBeFalse();
		expect($html)->not->toContain('overDiv');
	}

	$areas    = wm_test_doc_hover_link_areas(wm_test_doc_hover_parse($fragment));
	$captions = [];
	expect($areas)->not->toBeEmpty('example links produce image-map areas');

	foreach ($areas as $area) {
		foreach ($area->attributes as $attribute) {
			expect(str_starts_with(strtolower($attribute->name), 'on'))
				->toBeFalse('no inline event handlers on ' . $area->getAttribute('id'));
		}

		$name            = $area->getAttribute('data-caption');
		$link            = $map->links[$name] ?? null;
		expect($link)->not->toBeNull('caption names a configured link');
		$captions[$name] = true;

		$hover  = base64_decode($area->getAttribute('data-hover'), true);
		expect($hover)->toBeString('data-hover is valid base64');
		$images = wm_test_doc_hover_parse($hover)->getElementsByTagName('img');
		expect($images->length)->toBe(count($link->overliburl[IN]), "$name hover shows every OVERLIBGRAPH");

		foreach ($images as $index => $image) {
			expect($image->getAttribute('data-width'))->toBe('395')
				->and($image->getAttribute('data-height'))->toBe('153')
				->and($image->getAttribute('src'))->toStartWith($link->overliburl[IN][$index]);
		}
	}

	// The static historical page uses the same captions as plain title tooltips.
	$static = wm_test_doc_hover_parse(file_get_contents($plugin . '/docs/example/example.html'));
	$titles = [];

	foreach (wm_test_doc_hover_link_areas($static, 'title') as $area) {
		$titles[$area->getAttribute('title')] = true;
	}

	ksort($captions);
	ksort($titles);
	expect(array_keys($captions))->toBe(array_keys($titles), 'static example titles match engine captions');
	expect($static->getElementsByTagName('script')->length)->toBe(0, 'static example loads no script');
});

it('standalone example references only available scripts', function () {
	$plugin             = dirname(__DIR__, 2);
	[, , $standalone]   = wm_test_doc_hover_render_example($plugin);
	$scripts            = wm_test_doc_hover_parse($standalone)->getElementsByTagName('script');
	$cactiProvided      = ['/cacti/include/js/jquery.js', '/cacti/include/js/jquery-ui.js', '/cacti/include/js/pace.js'];
	$pluginScriptPrefix = '/cacti/plugins/weathermap/';
	expect($scripts->length)->toBeGreaterThan(0);

	foreach ($scripts as $script) {
		$src = $script->getAttribute('src');

		if (str_starts_with($src, $pluginScriptPrefix)) {
			[$file, $version] = explode('?', substr($src, strlen($pluginScriptPrefix)), 2) + [1 => ''];
			expect(is_file($plugin . '/' . $file))->toBeTrue("$src is shipped");
			// Issue #237: an unversioned URL let browsers keep running a stale weathermap.js.
			expect($version)->toBe(md5_file($plugin . '/' . $file), "$src is versioned by content");
		} else {
			expect(in_array($src, $cactiProvided, true))->toBeTrue("$src is a Cacti core script");
		}
	}
});
