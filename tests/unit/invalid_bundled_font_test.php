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

it('rejects unreadable font data', function () {
	$plugin = dirname(__DIR__, 2);
	$file   = $plugin . '/docs/example/Vera.ttf';
	$backup = $file . '.invalid-test-' . bin2hex(random_bytes(5));
	rename($file, $backup);

	try {
		file_put_contents($file, 'invalid font data');
		// Run in a fresh PHP process so libgd's in-process font cache cannot mask the invalid font file.
		$code = 'require ' . var_export($plugin . '/tests/bootstrap-unit.php', true) . '; '
			. 'require ' . var_export($plugin . '/lib/editor.comment-style.php', true) . '; '
			. 'set_error_handler(static fn () => true); '
			. '$result = wm_comment_resolve_font((object) ["fonts" => []], "bundled:Vera.ttf:9"); '
			. 'restore_error_handler(); '
			. 'echo json_encode($result);';
		exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $output, $status);
		expect($status)->toBe(0);
		expect(implode("\n", $output))->toBe('null');
	} finally {
		unlink($file);
		rename($backup, $file);
	}
});
