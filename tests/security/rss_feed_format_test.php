<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/


/**
 * Render the feed's description item the way weathermap-cacti-plugin.php does.
 *
 * @param  string $maptitle map title, already escaped
 * @return string the rendered item fragment
 */
function wm_render_feed_item($maptitle) {
	ob_start();

	printf('<description>%s</description>
		<link>%s</link>
		<media:thumbnail url="%s"/>
		<media:content url="%s"/>
		<guid isPermaLink="false">%s%s</guid>
		</item>',
		__('Network Weathermap named "%s"', $maptitle, 'weathermap'),
		'LINK', 'THUMB', 'BIG', 'PATH', 'GUID');

	return ob_get_clean();
}

describe('RSS feed rendering', function () {
	/* __() runs its own sprintf, so concatenating its result into printf's
	 * format made the map title part of that format.  A percent sign in a
	 * title then aborted the feed: "Core 100% Uptime" raised a ValueError and
	 * "Link %s Status" an ArgumentCountError, truncating the XML mid document
	 * for that map and every map after it.  action=mrss only needs the View
	 * Weathermaps realm, and 100% in a title is ordinary usage. */
	it('renders a title containing a percent sign', function () {
		$out = wm_render_feed_item('Core 100% Uptime');

		expect($out)->toContain('Core 100% Uptime');
		expect($out)->toContain('</item>');
	});

	it('renders a title containing a format specifier', function () {
		$out = wm_render_feed_item('Link %s Status');

		expect($out)->toContain('Link %s Status');
		expect($out)->toContain('</item>');
	});

	it('renders a title containing a doubled percent', function () {
		expect(wm_render_feed_item('Fifty %% Load'))->toContain('</item>');
	});

	it('still binds every url placeholder to the right argument', function () {
		$out = wm_render_feed_item('Core 100% Uptime');

		expect($out)->toContain('<link>LINK</link>');
		expect($out)->toContain('url="THUMB"');
		expect($out)->toContain('url="BIG"');
		expect($out)->toContain('>PATHGUID<');
	});

	it('never builds the printf format by concatenating a translated title', function () {
		$source = file_get_contents(dirname(__DIR__, 2) . '/weathermap-cacti-plugin.php');

		// printf('...' . __(...) . '...') puts caller data into the format string.
		expect($source)->not->toMatch("/printf\(\s*'[^']*'\s*\.\s*__\(/");
	});

	it('is well-formed and links to the plugin directory', function () {
		$source = (string) file_get_contents(dirname(__DIR__, 2) . '/weathermap-cacti-plugin.php');
		$start  = strpos($source, '$userid', (int) strpos($source, "case 'mrss':"));
		$end    = strpos($source, "print '</channel></rss>';", (int) $start);
		expect($start)->toBeInt()->and($end)->toBeInt();

		require_once dirname(__DIR__, 2) . '/lib/WeatherMap.functions.php';
		$config                                    = $GLOBALS['config'];
		$session                                   = $_SESSION ?? [];
		$fetch                                     = $GLOBALS['__test_db_fetch_assoc_prepared'] ?? null;
		$_SESSION                                  = ['sess_user_id' => 1];
		$GLOBALS['__test_db_fetch_assoc_prepared'] = static fn () => [['filehash' => 'abc123', 'titlecache' => 'R&D "core"', 'configfile' => 'core.conf']];

		ob_start();

		try {
			eval(substr($source, $start, $end - $start));
		} finally {
			$items                                     = (string) ob_get_clean();
			$_SESSION                                  = $session;
			$GLOBALS['__test_db_fetch_assoc_prepared'] = $fetch;
		}

		$feed = simplexml_load_string('<rss xmlns:media="http://search.yahoo.com/mrss">' . $items . '</rss>', SimpleXMLElement::class, LIBXML_NOERROR);
		expect($feed)->not->toBeFalse();

		$page  = '/cacti/plugins/weathermap/weathermap-cacti-plugin.php?action=';
		$media = $feed->item->children('media', true);
		expect((string) $feed->item->title)->toBe('R&D "core"');
		expect((string) $feed->item->link)->toBe($page . 'viewmap&id=abc123');
		expect((string) $media->thumbnail->attributes()->url)->toMatch('~^' . preg_quote($page, '~') . 'viewthumb&id=abc123&time=\d+$~');
		expect((string) $media->content->attributes()->url)->toMatch('~^' . preg_quote($page, '~') . 'viewimage&id=abc123&time=\d+$~');
	});
});
