<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

if (!function_exists('get_selected_theme')) {
	/**
	 * Cacti's theme lookup, used when a standalone HTMLOUTPUTFILE is written.
	 */
	function get_selected_theme(): string {
		return 'modern';
	}
}

/**
 * Run the real poller loop over fixture maps whose OUTPUTFILE directives point
 * inside and outside the plugin output directory.  The engine is loaded, so
 * each test runs in its own process.
 */

function wm_test_poller_output_confinement_poll(string $directives): void {
		$plugin = test()->plugin;
		file_put_contents($plugin . '/configs/map.conf', "WIDTH 120\nHEIGHT 80\n" . $directives . "NODE a\n\tPOSITION 60 40\n");

		$root   = dirname(__DIR__, 2);
		$script = tempnam(sys_get_temp_dir(), 'wm-poller-run-');
		file_put_contents($script, '<?php
require ' . var_export(__DIR__ . '/../bootstrap-unit.php', true) . ';
if (!function_exists("get_selected_theme")) {
	function get_selected_theme(): string { return "modern"; }
}
require_once ' . var_export($root . '/setup.php', true) . ';
require_once ' . var_export($root . '/lib/poller-common.php', true) . ';
$GLOBALS["__test_config_options"] = ["weathermap_output_format" => "png", "weathermap_thumbsize" => "100"];
$GLOBALS["__test_cacti_log"] = [];
$GLOBALS["config"]["rra_path"] = ' . var_export($plugin . '/rra', true) . ';
$GLOBALS["__test_db_fetch_assoc"] = fn (string $sql): array => str_contains($sql, "FROM weathermap_maps m") ? [[
	"id" => 1,
	"configfile" => "map.conf",
	"filehash" => "abc123",
	"group_id" => 1,
	"groupname" => "Maps",
	"schedule" => "*",
]] : [];
weathermap_run_maps(' . var_export($plugin, true) . ', true, [1]);
echo json_encode($GLOBALS["__test_cacti_log"]);
');
		try {
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>/dev/null', $lines, $status);
			expect($status)->toBe(0);
			$decoded = json_decode(implode("\n", $lines), true);
			$GLOBALS['__test_cacti_log'] = is_array($decoded) ? $decoded : [];
		} finally {
			@unlink($script);
		}
}

function wm_test_poller_output_confinement_warnings(): array {
		return array_values(array_filter($GLOBALS['__test_cacti_log'], fn (string $line): bool => str_contains($line, 'WMPOLL08')));

}

beforeEach(function () {
		$this->plugin = realpath(sys_get_temp_dir()) . '/wm-poller-' . bin2hex(random_bytes(6));
		mkdir($this->plugin);
		mkdir($this->plugin . '/output');
		mkdir($this->plugin . '/configs');
		symlink(dirname(__DIR__, 2) . '/lib', $this->plugin . '/lib');

		require_once dirname(__DIR__, 2) . '/setup.php';
		require_once dirname(__DIR__, 2) . '/lib/poller-common.php';

		$GLOBALS['__test_config_options'] = ['weathermap_output_format' => 'png', 'weathermap_thumbsize' => '100'];
		$GLOBALS['__test_cacti_log']      = [];
		// read by the RRD datasource when the engine loads its plugins
		$GLOBALS['config']['rra_path'] = $this->plugin . '/rra';
	
});

afterEach(function () {
		if (is_file($this->plugin . '/output/.weathermap-render.lock')) {
			unlink($this->plugin . '/output/.weathermap-render.lock');
		}

		foreach (['output', 'configs'] as $directory) {
			array_map('unlink', glob($this->plugin . '/' . $directory . '/*') ?: []);
			rmdir($this->plugin . '/' . $directory);
		}

		array_map('unlink', glob($this->plugin . '/*.*') ?: []);
		unlink($this->plugin . '/lib');
		rmdir($this->plugin);
	
});

it('output files inside the output directory are written', function () {
		wm_test_poller_output_confinement_poll("HTMLOUTPUTFILE inside.html\nIMAGEOUTPUTFILE copy.png\nDATAOUTPUTFILE output/data.txt\n");

		expect((string) file_get_contents($this->plugin . '/output/inside.html'))->toContain('<map');
		expect($this->plugin . '/output/copy.png')->toBeFile();
		expect($this->plugin . '/output/data.txt')->toBeFile();
		expect(wm_test_poller_output_confinement_warnings())->toBe([]);
	
});

it('output files outside the output directory are refused', function () {
		wm_test_poller_output_confinement_poll("HTMLOUTPUTFILE ../escape.html\nIMAGEOUTPUTFILE " . $this->plugin . "/escape.png\nDATAOUTPUTFILE escape.php\n");

		expect(dirname($this->plugin) . '/escape.html')->not->toBeFile();
		expect($this->plugin . '/escape.png')->not->toBeFile();
		expect($this->plugin . '/output/escape.php')->not->toBeFile();
		expect(wm_test_poller_output_confinement_warnings())->toHaveCount(3);
		// the map itself is still drawn into the output directory
		expect($this->plugin . '/output/abc123.png')->toBeFile();
	
});

it('data output file cannot create an includable html', function () {
		// output/weathermap_<id>.html is the file the graph tree include()s, so
		// a data file (which carries node/link names verbatim) must not be able
		// to land there as an includable .html.
		wm_test_poller_output_confinement_poll("DATAOUTPUTFILE weathermap_1.html\n");

		expect($this->plugin . '/output/weathermap_1.html')->not->toBeFile();
		expect(wm_test_poller_output_confinement_warnings())->toHaveCount(1);
	
});
