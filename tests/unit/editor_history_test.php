<?php
/*
 * Copyright (C) 2004-2026 The Cacti Group.
 * Licensed under the GNU General Public License, version 2 or later.
 */


function wm_test_editor_history_map(): WeatherMap {
		$map = new WeatherMap;
		$map->context = 'editor';
		expect($map->ReadConfig(test()->file))->toBeTrue();
		return $map;

}

function wm_test_editor_history_request(string $action, array $extra = []): void {
		$map = wm_test_editor_history_map();
		$GLOBALS['__test_request'] = array_merge([
			'action' => $action, 'history_id' => str_repeat('a', 32),
			'config_revision' => WeathermapConfig\snapshotRevision($map->config_revision, $map->config_dependencies, $map->config_root_identity)
		], $extra);
		http_response_code(200);

}

function wm_test_editor_history_history(string $action): array {
		wm_test_editor_history_request($action);
		ob_start();
		try { WeathermapEditorHistory\handle(test()->file, $action); return json_decode(ob_get_contents(), true, 512, JSON_THROW_ON_ERROR); }
		finally { ob_end_clean(); }

}

function wm_test_editor_history_move(int $x): string {
		wm_test_editor_history_request('move_node', ['node_name' => 'a', 'x' => $x, 'y' => 50]);
		moveNode(test()->file, 0);
		expect(http_response_code())->toBe(200);
		return file_get_contents(test()->file);

}

function wm_test_editor_history_saveColours(array $data): void {
		wm_test_editor_history_request('set_map_colours', ['colours_json' => json_encode($data)]);
		ob_start(); wm_editor_colours(test()->file, 'set_map_colours'); $response = json_decode(ob_get_clean(), true);
		expect(http_response_code())->toBe(200);
		expect($response)->not->toHaveKey('error');

}

beforeEach(function () {
		$this->cwd = getcwd();
		chdir(dirname(__DIR__, 2));
		require_once 'setup.php';
		require_once 'lib/WeatherMap.class.php';
		require_once 'lib/editor.inc.php';
		require_once 'lib/editor.actions.php';
		$this->directory = sys_get_temp_dir() . '/wm-history-' . bin2hex(random_bytes(6));
		mkdir($this->directory);
		$this->file = $this->directory . '/map.conf';
		file_put_contents($this->file, "# preserve original formatting\nWIDTH 600\nHEIGHT 300\nNODE a\n LABEL A\n POSITION 40 50\nNODE b\n LABEL B\n POSITION 200 100\nLINK a-b\n NODES a b\n BANDWIDTH 100M\n VIA 100 70\n");
		session_start();
		$_SESSION = [];
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$GLOBALS['__test_nfilter_request'] = [];
	
});

afterEach(function () {
		foreach (glob($this->directory . '/{*,.*}', GLOB_BRACE) as $file) if (is_file($file) || is_link($file)) unlink($file);
		rmdir($this->directory);
		$history = WeathermapEditorHistory\storagePath();
		if (is_file($history) || is_link($history)) unlink($history);
		session_destroy();
		$GLOBALS['weathermap_error_suppress'] = [];
		chdir($this->cwd);
	
});

it('moving cartesian node saves snapped offsets and supports undo', function () {
		$original = "NODE anchor\n POSITION 40 50\nNODE a\n POSITION anchor -005 +010\nNODE follower\n POSITION a +002 -003\n";
		file_put_contents($this->file, $original);
		wm_test_editor_history_request('move_node', ['node_name' => 'a', 'x' => 17, 'y' => 83]);
		moveNode($this->file, 10);

		expect(http_response_code())->toBe(200);
		expect(file_get_contents($this->file))->toContain('POSITION anchor -20 30');
		$map = wm_test_editor_history_map();
		expect([$map->nodes['a']->x, $map->nodes['a']->y])->toBe([20, 80]);
		expect([$map->nodes['follower']->x, $map->nodes['follower']->y])->toBe([22, 77]);
		wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($original);
	
});

it('moving polar node preserves anchor and polar syntax', function () {
		file_put_contents($this->file, "NODE anchor\n POSITION 40 50\nNODE a\n POSITION anchor 0r10\n");
		wm_test_editor_history_request('move_node', ['node_name' => 'a', 'x' => 60, 'y' => 50]);
		moveNode($this->file, 0);

		expect(file_get_contents($this->file))->toContain('POSITION anchor 90r20');
		$moved = wm_test_editor_history_map()->nodes['a'];
		expect($moved->x)->toEqualWithDelta(60, 0.00001);
		expect($moved->y)->toEqualWithDelta(50, 0.00001);
	
});

