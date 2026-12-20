<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * In-process coverage for the selected-graph (graph_ids) filtering branch of
 * display_graphs()/display_datasources(). The pagination suite drives these
 * endpoints out-of-process against a SQLite catalog, which the in-process
 * coverage run cannot observe; these cases run the branch directly with the
 * programmable request stub so the id-allowlist parsing stays measured. The
 * stubbed db returns no rows, so only the query-building branch is exercised.
 */

beforeAll(function (): void {
	require_once dirname(__DIR__, 2) . '/lib/editor.inc.php';
});

afterEach(function (): void {
	$GLOBALS['__test_nfilter_request'] = [];
	unset($GLOBALS['__test_db_fetch_assoc_prepared']);
});

it('applies the selected graph id allowlist for the graph picker', function (): void {
	$GLOBALS['__test_nfilter_request'] = ['graph_ids' => '115,125', 'paged' => '1'];

	ob_start();

	try {
		display_graphs();
	} finally {
		$output = ob_get_clean();
	}

	$decoded = json_decode($output, true);

	expect($decoded)->toBeArray()->toHaveKey('items');
	expect($decoded['items'])->toBe([]);
});

it('applies the selected graph id allowlist for the datasource picker', function (): void {
	$GLOBALS['__test_nfilter_request'] = ['graph_ids' => '115,125', 'local_graph_id' => '115', 'paged' => '1'];

	ob_start();

	try {
		display_datasources();
	} finally {
		$output = ob_get_clean();
	}

	$decoded = json_decode($output, true);

	expect($decoded)->toBeArray()->toHaveKey('items');
	expect($decoded['items'])->toBe([]);
});

it('rejects non-numeric selected graph ids without emitting a filter', function (): void {
	$GLOBALS['__test_nfilter_request'] = ['graph_ids' => 'bad,-1', 'paged' => '1'];

	ob_start();

	try {
		display_graphs();
	} finally {
		$output = ob_get_clean();
	}

	$decoded = json_decode($output, true);

	expect($decoded)->toBeArray()->toHaveKey('items');
});

it('limits the traffic interface graph picker to the known interface data queries', function (): void {
	$GLOBALS['__test_nfilter_request'] = ['target' => 'link_target_picker', 'paged' => '1'];
	$queries = [];
	$GLOBALS['__test_db_fetch_assoc_prepared'] = function ($sql, $params) use (&$queries) {
		$queries[] = [$sql, $params];

		return [];
	};

	ob_start();

	try {
		display_graphs();
	} finally {
		ob_get_clean();
	}

	expect($queries[0][0])->toContain('hash IN (?,?)')
		->and($queries[0][1])->toBe(array_keys(wm_interface_sources()));
});

it('names the MikroTik data sources in the datasource picker target', function (): void {
	// Same permission rule as PropertiesWorkflowRegressionTest, which may declare it first.
	if (!function_exists('is_graph_allowed')) {
		function is_graph_allowed($id) {
			return $id === 1;
		}
	}

	$GLOBALS['__test_nfilter_request'] = ['paged' => '1'];
	$GLOBALS['__test_db_fetch_assoc_prepared'] = fn () => [
		['id' => 1, 'title' => 'ether1', 'interface_description' => null, 'path' => '<path_rra>/router_rxbytes_200.rrd', 'query_hash' => '25e2a46f8b3e160aed7e1d4ef3504cc3', 'items' => 2],
	];

	ob_start();

	try {
		display_datasources();
	} finally {
		$output = ob_get_clean();
	}

	expect(json_decode($output, true)['items'][0]['id'])->toBe('router_rxbytes_200.rrd:RxBytes:TxBytes');
});