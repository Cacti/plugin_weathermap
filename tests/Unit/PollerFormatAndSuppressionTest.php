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

/* The poller writes each map in the configured image format, and a nowarn_
 * setting from the map config or the map settings silences that warning for
 * its own map only. */

require_once __DIR__ . '/../Helpers/PollerFixture.php';

describe('weathermap_run_maps', function (): void {
	beforeEach(function (): void {
		$this->fixture = wm_poller_fixture();
		$this->plugin  = $this->fixture['plugin'];
	});

	afterEach(function (): void {
		wm_poller_fixture_remove($this->fixture);
	});

	it('writes the map and thumbnail in the configured format', function (string $format, int $type): void {
		$GLOBALS['__test_config_options']['weathermap_output_format'] = $format;

		wm_poller_poll($this->plugin, [1 => "WIDTH 120\nHEIGHT 80\nNODE a\n\tPOSITION 60 40\n"]);

		expect(getimagesize($this->plugin . "/output/hash1.$format")[2])->toBe($type)
			->and(getimagesize($this->plugin . "/output/hash1.thumb.$format")[2])->toBe($type)
			->and(glob($this->plugin . '/output/hash1.*tmp*'))->toBe([]);
	})->with([
		'png'  => ['png', IMAGETYPE_PNG],
		'jpeg' => ['jpg', IMAGETYPE_JPEG],
		'gif'  => ['gif', IMAGETYPE_GIF],
	]);

	it('silences a nowarn_ code for its own map only', function (): void {
		$node = "NODE a\n\tPOSITION 60 40\n\tICON images/wm-missing-icon.png\n";

		$warnings = wm_poller_poll($this->plugin, [
			1 => "WIDTH 120\nHEIGHT 80\nSET nowarn_WMWARN38 1\n" . $node,
			2 => "WIDTH 120\nHEIGHT 80\n" . $node,
			3 => "WIDTH 120\nHEIGHT 80\n" . $node,
			4 => "WIDTH 120\nHEIGHT 80\nSET nowarn_WMWARN38\n" . $node,
		], fn (string $sql): array => str_ends_with(trim($sql), 'WHERE mapid = 3')
			? [['mapid' => 3, 'groupid' => 0, 'optname' => 'nowarn_WMWARN38', 'optvalue' => '1']]
			: []);

		expect($warnings[2])->toBe($warnings[1] + 1)
			->and($warnings[3])->toBe($warnings[1])
			->and($warnings[4])->toBe($warnings[1]);
	});
});