it('moving relative node away from its anchor with a link via', function () {
		file_put_contents($this->file, "NODE anchor\n POSITION 40 50\nNODE a\n POSITION anchor 0 0\nLINK edge\n NODES a anchor\n VIA 60 65\n");
		wm_test_editor_history_request('move_node', ['node_name' => 'a', 'x' => 80, 'y' => 70]);
		moveNode($this->file, 0);

		expect(http_response_code())->toBe(200);
		$map = wm_test_editor_history_map();
		expect([$map->nodes['a']->x, $map->nodes['a']->y])->toBe([80, 70]);
		expect($map->links['edge']->vialist[0])->toEqual([60, 65]);
	
});

it('moving to existing relative position preserves configured spelling', function () {
		file_put_contents($this->file, "NODE anchor\n POSITION 40 50\nNODE a\n POSITION anchor -005 +010\n");
		wm_test_editor_history_request('move_node', ['node_name' => 'a', 'x' => 35, 'y' => 60]);
		moveNode($this->file, 0);
		expect(file_get_contents($this->file))->toContain('POSITION anchor -005 +010');
	
});

it('moving relative template keeps implicit child and explicit sibling positions', function () {
		file_put_contents($this->file, "NODE anchor\n POSITION 40 50\nNODE a\n POSITION anchor 10 0\nNODE child\n TEMPLATE a\nNODE sibling\n TEMPLATE a\n POSITION anchor 15 5\nNODE pinned\n TEMPLATE a\n POSITION anchor 10 0\n");
		wm_test_editor_history_move(60);
		$map = wm_test_editor_history_map();
		expect([$map->nodes['child']->x, $map->nodes['child']->y])->toBe([60, 50]);
		expect([$map->nodes['sibling']->x, $map->nodes['sibling']->y])->toBe([55, 55]);
		expect([$map->nodes['pinned']->x, $map->nodes['pinned']->y])->toBe([50, 50]);
		expect(file_get_contents($this->file))->toMatch('/^NODE child\R[ \t]+TEMPLATE a\R\s*(?=^\S|\z)/m');
	
});

it('moving off axis polar node uses saved endpoint for self loop vias', function () {
		file_put_contents($this->file, "NODE anchor\n POSITION 40 50\nNODE a\n POSITION anchor 90r10\nLINK loop\n NODES a a\n VIA 70 70\n VIA a 5 7\n");
		wm_test_editor_history_request('move_node', ['node_name' => 'a', 'x' => 1039, 'y' => 60]);
		moveNode($this->file, 0);
		$map = wm_test_editor_history_map();
		$node = $map->nodes['a'];
		expect([$node->original_x, $node->original_y])->toBe(['91', '999']);
		expect($node->y)->toEqualWithDelta(50 - 999 * cos(deg2rad(91)), 0.000001);
		$vias = $map->links['loop']->vialist;
		expect($vias[0])->toEqual([(int) ($node->x + 20), (int) ($node->y + 20)]);
		expect($vias[1])->toEqual([5, 7, 'a']);
	
});

it('moving child of included polar template retains its mode', function () {
		$template = $this->directory . '/template.conf';
		file_put_contents($template, "NODE anchor\n POSITION 40 50\nNODE proto\n POSITION anchor 30r10\n");
		file_put_contents($this->file, "INCLUDE $template\nNODE a\n TEMPLATE proto\nNODE cart\n TEMPLATE proto\n POSITION anchor 10 20\n");
		wm_test_editor_history_move(60);
		$map = wm_test_editor_history_map();
		expect($map->nodes['a']->polar)->toBeTrue();
		expect([$map->nodes['a']->original_x, $map->nodes['a']->original_y])->toBe(['90', '20']);
		expect([$map->nodes['cart']->x, $map->nodes['cart']->y])->toBe([50, 70]);
	
});

it('moving relative node owned by included file leaves both files intact', function () {
		$template = $this->directory . '/include.conf';
		$included = "NODE anchor\n POSITION 40 50\nNODE a\n POSITION anchor 0r10\n";
		$original = "INCLUDE $template\n";
		file_put_contents($template, $included);
		file_put_contents($this->file, $original);
		wm_test_editor_history_request('move_node', ['node_name' => 'a', 'x' => 80, 'y' => 70]);
		moveNode($this->file, 0);

		expect(http_response_code())->toBe(422);
		expect(file_get_contents($this->file))->toBe($original);
		expect(file_get_contents($template))->toBe($included);
	
});

