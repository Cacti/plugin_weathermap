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

/*
 * The map list warns when the last poller run stopped part way through a map,
 * naming the configuration file it was processing. The file name holds markup
 * here and must be encoded.
 */

beforeAll(function (): void {
	require_once dirname(__DIR__, 2) . '/lib/poller-common.php';
});

it('encodes the unfinished map name in the poller warning', function (): void {
	$html = weathermap_poller_warning_html("core<b id='wm-marker'>.conf", 'edge.conf', 100, 1000, 300);

	expect($html)->toContain('wm_warning')
		->and($html)->toContain('core&lt;b id=&apos;wm-marker&apos;&gt;.conf')
		->and($html)->not->toContain('<b id=');
});

it('warns only when the last run overran and stopped on a map', function (): void {
	expect(weathermap_poller_warning_html('core.conf', 'core.conf', 100, 1000, 300))->toBe('')
		->and(weathermap_poller_warning_html('', 'edge.conf', 100, 1000, 300))->toBe('')
		->and(weathermap_poller_warning_html('core.conf', 'edge.conf', 100, 200, 300))->toBe('')
		->and(weathermap_poller_warning_html('core.conf', 'edge.conf', 100, 1000, 300))->toContain('core.conf');
});
