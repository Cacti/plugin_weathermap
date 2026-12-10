<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2022-2026 The Cacti Group, Inc.                           |
 |                                                                         |
 | Based on the Original Plugin developed by Howard Jones                  |
 |                                                                         |
 | Copyright (C) 2005-2022 Howard Jones and contributors                   |
 |                                                                         |
 | Permission is hereby granted, free of charge, to any person obtaining   |
 | a copy of this software and associated documentation files              |
 | (the "Software"), to deal in the Software without restriction,          |
 | including without limitation the rights to use, copy, modify, merge,    |
 | publish, distribute, sublicense, and/or sell copies of the Software,    |
 | and to permit persons to whom the Software is furnished to do so,       |
 | subject to the following conditions:                                    |
 |                                                                         |
 | The above copyright notice and this permission notice shall be          |
 | included in all copies or substantial portions of the Software.         |
 |                                                                         |
 | THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND,         |
 | EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES         |
 | OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND                |
 | NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS     |
 | BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN      |
 | ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN       |
 | CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE        |
 | SOFTWARE.                                                               |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | Extensions to Howard Jones' original work are designed, written, and    |
 | maintained by the Cacti Group.                                          |
 |                                                                         |
 | Howard Jones was the original author of Weathermap.  You can reach      |
 | him at: howie@thingy.com                                                |
 +-------------------------------------------------------------------------+
 | http://www.network-weathermap.com/                                      |
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/


// Run page functions in a child process so headers and Cacti stubs stay isolated.
$root = dirname(__DIR__, 2);

/** Load one production function without executing its page controller. */
function load_page_function($path, $name) {
	$source = file_get_contents($path);
	$start = strpos($source, 'function ' . $name . '(');
	if ($start === false) throw new RuntimeException('Missing function: ' . $name);
	$tokens = token_get_all('<?php ' . substr($source, $start));
	$code = '';
	$depth = 0;
	$opened = false;
	foreach (array_slice($tokens, 1) as $token) {
		$text = is_array($token) ? $token[1] : $token;
		$code .= $text;
		if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
			$depth++;
			$opened = true;
		} elseif ($token === '}') {
			$depth--;
			if ($opened && $depth === 0) break;
		}
	}
	eval($code);
}

set_error_handler(static function ($severity, $message) {
	if (error_reporting() & $severity) throw new RuntimeException($message);
	return false;
});
function get_nfilter_request_var($name) { return $GLOBALS['request'][$name] ?? ''; }
function get_request_var($name) { return get_nfilter_request_var($name); }
function isset_request_var($name) { return isset($GLOBALS['request'][$name]); }
function db_fetch_cell_prepared($sql, $params) { return 'Core & WAN'; }
function html_escape($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function __($text, ...$args) { return $text; }
function __esc($text, ...$args) { return html_escape($text); }
function html_start_box(...$args) { print '<table>'; }
function html_end_box() { print '</table>'; }
function form_start(...$args) { print '<form>'; }
function form_end() { print '</form>'; }
function top_header() {}
function wm_mgmt_post_script() {}
function cacti_sizeof($value) { return count($value); }
function read_config_option($name) { return 'png'; }
function weathermap_translate_id($id) { return 123; }
function is_weathermap_allowed($id, $user) { return true; }
function db_fetch_row_prepared($sql, $params) { return ['filehash' => '399fixture' . getmypid()]; }
class WeatherMap {
	public $context;
	public $sizedebug;
	public $nodes;
	public $links;
	public function __construct() {
		$this->nodes = ['present' => (object)['selected' => 0]];
		$this->links = ['present' => (object)['selected' => 0]];
	}
	public function DrawMap(...$args) {
		print json_encode([$this->nodes['present']->selected, $this->links['present']->selected]);
	}
}
function wm_editor_read_config($map, $file) { return true; }

$mode = $argv[1];
http_response_code(200);
ob_start();
if ($mode === 'group') {
	load_page_function($root . '/weathermap-cacti-plugin-mgmt.php', 'weathermap_group_form');
	weathermap_group_form(42);
} elseif ($mode === 'action') {
	$actions = ['1' => 'Delete'];
	$request = ['drp_action' => ($argv[2] === 'array' ? ['1'] : $argv[2])];
	load_page_function($root . '/weathermap-cacti-plugin-mgmt.php', 'weathermap_form_actions');
	weathermap_form_actions();
} elseif ($mode === 'selection') {
	load_page_function($root . '/lib/editor.actions.php', 'drawMap');
	drawMap('map.conf', $argv[2], false, false);
} elseif ($mode === 'config') {
	load_page_function($root . '/lib/editor.actions.php', 'showConfig');
	$file = tempnam(sys_get_temp_dir(), 'wm399-');
	file_put_contents($file, "TITLE test\n");
	if ($argv[2] === 'missing') unlink($file);
	if ($argv[2] === 'directory') { unlink($file); mkdir($file); }
	if ($argv[2] === 'unreadable') chmod($file, 0000);
	try { showConfig($file); } finally {
		if (is_dir($file)) rmdir($file);
		elseif (is_file($file)) { chmod($file, 0600); unlink($file); }
	}
} elseif ($mode === 'image') {
	$request = ['action' => $argv[2], 'id' => '0123456789abcdef0123'];
	$_SESSION['sess_user_id'] = 1;
	$name = '399fixture' . getmypid() . ($argv[2] === 'viewthumb' ? '.thumb' : '') . '.png';
	$file = $root . '/output/' . $name;
	if ($argv[3] === 'present' || $argv[3] === 'unreadable') file_put_contents($file, 'PNG fixture');
	if ($argv[3] === 'unreadable') chmod($file, 0000);
	if ($argv[3] === 'directory') mkdir($file);
	$source = file_get_contents($root . '/weathermap-cacti-plugin.php');
	$start = strpos($source, "\tcase 'viewthumb':");
	$end = strpos($source, "\n\t\tbreak;", $start) + strlen("\n\t\tbreak;");
	$code = substr($source, $start, $end - $start);
	$code = str_replace('__DIR__', var_export($root, true), $code);
	try { eval("switch (get_request_var('action')) {" . $code . '}'); } finally {
		if (is_dir($file)) rmdir($file);
		elseif (is_file($file)) { chmod($file, 0600); unlink($file); }
	}
}
$body = ob_get_clean();
print json_encode(['status' => http_response_code(), 'body' => $body]);