it('moving polar node onto anchor keeps its configured bearing', function () {
		file_put_contents($this->file, "NODE anchor\n POSITION 40 50\nNODE a\n POSITION anchor -090r10\n");
		wm_test_editor_history_move(40);
		expect(file_get_contents($this->file))->toContain('POSITION anchor -090r0');
	
});

it('moving node with missing anchor leaves config intact', function () {
		$GLOBALS['weathermap_error_suppress'] = ['WMWARN10'];
		$original = "NODE a\n POSITION missing 10 20\n";
		file_put_contents($this->file, $original);
		wm_test_editor_history_request('move_node', ['node_name' => 'a', 'x' => 30, 'y' => 40]);
		moveNode($this->file, 0);

		expect(http_response_code())->toBe(422);
		expect(file_get_contents($this->file))->toBe($original);
	
});

it('two steps back and forward restore exact bytes including via changes', function () {
		wm_test_editor_history_move(50);
		$first = file_get_contents($this->file);
		$second = wm_test_editor_history_move(70);
		$third = wm_test_editor_history_move(90);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(2);
		expect(wm_test_editor_history_history('undo')['undo'])->toBe(1);
		expect(file_get_contents($this->file))->toBe($second);
		expect(wm_test_editor_history_history('undo')['redo'])->toBe(2);
		expect(file_get_contents($this->file))->toBe($first);
		expect(wm_test_editor_history_history('undo'))->toHaveKey('error');
		expect(http_response_code())->toBe(409);
		wm_test_editor_history_history('redo'); expect(file_get_contents($this->file))->toBe($second);
		wm_test_editor_history_history('redo'); expect(file_get_contents($this->file))->toBe($third);
		expect(wm_test_editor_history_history('history_status')['redo'])->toBe(0);
	
});

it('deleting node restores its connected link and original formatting', function () {
		$original = file_get_contents($this->file);
		wm_test_editor_history_request('delete_node', ['param' => 'a']);
		deleteNode($this->file);
		expect(wm_test_editor_history_map()->nodes)->not->toHaveKey('a');
		expect(wm_test_editor_history_map()->links)->not->toHaveKey('a-b');
		wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($original);
		expect(wm_test_editor_history_map()->links)->toHaveKey('a-b');
		wm_test_editor_history_history('redo');
		expect(wm_test_editor_history_map()->links)->not->toHaveKey('a-b');
	
});

it('link creation deletion and notes use same history', function () {
		wm_test_editor_history_request('delete_link', ['param' => 'a-b']); deleteLink($this->file);
		expect(wm_test_editor_history_map()->links)->not->toHaveKey('a-b');
		wm_test_editor_history_history('undo'); expect(wm_test_editor_history_map()->links)->toHaveKey('a-b');
		wm_test_editor_history_request('add_link2', ['param' => 'a', 'param2' => 'b']); addLink($this->file);
		expect(wm_test_editor_history_map()->links)->toHaveKey('a-ba');
		wm_test_editor_history_history('undo'); expect(wm_test_editor_history_map()->links)->not->toHaveKey('a-ba');
		expect(wm_test_editor_history_history('history_status')['redo'])->toBe(1);
		wm_test_editor_history_request('set_note_properties', ['note_name' => '', 'note_text' => '5G backup', 'note_font' => '3', 'note_colour' => '#0000ff', 'note_align' => 'left', 'note_x' => 100, 'note_y' => 100]);
		setNoteProperties($this->file, 0);
		expect(wm_editor_note_data(wm_test_editor_history_map()))->toHaveCount(1);
		expect(wm_test_editor_history_history('history_status')['redo'])->toBe(0);
		wm_test_editor_history_history('undo'); expect(wm_editor_note_data(wm_test_editor_history_map()))->toHaveCount(0);
		wm_test_editor_history_history('redo'); expect(wm_editor_note_data(wm_test_editor_history_map()))->toHaveCount(1);
	
});

