<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2022-2026 The Cacti Group, Howard Jones                    |
 | Licensed under the GNU General Public License, version 2.              |
 +-------------------------------------------------------------------------+
*/

/*
 * The management page and the editor refuse a state-changing action that
 * does not arrive by POST (wm_require_post()). These tests run each real page
 * in its own PHP process, behind tests/support/PostGuardAuth.php in place of
 * Cacti's auth.php, and check the response and what the request changed.
 */

const WM_POSTGUARD_MAP = 'postguard.conf';

const WM_POSTGUARD_MAP_TEXT = "TITLE Post guard\n";

/**
 * Remove a directory tree, deleting symbolic links without following them.
 *
 * @param string $path Directory or file.
 *
 * @return void
 */
function wm_postguard_remove(string $path): void {
	if (is_link($path) || is_file($path)) {
		unlink($path);

		return;
	}

	foreach (array_diff(scandir($path), ['.', '..']) as $entry) {
		wm_postguard_remove($path . '/' . $entry);
	}

	rmdir($path);
}

/**
 * Run a Weathermap page in its own PHP process.
 *
 * The process runs in a temporary Cacti tree whose include/auth.php loads
 * the stand-in and whose plugins/weathermap links to this checkout. The
 * working directory holds a configs directory with one map file, so the
 * editor reads and writes maps there.
 *
 * @param string               $page    Page file name in the plugin directory.
 * @param string               $method  Request method.
 * @param array<string, mixed> $request Request variables.
 *
 * @return array{status: int|false, writes: array, configs: array<string, string>, stderr: string}
 */
function wm_postguard_run(string $page, string $method, array $request): array {
	$plugin = dirname(__DIR__, 2);
	$base   = realpath(sys_get_temp_dir()) . '/wm-postguard-' . bin2hex(random_bytes(5));
	$cwd    = $base . '/site/page';

	try {
		mkdir($base . '/include', 0700, true);
		mkdir($base . '/lib');
		mkdir($base . '/plugins');
		mkdir($cwd . '/configs', 0700, true);

		file_put_contents($base . '/include/auth.php', '<?php require ' . var_export(dirname(__DIR__) . '/support/PostGuardAuth.php', true) . ";\n");
		file_put_contents($base . '/lib/rrd.php', "<?php\n");
		file_put_contents($cwd . '/configs/' . WM_POSTGUARD_MAP, WM_POSTGUARD_MAP_TEXT);
		symlink($plugin, $base . '/plugins/weathermap');

		// stderr goes to a file so a long warning stream cannot fill the pipe.
		$process = proc_open(
			[PHP_BINARY, '-d', 'display_errors=stderr', $plugin . '/' . $page],
			[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $base . '/stderr.txt', 'w']],
			$pipes,
			$cwd,
			array_merge(getenv(), [
				'WM_POSTGUARD_REQUEST' => json_encode(['base_path' => $base, 'method' => $method, 'request' => $request]),
				'WM_POSTGUARD_RESULT'  => $base . '/result.json',
			])
		);

		fclose($pipes[0]);
		stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		proc_close($process);

		$stderr = (string) file_get_contents($base . '/stderr.txt');

		$result = is_file($base . '/result.json')
			? json_decode((string) file_get_contents($base . '/result.json'), true, 512, JSON_THROW_ON_ERROR)
			: ['status' => false, 'writes' => []];

		$configs = [];

		foreach (array_diff(scandir($cwd . '/configs'), ['.', '..']) as $file) {
			$configs[$file] = (string) file_get_contents($cwd . '/configs/' . $file);
		}

		return $result + ['configs' => $configs, 'stderr' => $stderr];
	} finally {
		wm_postguard_remove($base);
	}
}

expect()->extend('toBeRefusedWithoutChange', function () {
	expect($this->value['status'])->toBe(405, $this->value['stderr'])
		->and($this->value['writes'])->toBeEmpty()
		->and($this->value['configs'])->toBe([WM_POSTGUARD_MAP => WM_POSTGUARD_MAP_TEXT]);

	return $this;
});

describe('weathermap-cacti-plugin-mgmt.php', function (): void {
	it('refuses a GET for the state-changing action', function (string $action): void {
		expect(wm_postguard_run('weathermap-cacti-plugin-mgmt.php', 'GET', ['action' => $action, 'id' => '3']))
			->toBeRefusedWithoutChange();
	})->with([
		'actions', 'enable_poller_output', 'group_update', 'groupadmin_delete', 'chgroup_update',
		'map_settings_delete', 'save', 'perms_add_user', 'perms_delete_user', 'delete_map',
		'deactivate_map', 'activate_map', 'move_map_up', 'move_map_down', 'move_group_up',
		'move_group_down', 'addmap', 'dupmap', 'newmap', 'rebuildnow',
	]);

	it('runs the action when it arrives by POST', function (): void {
		$result = wm_postguard_run('weathermap-cacti-plugin-mgmt.php', 'POST', ['action' => 'deactivate_map', 'id' => '3']);

		expect($result['status'])->not->toBe(405)
			->and($result['writes'])->toHaveCount(1)
			->and($result['writes'][0]['sql'])->toContain('UPDATE weathermap_maps')
			->and($result['writes'][0]['params'])->toBe(['3']);
	});
});

describe('weathermap-cacti-plugin-editor.php', function (): void {
	it('refuses a GET for the state-changing action', function (string $action): void {
		expect(wm_postguard_run('weathermap-cacti-plugin-editor.php', 'GET', ['action' => $action, 'mapname' => WM_POSTGUARD_MAP]))
			->toBeRefusedWithoutChange();
	})->with([
		'newmap', 'newmapcopy', 'set_link_config', 'set_node_config', 'set_note_properties',
		'set_node_properties', 'set_link_properties', 'set_map_properties', 'set_map_style',
		'add_link2', 'place_legend', 'place_stamp', 'via_link', 'move_node', 'link_tidy',
		'retidy', 'retidy_all', 'untidy', 'delete_link', 'add_node', 'editor_settings',
		'delete_node', 'clone_node',
	]);

	it('runs the action when it arrives by POST', function (): void {
		$result = wm_postguard_run('weathermap-cacti-plugin-editor.php', 'POST', ['action' => 'newmap', 'mapname' => 'created.conf']);

		expect($result['status'])->not->toBe(405)
			->and($result['configs'])->toHaveKey('created.conf');
	});
});
