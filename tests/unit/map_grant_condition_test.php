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

/* The viewer's map selector and group tabs list the maps a user may open:
 * maps granted to everyone, to the user, or to an enabled group the user is in. */

require_once __DIR__ . '/../bootstrap-unit.php';
require_once dirname(__DIR__, 2) . '/lib/WeatherMap.functions.php';

/**
 * Return the ids of maps that weathermap_grant_sql() lets a user see.
 *
 * @param PDO $db     The database holding the grant tables.
 * @param int $userid The Cacti user id.
 *
 * @return array<int, int> The visible map ids in ascending order.
 */
function wm_grant_visible_maps(PDO $db, int $userid): array {
	$statement = $db->prepare('SELECT DISTINCT wa.mapid
		FROM weathermap_auth AS wa
		WHERE ' . weathermap_grant_sql('wa') . '
		ORDER BY wa.mapid');
	$statement->execute([$userid, $userid]);

	return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

beforeEach(function (): void {
	if (!extension_loaded('pdo_sqlite')) {
		test()->markTestSkipped('The grant condition test requires pdo_sqlite.');
	}

	$this->db = new PDO('sqlite::memory:');
	$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$this->db->exec('CREATE TABLE weathermap_auth (userid INTEGER, mapid INTEGER)');
	$this->db->exec('CREATE TABLE user_auth_group (id INTEGER, enabled TEXT)');
	$this->db->exec('CREATE TABLE user_auth_group_members (group_id INTEGER, user_id INTEGER)');

	// Map 1: everyone. Map 2: user 7. Map 3: enabled group 4. Map 4: disabled group 5. Map 5: user 8.
	$this->db->exec('INSERT INTO weathermap_auth VALUES (0, 1), (7, 2), (-4, 3), (-5, 4), (8, 5)');
	$this->db->exec("INSERT INTO user_auth_group VALUES (4, 'on'), (5, '')");
	$this->db->exec('INSERT INTO user_auth_group_members VALUES (4, 7), (5, 7), (4, 9)');
});

it('lists maps granted to everyone, the user and enabled groups of the user', function (): void {
	expect(wm_grant_visible_maps($this->db, 7))->toBe([1, 2, 3])
		->and(wm_grant_visible_maps($this->db, 8))->toBe([1, 5])
		->and(wm_grant_visible_maps($this->db, 9))->toBe([1, 3]);
});

it('gives the viewer group tabs for maps granted through a user group', function (): void {
	$this->db->exec('CREATE TABLE weathermap_maps (id INTEGER, group_id INTEGER, active TEXT, sortorder INTEGER)');
	$this->db->exec('CREATE TABLE weathermap_groups (id INTEGER, name TEXT, sortorder INTEGER)');
	$this->db->exec("INSERT INTO weathermap_maps VALUES (1, 1, 'on', 1), (2, 2, 'on', 1), (3, 3, 'on', 1), (4, 4, 'on', 1), (5, 5, 'on', 1)");
	$this->db->exec("INSERT INTO weathermap_groups VALUES (1, 'Everyone', 1), (2, 'Mine', 2), (3, 'Team', 3), (4, 'Disabled', 4), (5, 'Other', 5)");

	if (!function_exists('weathermap_get_valid_tabs')) {
		$source = (string) file_get_contents(dirname(__DIR__, 2) . '/weathermap-cacti-plugin.php');
		$start  = strpos($source, 'function weathermap_get_valid_tabs(');
		expect($start)->not->toBeFalse();
		$end = strpos($source, "\n/**", $start);
		eval(substr($source, $start, $end - $start)); // NOSONAR - loads the plugin's own function source without its page bootstrap
	}

	$db      = $this->db;
	$session = $_SESSION['sess_user_id'] ?? null;
	$stub    = $GLOBALS['__test_db_fetch_assoc_prepared'] ?? null;
	$GLOBALS['__test_db_fetch_assoc_prepared'] = function (string $sql, array $params) use ($db): array {
		$statement = $db->prepare($sql);
		$statement->execute($params);

		return $statement->fetchAll(PDO::FETCH_ASSOC);
	};
	$_SESSION['sess_user_id'] = 7;

	try {
		$tabs = weathermap_get_valid_tabs();
	} finally {
		$GLOBALS['__test_db_fetch_assoc_prepared'] = $stub;
		$_SESSION['sess_user_id']                  = $session;
	}

	expect($tabs)->toBe([1 => 'Everyone', 2 => 'Mine', 3 => 'Team']);
});

it('uses the weathermap_auth alias it is given', function (): void {
	expect(weathermap_grant_sql('auth'))->toContain('auth.userid = 0')
		->and(substr_count(weathermap_grant_sql('auth'), '?'))->toBe(2);
});