it('other tabs maps and external changes cannot overwrite current configuration', function () {
		wm_test_editor_history_move(60);
		wm_test_editor_history_request('undo', ['history_id' => str_repeat('b', 32)]);
		ob_start(); WeathermapEditorHistory\handle($this->file, 'undo'); ob_end_clean();
		expect(http_response_code())->toBe(409);
		$other = $this->directory . '/other.conf'; copy($this->file, $other);
		expect(WeathermapEditorHistory\key($this->file))->not->toBe(WeathermapEditorHistory\key($other));
		wm_test_editor_history_request('undo');
		file_put_contents($this->file, "\n# another editor saved\n", FILE_APPEND);
		$external = file_get_contents($this->file);
		ob_start(); WeathermapEditorHistory\handle($this->file, 'undo'); ob_end_clean();
		expect(http_response_code())->toBe(409);
		expect(file_get_contents($this->file))->toBe($external);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(0);
	
});

it('include changes and deleted maps are protected', function () {
		$include = $this->directory . '/shared.conf';
		file_put_contents($include, "NODE template\n LABEL shared\n");
		file_put_contents($this->file, "INCLUDE $include\n" . file_get_contents($this->file));
		wm_test_editor_history_move(60);
		file_put_contents($include, "# changed\n", FILE_APPEND);
		$expected = file_get_contents($this->file);
		expect(wm_test_editor_history_history('undo'))->toHaveKey('error');
		expect(file_get_contents($this->file))->toBe($expected);
		wm_test_editor_history_move(70);
		wm_test_editor_history_request('undo'); unlink($this->file);
		ob_start(); WeathermapEditorHistory\handle($this->file, 'undo'); ob_end_clean();
		expect(http_response_code())->toBe(404);
		expect($this->file)->not->toBeFile();
	
});

it('failed and unchanged saves do not consume history', function () {
		wm_test_editor_history_move(60);
		wm_test_editor_history_move(60);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(1);
		wm_test_editor_history_request('move_node', ['node_name' => 'a', 'x' => 80, 'y' => 50, 'config_revision' => str_repeat('0', 64)]);
		moveNode($this->file, 0);
		expect(http_response_code())->toBe(409);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(1);
	
});

it('read only history status does not expose config and get cannot restore', function () {
		wm_test_editor_history_move(60);
		$status = wm_test_editor_history_history('history_status');
		expect(array_keys($status))->toBe(['undo', 'redo', 'undoLabel', 'redoLabel']);
		wm_test_editor_history_request('undo'); $_SERVER['REQUEST_METHOD'] = 'GET';
		$before = file_get_contents($this->file);
		ob_start(); WeathermapEditorHistory\handle($this->file, 'undo'); ob_end_clean();
		expect(http_response_code())->toBe(400);
		expect(file_get_contents($this->file))->toBe($before);
	
});

it('normal page requests cannot overwrite private history', function () {
		wm_test_editor_history_move(60);
		$first = file_get_contents($this->file);
		wm_test_editor_history_move(80);
		// Model a late page/graph request writing an old Cacti session snapshot.
		$_SESSION = ['weathermap_editor_history' => []];
		$GLOBALS['weathermap_editor_history'] = [];
		wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($first);
		expect(wm_test_editor_history_history('history_status')['redo'])->toBe(1);
		expect(fileperms(dirname(WeathermapEditorHistory\storagePath())) & 0777)->toBe(0700);
		expect(fileperms(WeathermapEditorHistory\storagePath()) & 0777)->toBe(0600);
	
});

it('failed atomic restore preserves both stacks', function () {
		wm_test_editor_history_move(60);
		$before = file_get_contents($this->file);
		wm_test_editor_history_request('undo');
		WeathermapEditorHistory\load();
		$key = WeathermapEditorHistory\key($this->file);
		$entry = $GLOBALS['weathermap_editor_history'][$key];
		$current = WeathermapEditorHistory\snapshot(wm_test_editor_history_map(), $this->file);
		$lock = WeathermapConfig\acquire($this->directory);
		try {
			// Another writer wins immediately before our atomic revision check.
			file_put_contents($this->file, "# concurrent change\n", FILE_APPEND);
			$step = end($entry['undo']);
			expect(WeathermapEditorHistory\restore($this->file, $current, $step['snapshot'], $lock))->toBeFalse();
			expect($GLOBALS['weathermap_editor_history'][$key])->toBe($entry);
			expect(file_get_contents($this->file))->toBe($before . "# concurrent change\n");
		} finally { WeathermapConfig\release($lock); }
	
});

