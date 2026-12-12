<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

require_once __DIR__ . '/../bootstrap-unit.php';
require_once dirname(__DIR__, 2) . '/setup.php';

/**
 * Render the tree item for map 3 and return its HTML.
 *
 * @return string The rendered HTML.
 */
function wm_tree_render_html(): string {
	ob_start();
	weathermap_tree_item_render(['item_id' => 3]);

	return (string) ob_get_clean();
}

/* The graph tree shows a map's cached title as its header, and the title comes
 * from the map config's TITLE line, which Manage and Edit Weathermap users write. */
describe('weathermap_tree_item_render', function (): void {
	beforeEach(function (): void {
		$_SESSION['sess_user_id']                = 7;
		$GLOBALS['__test_db_fetch_row_prepared'] = fn () => [
			'id'         => 3,
			'filehash'   => '0123456789abcdef0123',
			'titlecache' => '<img src=x onerror=alert(1)> Core',
			'configfile' => 'core.conf',
		];
	});

	afterEach(function (): void {
		unset($GLOBALS['__test_db_fetch_row_prepared'], $GLOBALS['__test_db_fetch_cell_prepared']);
	});

	it('escapes the map title in the tree header', function (): void {
		$GLOBALS['__test_db_fetch_cell_prepared'] = fn ($sql) => str_contains($sql, 'userid = 0') ? 3 : false;

		$html = wm_tree_render_html();

		expect($html)->toContain('&lt;img src=x onerror=alert(1)&gt; Core')
			->and($html)->not->toContain('<img src=x');
	});

	it('shows a map granted to an enabled user group the viewer belongs to', function (): void {
		$queries = [];
		$GLOBALS['__test_db_fetch_cell_prepared'] = function ($sql, $params) use (&$queries) {
			$queries[] = $params;

			return str_contains($sql, 'user_auth_group_members') ? 3 : false;
		};

		expect(wm_tree_render_html())->toContain('Core')
			->and(end($queries))->toBe([3, 7]);
	});

	it('shows nothing when the viewer has no grant for the map', function (): void {
		$GLOBALS['__test_db_fetch_cell_prepared'] = fn () => false;

		expect(wm_tree_render_html())->toBe('');
	});
});
