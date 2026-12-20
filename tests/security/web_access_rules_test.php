<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/* Apache 2.4 answers 500 for the older Order and Deny rules when
 * mod_access_compat is not loaded, so each file needs both forms. */
it('refuses web requests for private files on Apache 2.2 and 2.4', function (string $directory): void {
	$rules = file_get_contents(dirname(__DIR__, 2) . '/' . $directory . '/.htaccess');

	expect($rules)->toMatch('/<IfModule mod_authz_core\.c>\s*Require all denied\s*<\/IfModule>/')
		->toMatch('/<IfModule !mod_authz_core\.c>\s*Order deny,allow\s*Deny from all\s*<\/IfModule>/');
})->with(['cli', 'configs', 'lib', 'output']);