it('raw configuration and legacy requests remain supported', function () {
		wm_test_editor_history_request('set_node_config', ['node_name' => 'a', 'item_configtext' => "NODE a\n LABEL Changed\n POSITION 40 50\n"]);
		setNodeConfig($this->file);
		expect(wm_test_editor_history_map()->nodes['a']->label)->toBe('Changed');
		wm_test_editor_history_history('undo'); expect(wm_test_editor_history_map()->nodes['a']->label)->toBe('A');
		wm_test_editor_history_history('redo'); expect(wm_test_editor_history_map()->nodes['a']->label)->toBe('Changed');
		wm_test_editor_history_request('move_node', ['history_id' => '', 'node_name' => 'a', 'x' => 90, 'y' => 50]);
		moveNode($this->file, 0);
		expect((int) wm_test_editor_history_map()->nodes['a']->x)->toBe(90);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(0);
	
});

it('map colours and new nodes can be undone', function () {
		$before = file_get_contents($this->file);
		require_once 'lib/editor.colours.php';
		$data = wm_asset_colour_data(wm_test_editor_history_map());
		$data['outline'] = '#ff0000';
		wm_test_editor_history_request('set_map_colours', ['colours_json' => json_encode($data)]);
		ob_start(); wm_editor_colours($this->file, 'set_map_colours'); $response = json_decode(ob_get_clean(), true);
		expect($response)->not->toHaveKey('error');
		expect(file_get_contents($this->file))->not->toBe($before);
		wm_test_editor_history_history('undo'); expect(file_get_contents($this->file))->toBe($before);
		wm_test_editor_history_request('add_node', ['x' => 300, 'y' => 100]); addNode($this->file, 0);
		expect(array_filter(wm_test_editor_history_map()->nodes, fn($node) => $node->x !== null))->toHaveCount(3);
		wm_test_editor_history_history('undo'); expect(file_get_contents($this->file))->toBe($before);
		wm_test_editor_history_history('redo'); expect(array_filter(wm_test_editor_history_map()->nodes, fn($node) => $node->x !== null))->toHaveCount(3);
	
});

it('an icon deleted after the node was deleted is not restored as broken reference', function () {
		// The library image is now absent; deleting its node must still be possible.
		$original = str_replace(' LABEL A', " ICON images/objects/removed-history-fixture.png\n LABEL A", file_get_contents($this->file));
		file_put_contents($this->file, $original);
		wm_test_editor_history_request('delete_node', ['param' => 'a']); deleteNode($this->file);
		$deleted = file_get_contents($this->file);
		expect(wm_test_editor_history_history('undo'))->toHaveKey('error');
		expect(file_get_contents($this->file))->toBe($deleted);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(1);
	
});

it('retargeted root alias cannot use old history', function () {
		$original = $this->file;
		$alias = $this->directory . '/alias.conf'; symlink($original, $alias);
		$this->file = $alias;
		wm_test_editor_history_move(60);
		$other = $this->directory . '/other.conf'; copy($original, $other);
		unlink($alias); symlink($other, $alias);
		$before = file_get_contents($other);
		expect(wm_test_editor_history_history('undo'))->toHaveKey('error');
		expect(http_response_code())->toBe(409);
		expect(file_get_contents($other))->toBe($before);
	
});

it('malformed old history does not prevent saving', function () {
		wm_test_editor_history_move(60);
		file_put_contents(WeathermapEditorHistory\storagePath(), '{incomplete');
		wm_test_editor_history_move(80);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(1);
		wm_test_editor_history_history('undo'); expect((int) wm_test_editor_history_map()->nodes['a']->x)->toBe(60);
	
});

it('unavailable history storage still allows normal map saves', function () {
		wm_test_editor_history_request('move_node', ['node_name' => 'a', 'x' => 85, 'y' => 50]);
		$history = WeathermapEditorHistory\storagePath();
		symlink($this->file, $history);
		try {
			moveNode($this->file, 0);
			expect(http_response_code())->toBe(200);
			expect((int) wm_test_editor_history_map()->nodes['a']->x)->toBe(85);
			expect(is_link($history))->toBeTrue();
		} finally { unlink($history); }
	
});

it('saving without a loaded snapshot does not invent an undo state', function () {
		wm_test_editor_history_move(60);
		wm_test_editor_history_request('set_map_properties');
		$revision = hash_file('sha256', $this->file);
		$map = new WeatherMap;
		$map->context = 'editor';
		$map->title = 'Fresh configuration';
		expect(WeathermapEditorHistory\write($map, $this->file, false, $revision))->toBeTrue();
		expect(wm_test_editor_history_map()->title)->toBe('Fresh configuration');
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(0);
	
});

