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
 * naming the configuration file it was processing. Run the page's own block
 * with a file name holding markup and check that the name is encoded.
 */
it('encodes the unfinished map name in the poller warning', function (): void {
	$source = file_get_contents(dirname(__DIR__, 2) . '/weathermap-cacti-plugin-mgmt.php');
	$start  = strpos($source, 'if (($last_finish_time - $last_start_time) > $poller_interval) {');
	$end    = strpos($source, "print '</p></div>';", $start);
	$end    = strpos($source, '}', strpos($source, '}', $end) + 1) + 1;

	expect($start)->toBeInt()->and($end)->toBeGreaterThan($start);

	$last_started     = "core<b id='wm-marker'>.conf";
	$last_finished    = 'edge.conf';
	$last_start_time  = 100;
	$last_finish_time = 1000;
	$poller_interval  = 300;

	ob_start();
	eval(substr($source, $start, $end - $start));
	$html = ob_get_clean();

	expect($html)->toContain('wm_warning')
		->and($html)->toContain('core&lt;b id=&apos;wm-marker&apos;&gt;.conf')
		->and($html)->not->toContain('<b id=');
});
