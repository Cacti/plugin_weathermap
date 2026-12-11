<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

// Pest's Composer proxy exposes the autoloader; PHPUnit needs it in isolated children.
if (!defined('PHPUNIT_COMPOSER_INSTALL') && isset($GLOBALS['_composer_autoload_path'])) {
	define('PHPUNIT_COMPOSER_INSTALL', $GLOBALS['_composer_autoload_path']);
}

/** A group name set by a map manager must not run script in a viewer's group tabs. */
final class GroupTabEscapingTest extends TestCase {
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testGroupTabLabelsAreEscaped(): void {
		$GLOBALS['fixture_tabs'] = [1 => 'Core', 7 => '<img src=x onerror=alert(1)>'];

		/**
		 * Supply the viewer's permitted groups without a database.
		 *
		 * @return array Map of group_id => group name.
		 */
		function weathermap_get_valid_tabs() {
			return $GLOBALS['fixture_tabs'];
		}

		$source = (string) file_get_contents(dirname(__DIR__, 2) . '/weathermap-cacti-plugin.php');
		$start  = strpos($source, 'function weathermap_tabs(');
		$end    = strpos($source, "\n/**", $start);
		$this->assertNotFalse($start);
		eval(substr($source, $start, $end - $start)); // NOSONAR - loads the plugin's own function source for an isolated render

		ob_start();
		weathermap_tabs(1);
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString('<img', $html);
		$this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
	}
}