it('saving after expiry starts a new history instead of reviving old steps', function () {
		wm_test_editor_history_move(60);
		wm_test_editor_history_move(70);
		foreach ($GLOBALS['weathermap_editor_history'] as &$entry) $entry['time'] = time() - 14401;
		unset($entry);
		WeathermapEditorHistory\persist();
		$before = file_get_contents($this->file);
		wm_test_editor_history_move(80);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(1);
		wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($before);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(0);
	
});

it('undo prunes an oversized redo snapshot before reporting available steps', function () {
		$before = WeathermapEditorHistory\snapshot(wm_test_editor_history_map(), $this->file);
		// A valid large raw edit can fit on disk but exceed the encoded history budget.
		file_put_contents($this->file, file_get_contents($this->file) . str_repeat('#' . str_repeat('x', 1022) . "\n", 7168));
		$large = file_get_contents($this->file);
		wm_test_editor_history_request('set_map_properties');
		$after = WeathermapEditorHistory\snapshot(wm_test_editor_history_map(), $this->file);
		WeathermapEditorHistory\load();
		WeathermapEditorHistory\remember(WeathermapEditorHistory\key($this->file), $before, $after);
		WeathermapEditorHistory\persist();
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(1);
		$result = wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe(base64_decode($before['contents']));
		expect(file_get_contents($this->file))->not->toBe($large);
		expect($result['undo'])->toBe(0);
		expect($result['redo'])->toBe(0);
		expect(filesize(WeathermapEditorHistory\storagePath()))->toBeLessThanOrEqual(8 * 1024 * 1024);
		expect(wm_test_editor_history_history('history_status'))->toBe($result);
	
});

it('unchanged dialog after undo preserves original bytes and both stacks', function () {
		$original = file_get_contents($this->file);
		wm_test_editor_history_move(60);
		$history = wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($original);
		wm_test_editor_history_request('set_node_properties', ['node_name' => 'a', 'node_new_name' => 'a', 'node_label' => 'A',
			'node_infourl' => '', 'node_hover' => '', 'node_x' => 40, 'node_y' => 50, 'node_iconfilename' => '--NONE--']);
		setNodeProperties($this->file);
		expect(http_response_code())->toBe(200);
		expect(file_get_contents($this->file))->toBe($original);
		expect(wm_test_editor_history_history('history_status'))->toBe($history);
		wm_test_editor_history_history('redo');
		expect((int) wm_test_editor_history_map()->nodes['a']->x)->toBe(60);
	
});

it('intentional raw formatting edits still consume a step', function () {
		$original = file_get_contents($this->file);
		wm_test_editor_history_request('set_node_config', ['node_name' => 'a', 'item_configtext' => "NODE a\n # retain this raw comment\n LABEL A\n POSITION 40 50\n"]);
		setNodeConfig($this->file);
		expect(file_get_contents($this->file))->toContain('# retain this raw comment');
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(1);
		wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($original);
	
});

it('quota measures actual json bytes for slash heavy base64 snapshots', function () {
		file_put_contents($this->file, file_get_contents($this->file) . str_repeat('#' . str_repeat("\xEF\xBF\xBF", 255) . "\n", 6800));
		$snapshot = WeathermapEditorHistory\snapshot(wm_test_editor_history_map(), $this->file);
		expect(strlen(serialize($snapshot)))->toBeLessThan(8 * 1024 * 1024);
		expect(strlen(json_encode($snapshot, JSON_THROW_ON_ERROR)))->toBeGreaterThan(8 * 1024 * 1024);
		wm_test_editor_history_move(60);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(0);
		clearstatcache(true, WeathermapEditorHistory\storagePath());
		expect(filesize(WeathermapEditorHistory\storagePath()))->toBeLessThanOrEqual(8 * 1024 * 1024);
	
});

it('configuration rendering failure does not write the destination', function () {
		$map = wm_test_editor_history_map();
		$before = file_get_contents($this->file);
		stream_wrapper_unregister('php');
		set_error_handler(static fn (): bool => true);
		try {
			expect($map->ConfigText())->toBeFalse();
			expect($map->WriteConfig($this->file))->toBeFalse();
		} finally {
			restore_error_handler();
			stream_wrapper_restore('php');
		}
		expect(file_get_contents($this->file))->toBe($before);
	
});

