<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

it('density capability matches cacti local rendering path', function () {
	require_once __DIR__ . '/../../setup.php';
	$oldConfig  = $GLOBALS['config'];
	$oldOptions = $GLOBALS['__test_config_options'] ?? [];
	try {
		foreach ([[1, 0, true], [2, 0, false], [2, 1, true], [2, 2, true]] as [$poller, $storage, $expected]) {
			$GLOBALS['config']['poller_id']                 = $poller;
			$GLOBALS['__test_config_options']['storage_location'] = $storage;
			$html                                           = '<map name="test"><area href="/cacti/graph.php?local_graph_id=1"></map>';
			$marked                                         = weathermap_hover_density_metadata($html);
			expect($marked)->toContain('data-wm-hover-density="' . ($expected ? '2' : '1') . '"');
			expect(weathermap_hover_density_metadata($marked))->toBe($marked);
			expect(weathermap_map_graph_links($html, 'abc'))->toContain('data-wm-hover-density="' . ($expected ? '2' : '1') . '"');
		}
	} finally {
		$GLOBALS['config']                = $oldConfig;
		$GLOBALS['__test_config_options'] = $oldOptions;
	}
});

it('only marked compact graph requests are scaled', function () {
	require_once __DIR__ . '/../../setup.php';
	if (!defined('RRD_NL')) {
		define('RRD_NL', "\n");
	}
	$oldRequest = $GLOBALS['__test_nfilter_request'] ?? [];
	$oldPage    = $GLOBALS['__test_current_page'] ?? '';
	try {
		$graph   = ['graph_opts' => "--width=300\n", 'graph_defs' => 'keep'];
		$request = ['wm_hidpi' => '2', 'graph_width' => 300, 'graph_height' => 100];
		test_set_current_page('graph_image.php');
		$GLOBALS['__test_nfilter_request'] = $request;
		$scaled                            = weathermap_hover_graph_options($graph);
		expect($scaled['graph_opts'])->toBe($graph['graph_opts'] . "--zoom 2\n");
		expect($scaled['graph_defs'])->toBe('keep');
		expect(weathermap_hover_graph_options($scaled))->toBe($scaled);
		foreach ([['wm_hidpi' => '3'], ['wm_hidpi' => ['2']], ['graph_width' => 0], ['graph_width' => 1001], ['graph_height' => 0], ['graph_height' => 401]] as $override) {
			$GLOBALS['__test_nfilter_request'] = array_merge($request, $override);
			expect(weathermap_hover_graph_options($graph))->toBe($graph);
		}
		$GLOBALS['__test_nfilter_request'] = $request;
		test_set_current_page('graph.php');
		expect(weathermap_hover_graph_options($graph))->toBe($graph);
		test_set_current_page('graph_image.php');
		expect(weathermap_hover_graph_options([]))->toBe([]);
		expect(weathermap_hover_graph_options(null))->toBeNull();
	} finally {
		$GLOBALS['__test_nfilter_request'] = $oldRequest;
		$GLOBALS['__test_current_page']    = $oldPage;
	}
});

it('cacti continuations preserve zoom detection and quoted values', function () {
	require_once __DIR__ . '/../../setup.php';
	foreach ([" \\\n", " \\\r\n"] as $separator) {
		foreach (['--zoom 2', '--zoom=2'] as $flag) {
			expect(weathermap_graph_has_zoom('--width=300' . $separator . $flag . $separator))->toBeTrue();
		}
		expect(weathermap_graph_has_zoom('--title="Network' . $separator . '--zoom report"'))->toBeFalse();
	}
	expect(weathermap_graph_has_zoom("--title=Network\\ report"))->toBeFalse();
	expect(weathermap_graph_unquoted_tokens('tail' . chr(92)))->toBe(['tail\\']);
	expect(weathermap_graph_has_zoom('--width=300' . chr(92) . "\r"))->toBeFalse();
});
