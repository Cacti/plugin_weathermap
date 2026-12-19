<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

require_once __DIR__ . '/../bootstrap-unit.php';

/**
 * The top-level names .gitattributes keeps out of `git archive` output.  A glob
 * pattern cannot be evaluated here and could hide a required file, so it fails
 * loudly instead of being skipped.
 */
function release_export_ignored(string $root): array {
	$ignored = [];

	foreach (file($root . '/.gitattributes', FILE_IGNORE_NEW_LINES) as $line) {
		if (!preg_match('#^(\S+)\s+(?:.*\s)?export-ignore(?:\s|$)#', $line, $m)) {
			continue;
		}

		if (preg_match('#[*?\[\\\\]#', $m[1])) {
			throw new RuntimeException("Cannot evaluate the export-ignore pattern '{$m[1]}'");
		}

		$name = trim($m[1], '/');

		if ($name !== '' && !str_contains($name, '/')) {
			$ignored[] = $name;
		}
	}

	return $ignored;
}

/**
 * The top-level names in the repository: tracked files when git can list them,
 * otherwise null.  A working directory also holds untracked files such as
 * Infection's logs, which are no part of a release.
 */
function release_tracked_top_level(string $root): ?array {
	$out = [];
	$cmd = 'git -C ' . escapeshellarg($root) . ' ls-files -z 2>/dev/null';
	$raw = @shell_exec($cmd);

	if (!is_string($raw) || $raw === '') {
		return null;
	}

	foreach (explode("\0", rtrim($raw, "\0")) as $path) {
		$top = explode('/', $path)[0];
		$out[$top] = is_dir($root . '/' . $top) ? $top . '/' : $top;
	}

	return array_values($out);
}

/** The top-level files and directories a release archive holds, by the repository's own rules. */
function release_top_level(string $root, array $userData): ?array {
	$tracked = release_tracked_top_level($root);

	if ($tracked === null) {
		return null;
	}

	$ignored = release_export_ignored($root);

	return array_values(array_filter($tracked, static function (string $entry) use ($ignored, $userData): bool {
		$name = rtrim($entry, '/');

		return !str_starts_with($name, '.git') && !in_array($name, $ignored, true) && !in_array($name, $userData, true);
	}));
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

		foreach (['.github', 'tests', 'phpunit.xml', 'infection.json', 'BACKLOG.md', 'SECURITY-AUDIT.md', '.gitattributes', '.gitignore'] as $name) {
			expect($ignored)->toContain($name);
		}
	});

	it('leaves the repository metadata files out of git archive', function () use ($root): void {
		if (trim((string) @shell_exec('git --version 2>/dev/null')) === '') {
			test()->markTestSkipped('git is not available.');
		}

		// A scratch repository holding this tree's own rules, so the check does not depend on how the tree was checked out.
		$tmp = sys_get_temp_dir() . '/wm-archive-' . bin2hex(random_bytes(5));
		mkdir($tmp, 0700);
		$git = 'git -C ' . escapeshellarg($tmp) . ' -c user.name=t -c user.email=t@example.invalid -c commit.gpgsign=false ';

		foreach (['.gitattributes', '.gitignore'] as $file) {
			copy($root . '/' . $file, $tmp . '/' . $file);
		}
		file_put_contents($tmp . '/setup.php', "<?php\n");
		shell_exec($git . 'init -q 2>&1 && ' . $git . 'add . 2>&1 && ' . $git . 'commit -q -m x 2>&1');
		$names = preg_split('/\R/', trim((string) shell_exec($git . 'archive --format=tar HEAD 2>/dev/null | tar -t 2>/dev/null')));

		$entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

		foreach ($entries as $entry) {
			$entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}
		rmdir($tmp);

		expect($names)->toContain('setup.php');
		expect($names)->not->toContain('.gitattributes');
		expect($names)->not->toContain('.gitignore');
	});

	it('keeps everything a release archive holds in the manifest and nothing it leaves out', function () use ($root): void {
		$manifest = json_decode((string) file_get_contents($root . '/manifest.json'), true);
		// Whitelisted paths hold user data, so a release neither lists nor replaces them.
		$userData = array_map(static fn (string $path): string => explode('/', trim($path, '/'))[0], $manifest['whitelist']);
		$expected = $manifest['expected'];
		$shipped  = release_top_level($root, $userData);
		$ignored  = release_export_ignored($root);

		// Without git (a copy of the tree) only what needs no listing is checked.
		foreach ($expected as $entry) {
			expect($ignored)->not->toContain(rtrim($entry, '/'));
			expect(file_exists($root . '/' . rtrim($entry, '/')))->toBeTrue("manifest expects missing $entry");
		}

		if ($shipped === null) {
			return;
		}

		sort($expected);
		sort($shipped);
		expect($shipped)->toBe($expected);
	});

	it('refuses an export-ignore glob it cannot evaluate', function () use ($root): void {
		$tmp = sys_get_temp_dir() . '/wm-glob-' . bin2hex(random_bytes(6));
		mkdir($tmp . '/tests/bin', 0777, true);
		copy($root . '/tests/bin/validate-manifest.php', $tmp . '/tests/bin/validate-manifest.php');
		file_put_contents($tmp . '/manifest.json', json_encode(['expected' => ['manifest.json'], 'whitelist' => []]));

		foreach (['*.php export-ignore', '/lib/** export-ignore', '/tests/[a-z]* export-ignore'] as $rule) {
			file_put_contents($tmp . '/.gitattributes', "$rule\n");
			$out = [];
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp . '/tests/bin/validate-manifest.php') . ' 2>&1', $out, $code);
			expect($code)->toBe(2, $rule);
			expect(implode("\n", $out))->toContain('Cannot evaluate');
		}

		file_put_contents($tmp . '/.gitattributes', "*.php export-ignore\n");
		expect(fn () => release_export_ignored($tmp))->toThrow(RuntimeException::class);

		foreach (['/tests/bin/validate-manifest.php', '/manifest.json', '/.gitattributes'] as $file) {
			unlink($tmp . $file);
		}
		rmdir($tmp . '/tests/bin');
		rmdir($tmp . '/tests');
		rmdir($tmp);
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
