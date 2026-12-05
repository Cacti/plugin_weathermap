<?php
/*
 * Run every translatable format string through sprintf() with exactly as many
 * arguments as it names, the way the plugin does once Cacti has translated it.
 *
 * PHP 8 throws on a string PHP 7 let through, such as a trailing or unpaired
 * percent sign ("100%%%"), so the strings are run on the interpreter that
 * will serve them. A warning or notice counts as a failure too.
 *
 * Usage: php sprintf-formats.php formats.json
 * Exits 1 when any string fails, 2 on bad input.
 */

error_reporting(-1);
set_error_handler(static function (int $severity, string $message): never {
	throw new ErrorException($message, 0, $severity);
});

$rows = json_decode((string) @file_get_contents($argv[1] ?? ''), true);

if (!is_array($rows)) {
	fwrite(STDERR, "usage: php sprintf-formats.php formats.json\n");
	exit(2);
}

$pattern = '/%%|%(?:(\d+)\$)?(?:[-+ 0]|\'.)*\d*(?:\.\d+)?[bcdeEfFgGosuxX]/';
$failed  = 0;

foreach ($rows as $row) {
	$text  = (string) $row['text'];
	$count = 0;

	if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
		$next = 0;

		foreach ($matches as $match) {
			if ($match[0] === '%%') {
				continue;
			}

			$count = max($count, ($match[1] ?? '') !== '' ? (int) $match[1] : ++$next);
		}
	}

	// A space is a padding flag, so "50% of" is read as the octal conversion "% o"
	// and takes an argument the caller never passes.
	if (preg_match('/% +[bcdeEfFgGosuxX]/', str_replace('%%', '', $text))) {
		$failed++;
		fwrite(STDERR, sprintf("%s:%d: a percent sign followed by a space and a letter is read as a conversion\n    %s\n", $row['file'], $row['line'], json_encode($text, JSON_UNESCAPED_UNICODE)));

		continue;
	}

	try {
		// Only whether it throws matters; the formatted text is discarded.
		$formatted = sprintf($text, ...array_fill(0, $count, '1'));
		unset($formatted);
	} catch (Throwable $error) {
		$failed++;
		fwrite(STDERR, sprintf("%s:%d: %s: %s\n    %s\n", $row['file'], $row['line'], $error::class, $error->getMessage(), json_encode($text, JSON_UNESCAPED_UNICODE)));
	}
}

echo count($rows) . ' format strings run on PHP ' . PHP_VERSION . ", $failed failed.\n";
exit($failed > 0 ? 1 : 0);