it('untouched raw node and link dialogs preserve both stacks and exact root bytes', function () {
		foreach (['node' => 'a', 'link' => 'a-b'] as $type => $name) {
			$original = file_get_contents($this->file);
			wm_test_editor_history_move(60);
			$history = wm_test_editor_history_history('undo');
			wm_test_editor_history_request('fetch_config', ['item_type' => $type, 'item_name' => $name]);
			ob_start(); fetchConfig($this->file); $dialog = ob_get_clean();
			foreach (["\n", "\r\n", "\r"] as $newline) {
				wm_test_editor_history_request('set_' . $type . '_config', [$type . '_name' => $name, 'item_configtext' => str_replace("\n", $newline, $dialog)]);
				$save = $type === 'node' ? 'setNodeConfig' : 'setLinkConfig';
				$save($this->file);
				expect(http_response_code())->toBe(200);
				expect(file_get_contents($this->file))->toBe($original);
				expect(wm_test_editor_history_history('history_status'))->toBe($history);
			}
			wm_test_editor_history_history('redo');
			expect((int) wm_test_editor_history_map()->nodes['a']->x)->toBe(60);
			wm_test_editor_history_history('undo');
		}
	
});

it('intentional raw whitespace edits still clear redo and can be undone', function () {
		wm_test_editor_history_move(60);
		wm_test_editor_history_history('undo');
		$original = file_get_contents($this->file);
		wm_test_editor_history_request('fetch_config', ['item_type' => 'link', 'item_name' => 'a-b']);
		ob_start(); fetchConfig($this->file); $dialog = ob_get_clean();
		$changed = str_replace('BANDWIDTH', ' BANDWIDTH', $dialog) . "\n";
		wm_test_editor_history_request('set_link_config', ['link_name' => 'a-b', 'item_configtext' => $changed]);
		setLinkConfig($this->file);
		expect(file_get_contents($this->file))->not->toBe($original);
		$status = wm_test_editor_history_history('history_status');
		expect($status['undo'])->toBe(1);
		expect($status['redo'])->toBe(0);
		wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($original);
	
});

it('untouched colours after undo keep bytes and redo without an explicit pulse hint', function () {
		require_once 'lib/editor.colours.php';
		file_put_contents($this->file, "SCALE DEFAULT 0 100 0 255 0 0\n" . file_get_contents($this->file));
		$original = file_get_contents($this->file);
		wm_test_editor_history_move(60);
		$history = wm_test_editor_history_history('undo');
		$data = wm_asset_colour_data(wm_test_editor_history_map());
		foreach ($data['rows'] as &$row) {
			$row['bottom'] = number_format($row['bottom'], 6, '.', '');
			$row['top'] = number_format($row['top'], 6, '.', '');
		}
		unset($row);
		wm_test_editor_history_saveColours($data);
		expect(file_get_contents($this->file))->toBe($original);
		expect(wm_test_editor_history_history('history_status'))->toBe($history);
		// Numeric-looking labels remain text and must not compare loosely.
		$data['rows'][0]['tag'] = '00';
		wm_test_editor_history_saveColours($data);
		expect(wm_asset_colour_data(wm_test_editor_history_map())['rows'][0]['tag'])->toBe('00');
		expect(wm_test_editor_history_history('history_status')['redo'])->toBe(0);
		wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($original);
		$data = wm_asset_colour_data(wm_test_editor_history_map()); $data['pulse'] = false;
		wm_test_editor_history_saveColours($data);
		expect(wm_asset_colour_data(wm_test_editor_history_map())['pulse'])->toBeFalse();
		wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($original);
	
});

