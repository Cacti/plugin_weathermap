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

/* The SNMPv3 debug line lists the profile settings without its passphrases. */

require_once __DIR__ . '/../helpers/DataSourceHarness.php';
require_once dirname(__DIR__, 2) . '/lib/datasources/WeatherMapDataSource_snmp3.php';

it('masks set passphrases and keeps the other profile settings', function (): void {
	$logged = (new WeatherMapDataSource_snmp3())->loggableParams([
		'username'  => 'monitor',
		'authpass'  => 'auth-secret',
		'authproto' => 'SHA',
		'privpass'  => 'priv-secret',
		'privproto' => 'AES',
		'seclevel'  => 'authPriv',
	]);

	expect($logged)->toBe([
		'username'  => 'monitor',
		'authpass'  => '********',
		'authproto' => 'SHA',
		'privpass'  => '********',
		'privproto' => 'AES',
		'seclevel'  => 'authPriv',
	])->and(json_encode($logged))->not->toContain('secret');
});

it('leaves an empty passphrase empty so the log still shows it is unset', function (): void {
	expect((new WeatherMapDataSource_snmp3())->loggableParams(['username' => 'monitor', 'authpass' => '', 'privpass' => '']))
		->toBe(['username' => 'monitor', 'authpass' => '', 'privpass' => '']);
});
