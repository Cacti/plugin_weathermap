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


function wm_test_curved_link_comment_quarterCircle(float $radius, float $x = 0, float $y = 0, int $direction = 1): array {
		$points = [];
		for ($i = 0; $i <= 120; $i++) {
			$t = $i / 120 * M_PI / 2;
			$points[] = [$x + $radius * sin($t), $y + $direction * $radius * cos($t), $radius * $t];
		}
		return $points;
}

it('curved rendering and config round trip', function () {
	$cwd = getcwd();
	try {
		chdir(dirname(__DIR__, 2));
		// Keep the rendering fixture independent of a surrounding Cacti checkout.
		if (!function_exists('plugin_weathermap_numeric_version')) { function plugin_weathermap_numeric_version() { return '1.7'; } }
		require_once 'lib/WeatherMap.class.php';
		require_once 'lib/editor.comment-style.php';
		$map = new class extends WeatherMap {
			public array $drawn = [];
			function myimagestring($image, $fontnumber, $x, $y, $string, $colour, $angle = 0) {
				$this->drawn[] = [$x, $y, $string, $angle];
			}
		};
		expect($map->links['DEFAULT']->commentcurve)->toEqual(1);
		expect(wm_comment_style_fields($map))->toContain('value="1" checked');
		wm_comment_apply_style($map, 'bundled:Vera.ttf:13', '0 0 255', '1');
		$link = new WeatherMapLink();
		$link->Reset($map);
		$link->curvepoints = wm_test_curved_link_comment_quarterCircle(220, 100, 320, -1);
		expect($link->DrawCurvedComment(null, '5G (Backup)', 0, 7, 20))->toBeTrue();
		expect(implode('', array_column($map->drawn, 2)))->toBe('5G (Backup)');
		$angles = array_column($map->drawn, 3);
		expect(max($angles) - min($angles))->toBeGreaterThan(20);
		foreach ($angles as $angle) {
			expect(abs($angle))->toBeLessThanOrEqual(93);
		}
		// A gentle inward bend must follow the offset baseline instead of falling
		// back to a single rotated label crossing the arrow at the VIA point.
		$curveX = [100, 104, 326];
		$curveY = [80, 369, 587];
		$link->curvepoints = calc_curve($curveX, $curveY);
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G (Backup)', 0, 7, 40))->toBeTrue();
		expect(implode('', array_column($map->drawn, 2)))->toBe('5G (Backup)');
		$angles = array_column($map->drawn, 3);
		expect(max($angles) - min($angles))->toBeGreaterThan(3);
		$map->fonts[$link->commentfont]->size = 9;
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G (Backup)', 0, 7, 40))->toBeTrue();
		expect($map->drawn)->toHaveCount(11);
		$map->fonts[$link->commentfont]->size = 13;
		// Independently drawn glyphs must retain TrueType pair kerning.
		$link->curvepoints = [[0, 0, 0], [1000, 0, 1000]];
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, 'AV', 0, 7, 20))->toBeTrue();
		$font = $map->fonts[$link->commentfont];
		$file = wm_font_file($font->file);
		$pair = imagettfbbox($font->size, 0, $file, 'AV|');
		$single = imagettfbbox($font->size, 0, $file, 'V|');
		expect($map->drawn[1][0] - $map->drawn[0][0])->toEqualWithDelta($pair[2] - $single[2], 0.01);
		// Exact U-turns have no two-sided tangent, but only nearby labels are unsafe.
		$link->curvepoints = [[0, 50, 0], [1000, 50, 1000], [800, 50, 1200]];
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G Backup', 0, 7, 10))->toBeTrue();
		expect(implode('', array_column($map->drawn, 2)))->toBe('5G Backup');
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G Backup', 0, 7, 80))->toBeFalse();
		expect($map->drawn)->toBe([]);
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G', 0, 7, 95))->toBeTrue();
		$link->curvepoints = array_reverse($link->curvepoints);
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G Backup', 0, 7, 90))->toBeTrue();
		expect(implode('', array_column($map->drawn, 2)))->toBe('5G Backup');

		// A moderate inward offset can overlap wide glyphs even without reversing them.
		$link->curvepoints = wm_test_curved_link_comment_quarterCircle(40, 0, 0, 1);
		$link->add_hint('comment_nudgeout', 2); // width 7 + gap 4 + nudge 2 = 13 inward.
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, 'MM', 0, 7, 20))->toBeFalse();
		expect($map->drawn)->toBe([]);
		$link->add_hint('comment_nudgeout', 0);
		// An inward offset beyond the bend radius reverses glyph progress.
		$link->curvepoints = wm_test_curved_link_comment_quarterCircle(20, 0, 0, 1);
		$link->add_hint('comment_nudgeout', 40);
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, 'III', 0, 7, 10))->toBeFalse();
		expect($map->drawn)->toBe([]);
		// A distant reversed offset must not disable a valid label interval.
		$tightTail = wm_test_curved_link_comment_quarterCircle(20, 500, -20, 1);
		$link->curvepoints = array_merge([[0, 0, 0]], $tightTail);
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G Backup', 0, 7, 10))->toBeTrue();
		expect(implode('', array_column($map->drawn, 2)))->toBe('5G Backup');
		// Once nudged into that reversed tail, fallback must still be atomic.
		$link->add_hint('comment_nudgealong', 450);
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, 'III', 0, 7, 10))->toBeFalse();
		expect($map->drawn)->toBe([]);
		$link->add_hint('comment_nudgealong', 0);
		$link->curvepoints = array_reverse($link->curvepoints);
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G Backup', 0, 7, 90))->toBeTrue();
		expect(implode('', array_column($map->drawn, 2)))->toBe('5G Backup');
		$link->add_hint('comment_nudgeout', 0);
		$link->curvepoints = wm_test_curved_link_comment_quarterCircle(220, 100, 320, -1);
		// Reversing the spine must still produce an upright, complete label.
		$link->curvepoints = array_reverse($link->curvepoints);
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G (Backup)', 0, 7, 60))->toBeTrue();
		expect(implode('', array_column($map->drawn, 2)))->toBe('5G (Backup)');
		expect(max(array_map('abs', array_column($map->drawn, 3))))->toBeLessThanOrEqual(93);
		// Preserve the straight renderer's endpoint alignment and original A-to-B nudge direction.
		$link->curvepoints = [[0, 0, 0], [1000, 0, 1000]];
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G Backup', 0, 7, 95))->toBeTrue();
		$end = $map->drawn;
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G Backup', 0, 7, 50))->toBeTrue();
		$font = $map->fonts[$link->commentfont];
		$marker = imagettfbbox($font->size, 0, wm_font_file($font->file), '|');
		$box = imagettfbbox($font->size, 0, wm_font_file($font->file), '5G Backup|');
		expect($end[0][0])->toEqualWithDelta(950 - ($box[2] - $marker[2]), 0.01);
		// The 95% anchor is the right edge, so the entire word must end there.
		expect($end[0][0])->toBeLessThan(950);
		expect($end[0][0])->toBeGreaterThan(800);
		$link->curvepoints = [[1000, 0, 0], [0, 0, 1000]];
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G Backup', 0, 7, 50))->toBeTrue();
		$before = $map->drawn[0][0];
		$link->add_hint('comment_nudgealong', 10);
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G Backup', 0, 7, 50))->toBeTrue();
		expect($map->drawn[0][0])->toEqualWithDelta($before - 10, 0.01);
		$link->add_hint('comment_nudgealong', 2000);
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, '5G Backup', 0, 7, 50))->toBeFalse();
		expect($map->drawn)->toBe([]);
		$link->add_hint('comment_nudgealong', 0);
		// Unsupported fonts, multiline and short geometry fall back atomically.
		$map->drawn = [];
		expect($link->DrawCurvedComment(null, "two\nlines", 0, 7, 30))->toBeFalse();
		$link->commentfont = 2;
		expect($link->DrawCurvedComment(null, '5G', 0, 7, 30))->toBeFalse();
		$link->commentfont = $map->links['DEFAULT']->commentfont;
		$link->curvepoints = [[0, 0, 0], [0, 0, 0], [1, 0, 1]];
		expect($link->DrawCurvedComment(null, 'too long', 0, 7, 0))->toBeFalse();
		expect($map->drawn)->toBe([]);
		$link->curvepoints = [[0, 0, 0], [50, 0, 50], [50, 100, 150]];
		expect($link->DrawCurvedComment(null, '5G (Backup)', 0, 7, 0))->toBeFalse();
		expect($map->drawn)->toBe([]);
		wm_comment_apply_style($map, null, null, 'invalid');
		expect($map->links['DEFAULT']->commentcurve)->toBe(1);
		$file = sys_get_temp_dir() . '/wm-curve-' . bin2hex(random_bytes(8)) . '.conf';
		try {
			$map->WriteConfig($file);
			expect(file_get_contents($file))->not->toContain('COMMENTCURVE');
			$loaded = new WeatherMap();
			$loaded->ReadConfig($file);
			expect($loaded->links['DEFAULT']->commentcurve)->toEqual(1);
			expect(wm_comment_style_fields($loaded))->toContain('value="1" checked');
			wm_comment_apply_style($loaded, null, null, '0');
			expect($loaded->links['DEFAULT']->commentcurve)->toBe(0);
			$loaded->WriteConfig($file);
			expect(file_get_contents($file))->toContain('COMMENTCURVE 0');
			$disabled = new WeatherMap();
			$disabled->ReadConfig($file);
			expect($disabled->links['DEFAULT']->commentcurve)->toEqual(0);
			expect(wm_comment_style_fields($disabled))->not->toContain('value="1" checked');
		} finally {
			@unlink($file);
		}
	} finally {
		chdir($cwd);
	}
});
