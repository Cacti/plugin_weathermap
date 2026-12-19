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

it('exercises raster image selection, validation and save compatibility', function () {
	$plugin          = dirname(__DIR__, 2);
	$beforeLibraries = [glob($plugin . '/images/objects/*'), glob($plugin . '/images/backgrounds/*')];
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/support/EditorImageFormatsRegression.php') . ' 2>&1', $lines, $status);
	expect($status)->toBe(0);
	expect(implode("\n", $lines) . "\n")->toBe("Editor image formats regression PASS\n");
	expect([glob($plugin . '/images/objects/*'), glob($plugin . '/images/backgrounds/*')])
		->toBe($beforeLibraries, 'Fixture cleanup leaves both libraries unchanged, including dangling symlinks');
});
