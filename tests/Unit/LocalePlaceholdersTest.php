<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

require_once __DIR__ . '/../bootstrap-unit.php';

/* Cacti's __() runs sprintf() over a translated string whenever it receives
 * extra arguments, and the plugin passes its text domain in that position.  A
 * translation that adds, drops or respells a printf placeholder therefore
 * renders the wrong text (a stray %d becomes the text domain) or shows a
 * literal "% d".  Every msgstr must carry the same placeholders as its msgid. */

/**
 * @return list<array{file: string, line: int, id: string, plural: ?string, str: array<int, string>, php: bool, fuzzy: bool}>
 */
function locale_po_entries(string $path): array {
	$entries = [];
	$cur     = null;
	$field   = null;
	$index   = 0;
	$php     = false;
	$fuzzy   = false;
	$flush   = static function () use (&$entries, &$cur): void {
		// msgfmt leaves a fuzzy entry out of the .mo, so it is never shown.
		if ($cur !== null && $cur['id'] !== '' && !$cur['fuzzy']) {
			$entries[] = $cur;
		}
		$cur = null;
	};

	foreach (file($path, FILE_IGNORE_NEW_LINES) as $n => $line) {
		if (str_starts_with($line, '#,')) {
			$php   = $php || preg_match('/\bphp-format\b/', $line) === 1;
			$fuzzy = $fuzzy || preg_match('/\bfuzzy\b/', $line) === 1;
		} elseif (preg_match('/^msgid "(.*)"$/', $line, $m)) {
			$flush();
			$cur   = ['file' => basename($path), 'line' => $n + 1, 'id' => stripcslashes($m[1]), 'plural' => null, 'str' => [], 'php' => $php, 'fuzzy' => $fuzzy];
			$php   = false;
			$fuzzy = false;
			$field = 'id';
		} elseif ($cur !== null && preg_match('/^msgid_plural "(.*)"$/', $line, $m)) {
			$cur['plural'] = stripcslashes($m[1]);
			$field         = 'plural';
		} elseif ($cur !== null && preg_match('/^msgstr(?:\[(\d+)\])? "(.*)"$/', $line, $m)) {
			$index            = (int) $m[1];
			$cur['str'][$index] = stripcslashes($m[2]);
			$field            = 'str';
		} elseif ($cur !== null && preg_match('/^"(.*)"$/', $line, $m)) {
			if ($field === 'str') {
				$cur['str'][$index] .= stripcslashes($m[1]);
			} else {
				$cur[$field] .= stripcslashes($m[1]);
			}
		}
	}
	$flush();

	return $entries;
}

/* The sorted printf conversions in a string, ignoring a literal %%.  A string
 * flagged php-format is read with the full printf grammar, so "% d" differs from
 * "%d".  Any other string is plain prose where "80% utilisation" is not a
 * conversion, so only the %s and %d forms, with an optional position, count. */
function locale_placeholders(string $text, bool $php): array {
	$text = str_replace('%%', '', $text);
	$re   = $php ? '/%(?:\d+\$)?[-+ 0#]*(?:\d+|\*)?(?:\.\d+)?[a-zA-Z]?/' : '/%(?:\d+\$)?[sd]/';
	preg_match_all($re, $text, $m);
	$found = $m[0];
	sort($found);

	return $found;
}

describe('locale catalogs', function (): void {
	it('keeps every translation placeholder identical to its source string', function (): void {
		$bad = [];

		foreach (glob(dirname(__DIR__, 2) . '/locales/po/*.po') as $path) {
			foreach (locale_po_entries($path) as $e) {
				$allowed = [locale_placeholders($e['id'], $e['php'])];
				if ($e['plural'] !== null) {
					$allowed[] = locale_placeholders($e['plural'], $e['php']);
				}

				foreach ($e['str'] as $form => $str) {
					if ($str === '') {
						continue;
					}
					if (!in_array(locale_placeholders($str, $e['php']), $allowed, true)) {
						$bad[] = sprintf('%s:%d msgid "%s" form %d: "%s"', $e['file'], $e['line'], $e['id'], $form, $str);
					}
				}
			}
		}

		expect($bad)->toBe([]);
	});

	it('reads placeholders the way the check needs', function (): void {
		expect(locale_placeholders('%d Minute', true))->toBe(['%d']);
		expect(locale_placeholders('% d dakika', true))->toBe(['% d']);
		expect(locale_placeholders('1 Kullanıcı', false))->toBe([]);
		expect(locale_placeholders('100%% of %1$s', true))->toBe(['%1$s']);
		expect(locale_placeholders('80% utilisation', false))->toBe([]);
		expect(locale_placeholders('%d Users', false))->toBe(['%d']);
	});
});
