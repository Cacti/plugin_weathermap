<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group, Inc.                           |
 +-------------------------------------------------------------------------+
*/

it('escapes html in group tab names', function () {
	$plugin = dirname(__DIR__, 2);
	$script = tempnam(sys_get_temp_dir(), 'wm-tab-esc-');
	file_put_contents($script, '<?php
require ' . var_export(dirname(__DIR__) . '/bootstrap-unit.php', true) . ';
$GLOBALS["fixture_tabs"] = [1 => "Core", 7 => "<img src=x onerror=alert(1)>"];
function weathermap_get_valid_tabs() { return $GLOBALS["fixture_tabs"]; }
$source = (string) file_get_contents(' . var_export($plugin . '/weathermap-cacti-plugin.php', true) . ');
$start  = strpos($source, "function weathermap_tabs(");
$end    = strpos($source, "\n/**", $start);
eval(substr($source, $start, $end - $start));
ob_start();
weathermap_tabs(1);
echo (string) ob_get_clean();
');
	try {
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $lines, $status);
		$html = implode("\n", $lines);
		expect($status)->toBe(0)
			->and($html)->not->toContain('<img')
			->and($html)->toContain('&lt;img src=x onerror=alert(1)&gt;');
	} finally {
		@unlink($script);
	}
});
