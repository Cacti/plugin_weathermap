<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

require_once __DIR__ . '/../bootstrap-unit.php';

/** The top-level names .gitattributes keeps out of `git archive` output. */
function release_export_ignored(string $root): array {
	$ignored = [];

	foreach (file($root . '/.gitattributes', FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('#^/?([^\s/]+)/?\s+(?:.*\s)?export-ignore(?:\s|$)#', $line, $m)) {
			$ignored[] = $m[1];
		}
	}

	return $ignored;
}

/** The top-level files and directories a release archive holds, by the repository's own rules. */
function release_top_level(string $root, array $userData): array {
	$ignored = release_export_ignored($root);
	$shipped = [];

	foreach (scandir($root) as $entry) {
		if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.git') || in_array($entry, $ignored, true) || in_array($entry, $userData, true)) {
			continue;
		}

		$shipped[] = is_dir($root . '/' . $entry) ? $entry . '/' : $entry;
	}

	return $shipped;
}

describe('release tooling', function (): void {
	$root = dirname(__DIR__, 2);

	it('mutates the source directories phpunit.xml covers', function () use ($root): void {
		$infection = json_decode((string) file_get_contents($root . '/infection.json'), true);
		$phpunit   = simplexml_load_file($root . '/phpunit.xml');
		$covered   = [];

		foreach ($phpunit->source->include->directory as $dir) {
			$covered[] = (string) $dir;
		}

		$mutated = $infection['source']['directories'];

		foreach ($mutated as $dir) {
			expect(is_dir($root . '/' . $dir))->toBeTrue("infection.json names a missing directory: $dir");
		}

		sort($covered);
		sort($mutated);
		expect($mutated)->toBe($covered);
	});

	it('export-ignores the development files a release must not ship', function () use ($root): void {
		$ignored = release_export_ignored($root);

		foreach (['.github', 'tests', 'phpunit.xml', 'infection.json', 'BACKLOG.md', 'SECURITY-AUDIT.md'] as $name) {
			expect($ignored)->toContain($name);
		}
	});

	it('keeps everything a release archive holds in the manifest and nothing it leaves out', function () use ($root): void {
		$manifest = json_decode((string) file_get_contents($root . '/manifest.json'), true);
		// Whitelisted paths hold user data, so a release neither lists nor replaces them.
		$userData = array_map(static fn (string $path): string => explode('/', trim($path, '/'))[0], $manifest['whitelist']);
		$expected = $manifest['expected'];
		$shipped  = release_top_level($root, $userData);

		sort($expected);
		sort($shipped);
		expect($shipped)->toBe($expected);
	});

	it('lets validate-manifest.php skip the entries .gitattributes export-ignores', function () use ($root): void {
		$tmp = sys_get_temp_dir() . '/wm-manifest-' . bin2hex(random_bytes(6));
		mkdir($tmp . '/tests/bin', 0777, true);
		copy($root . '/tests/bin/validate-manifest.php', $tmp . '/tests/bin/validate-manifest.php');
		file_put_contents($tmp . '/manifest.json', json_encode(['expected' => ['INFO', 'manifest.json', 'setup.php'], 'whitelist' => []]));
		file_put_contents($tmp . '/.gitattributes', "* text=auto eol=lf\n/infection.json export-ignore\n/docs-dev export-ignore\n");
		file_put_contents($tmp . '/INFO', '');
		file_put_contents($tmp . '/setup.php', '');
		file_put_contents($tmp . '/infection.json', '{}');
		mkdir($tmp . '/docs-dev');

		$run = static function () use ($tmp): array {
			$out = [];
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp . '/tests/bin/validate-manifest.php') . ' 2>&1', $out, $code);

			return [$code, implode("\n", $out)];
		};

		[$code, $out] = $run();
		expect($code)->toBe(0, $out);

		file_put_contents($tmp . '/stray.txt', '');
		[$code, $out] = $run();
		expect($code)->toBe(1);
		expect($out)->toContain('stray.txt');

		foreach (['/tests/bin/validate-manifest.php', '/manifest.json', '/.gitattributes', '/INFO', '/setup.php', '/infection.json', '/stray.txt'] as $file) {
			unlink($tmp . $file);
		}
		rmdir($tmp . '/tests/bin');
		rmdir($tmp . '/tests');
		rmdir($tmp . '/docs-dev');
		rmdir($tmp);
	});
});