it('redo cannot reintroduce a deleted image used only through an external include', function () {
		$asset = 'images/objects/history-include-' . bin2hex(random_bytes(6)) . '.png';
		file_put_contents($asset, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX1sAAAAASUVORK5CYII='));
		$include = $this->directory . '/external-include.conf';
		file_put_contents($include, "NODE included\n LABEL Included\n ICON $asset\n POSITION 300 100\n");
		$original = file_get_contents($this->file);
		try {
			wm_test_editor_history_request('set_map_properties');
			$map = wm_test_editor_history_map();
			$map->has_includes = true;
			$map->include_directives[] = $include;
			expect(wm_editor_write_config($map, $this->file))->toBeTrue();
			expect(http_response_code())->toBe(200);
			expect(wm_test_editor_history_map()->nodes)->toHaveKey('included');
			expect(file_get_contents($this->file))->not->toContain($asset);
			expect(WeathermapEditorHistory\snapshot(wm_test_editor_history_map(), $this->file)['assets'])->toContain($asset);
			wm_test_editor_history_history('undo');
			expect(file_get_contents($this->file))->toBe($original);
			expect(wm_test_editor_history_history('redo'))->not->toHaveKey('error');
			expect(wm_test_editor_history_map()->nodes)->toHaveKey('included');
			wm_test_editor_history_history('undo');
			unlink($asset);
			expect(wm_test_editor_history_history('redo'))->toHaveKey('error');
			expect(http_response_code())->toBe(500);
			expect(file_get_contents($this->file))->toBe($original);
			expect(wm_test_editor_history_history('history_status')['redo'])->toBe(1);
		} finally { if (is_file($asset)) unlink($asset); }
	
});

it('older history without complete asset metadata is discarded safely', function () {
		wm_test_editor_history_move(60);
		$original = file_get_contents($this->file);
		WeathermapEditorHistory\load();
		$key = WeathermapEditorHistory\key($this->file);
		unset($GLOBALS['weathermap_editor_history'][$key]['undo'][0]['snapshot']['assets']);
		WeathermapEditorHistory\persist();
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(0);
		expect(file_get_contents($this->file))->toBe($original);
		wm_test_editor_history_move(80);
		expect(wm_test_editor_history_history('history_status')['undo'])->toBe(1);
		wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($original);
	
});

it('untouched colours with included named scale preserve redo and local row order matters', function () {
		require_once 'lib/editor.colours.php';
		$include = $this->directory . '/shared-scale.conf';
		file_put_contents($include, "SCALE Shared 0 50 0 255 0 Low\nSCALE Shared 50 100 255 0 0 High\n");
		file_put_contents($this->file, "INCLUDE $include\n" . file_get_contents($this->file));
		$original = file_get_contents($this->file);
		wm_test_editor_history_move(60); $history = wm_test_editor_history_history('undo');
		$data = wm_asset_colour_data(wm_test_editor_history_map());
		wm_test_editor_history_saveColours($data);
		expect(file_get_contents($this->file))->toBe($original);
		expect(wm_test_editor_history_history('history_status'))->toBe($history);
		$indices = array_keys(array_filter($data['rows'], fn($row) => $row['scale'] === 'DEFAULT'));
		[$data['rows'][$indices[0]], $data['rows'][$indices[1]]] = [$data['rows'][$indices[1]], $data['rows'][$indices[0]]];
		wm_test_editor_history_saveColours($data);
		expect(file_get_contents($this->file))->not->toBe($original);
		expect(wm_test_editor_history_history('history_status')['redo'])->toBe(0);
		wm_test_editor_history_history('undo');
		expect(file_get_contents($this->file))->toBe($original);
	
});

it('undo redo synchronize the registered title cache only when title changes', function () {
		file_put_contents($this->file, "TITLE Original title\n" . file_get_contents($this->file));
		wm_test_editor_history_request('set_map_properties', ['map_title' => 'Changed title', 'map_legend' => 'Traffic', 'map_stamp' => 'Created',
			'map_width' => 600, 'map_height' => 300, 'map_bgfile' => '--NONE--', 'map_linkdefaultwidth' => 7,
			'map_linkdefaultbwin' => '100M', 'map_linkdefaultbwout' => '100M']);
		setMapProperties($this->file);
		$GLOBALS['__test_db_calls'] = [];
		wm_test_editor_history_history('history_status'); expect($GLOBALS['__test_db_calls'])->toBe([]);
		wm_test_editor_history_history('undo');
		expect(wm_test_editor_history_map()->title)->toBe('Original title');
		expect($GLOBALS['__test_db_calls'][0]['params'])->toBe(['Original title', basename($this->file)]);
		expect($GLOBALS['__test_db_calls'][0]['sql'])->toContain('titlecache');
		$GLOBALS['__test_db_calls'] = [];
		wm_test_editor_history_history('redo');
		expect(wm_test_editor_history_map()->title)->toBe('Changed title');
		expect($GLOBALS['__test_db_calls'][0]['params'])->toBe(['Changed title', basename($this->file)]);
		wm_test_editor_history_move(80); $GLOBALS['__test_db_calls'] = [];
		wm_test_editor_history_history('undo');
		expect($GLOBALS['__test_db_calls'])->toBe([]);
		wm_test_editor_history_request('redo', ['config_revision' => str_repeat('0', 64)]);
		ob_start(); WeathermapEditorHistory\handle($this->file, 'redo'); ob_end_clean();
		expect(http_response_code())->toBe(409);
		expect($GLOBALS['__test_db_calls'])->toBe([]);
	
});
