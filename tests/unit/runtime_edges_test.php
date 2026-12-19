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


/** Execute real page code with isolated request and renderer fixtures. */
function wm_runtime_edge($mode, ...$args) {
	$command = array_merge([PHP_BINARY, __DIR__ . '/../fixtures/RuntimeEdges.php', $mode], $args);
	$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
	$output = stream_get_contents($pipes[1]);
	$error = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	expect(proc_close($process))->toBe(0, $error);
	expect($error)->toBe('');
	return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

it('keeps the edited group id separate from its Update button', function () {
	$result = wm_runtime_edge('group');
	$document = new DOMDocument();
	@$document->loadHTML($result['body']);
	$xpath = new DOMXPath($document);
	expect($xpath->evaluate('string(//input[@name="id"]/@value)'))->toBe('42');
	expect($xpath->evaluate('string(//button[@type="submit"])'))->toBe('Update');
});

it('rejects an unknown or malformed bulk action', function ($action) {
	expect(wm_runtime_edge('action', $action))->toBe(['status' => 400, 'body' => '']);
})->with(['missing', '', 'array']);

it('renders after stale selections and still selects existing objects', function ($selection, $expected) {
	$result = wm_runtime_edge('selection', $selection);
	expect($result['status'])->toBe(200);
	expect(json_decode($result['body'], true))->toBe($expected);
})->with([
	['NODE:missing', [0, 0]], ['LINK:missing', [0, 0]],
	['NODE:present', [1, 0]], ['LINK:present', [0, 1]],
]);

it('returns configuration text or a controlled missing-file response', function ($state) {
	$result = wm_runtime_edge('config', $state);
	expect($result)->toBe($state === 'present'
		? ['status' => 200, 'body' => "TITLE test\n"]
		: ['status' => 404, 'body' => '']);
})->with(['present', 'missing', 'directory']);

it('serves map and thumbnail files or returns 404 without PHP warnings', function ($action, $state) {
	$result = wm_runtime_edge('image', $action, $state);
	expect($result)->toBe($state === 'present'
		? ['status' => 200, 'body' => 'PNG fixture']
		: ['status' => 404, 'body' => '']);
})->with(['viewimage', 'viewthumb'])->with(['present', 'missing', 'directory']);

it('handles file-open failures without warnings or a PHP 8 TypeError', function () {
	if (PHP_OS_FAMILY === 'Windows' || (function_exists('posix_geteuid') && posix_geteuid() === 0)) {
		test()->markTestSkipped('Requires Unix file permissions and a non-root user');
	}
	expect(wm_runtime_edge('config', 'unreadable'))->toBe(['status' => 404, 'body' => '']);
	foreach (['viewimage', 'viewthumb'] as $action) {
		expect(wm_runtime_edge('image', $action, 'unreadable'))->toBe(['status' => 404, 'body' => '']);
	}
});
