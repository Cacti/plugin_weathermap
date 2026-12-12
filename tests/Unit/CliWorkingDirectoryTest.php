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

/* The CLI scripts find the Cacti root from their own location, so they run
 * from any working directory, not only from plugins/weathermap/cli. */

it('changes to the Cacti root relative to the script, not the working directory', function (string $script): void {
	$source = (string) file_get_contents(dirname(__DIR__, 2) . '/cli/' . $script);

	expect($source)->toContain('chdir(dirname(__DIR__, 3));')
		->and($source)->not->toMatch('/chdir\(\s*[\'"]\.\./');
})->with(['bristle.php', 'cacti-integrate.php', 'cacti-mapper.php', 'convert-to-dsstats.php', 'map-tidyup.php', 'upgrade_configs.php']);

it('names the Cacti root three levels above the cli directory', function (): void {
	expect(dirname(dirname(__DIR__, 2) . '/cli', 3))->toBe(dirname(__DIR__, 4));
});
