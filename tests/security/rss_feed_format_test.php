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

/**
 * Run the feed code of weathermap-cacti-plugin.php and parse what it prints.
 *
 * @param int     $userid User that is signed in.
 * @param Closure $query  Answers the page's queries: fn (string $sql, array $params): array.
 *
 * @return SimpleXMLElement the feed
 */
function wm_run_feed_page(int $userid, Closure $query): SimpleXMLElement {
	$source = (string) file_get_contents(dirname(__DIR__, 2) . '/weathermap-cacti-plugin.php');
	$start  = strpos($source, '$userid', (int) strpos($source, "case 'mrss':"));
	$end    = strpos($source, "print '</channel></rss>';", (int) $start);
	expect($start)->toBeInt()->and($end)->toBeInt();

	require_once dirname(__DIR__, 2) . '/lib/WeatherMap.functions.php';
	$config  = $GLOBALS['config'];
	$session = $_SESSION ?? [];
	$hooks   = ['__test_db_fetch_assoc', '__test_db_fetch_assoc_prepared'];
	$before  = array_map(static fn ($hook) => $GLOBALS[$hook] ?? null, $hooks);

	$_SESSION = ['sess_user_id' => $userid];

	foreach ($hooks as $hook) {
		$GLOBALS[$hook] = $query;
	}

	$code = tempnam(sys_get_temp_dir(), 'wmfeed');
	file_put_contents($code, '<?php ' . substr($source, $start, $end - $start));
	ob_start();

	try {
		include $code;
	} finally {
		$items = (string) ob_get_clean();
		unlink($code);
		$_SESSION = $session;

		foreach ($hooks as $index => $hook) {
			$GLOBALS[$hook] = $before[$index];
		}
	}

	$feed = simplexml_load_string('<rss xmlns:media="http://search.yahoo.com/mrss">' . $items . '</rss>', SimpleXMLElement::class, LIBXML_NOERROR);
	expect($feed)->toBeInstanceOf(SimpleXMLElement::class);

	return $feed;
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
		$feed = wm_run_feed_page(1, static fn () => [['filehash' => 'abc123', 'titlecache' => 'R&D "core"', 'configfile' => 'core.conf']]);

		$page  = '/cacti/plugins/weathermap/weathermap-cacti-plugin.php?action=';
		$media = $feed->item->children('media', true);
		expect((string) $feed->item->title)->toBe('R&D "core"');
		expect((string) $feed->item->link)->toBe($page . 'viewmap&id=abc123');
		expect((string) $media->thumbnail->attributes()->url)->toMatch('~^' . preg_quote($page, '~') . 'viewthumb&id=abc123&time=\d+$~');
		expect((string) $media->content->attributes()->url)->toMatch('~^' . preg_quote($page, '~') . 'viewimage&id=abc123&time=\d+$~');
	});

	it('shows a title with entities or control characters as text', function (string $title, string $shown) {
		$feed = wm_run_feed_page(1, static fn () => [['filehash' => 'abc123', 'titlecache' => $title, 'configfile' => 'core.conf']]);

		expect((string) $feed->item->title)->toBe($shown);
		expect((string) $feed->item->description)->toBe('Network Weathermap named "' . $shown . '"');
	})->with([
		'named entity'      => ['Core&nbsp;&copy; 2026', "Core\u{A0}\u{A9} 2026"],
		'stored entity'     => ['R&amp;D &lt;b&gt;', 'R&D <b>'],
		'unknown entity'    => ['Core &nosuch; 100%', 'Core &nosuch; 100%'],
		'control character' => ["Core\x01", "Core\u{FFFD}"],
	]);

	it('lists only the active maps that the user may view', function () {
		if (!extension_loaded('pdo_sqlite')) {
			test()->markTestSkipped('The map and permission tables are held in pdo_sqlite.');
		}

		$db = new PDO('sqlite::memory:');
		$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$db->exec('CREATE TABLE weathermap_maps (id INTEGER, sortorder INTEGER, group_id INTEGER, active TEXT, filehash TEXT, titlecache TEXT, configfile TEXT)');
		$db->exec('CREATE TABLE weathermap_auth (mapid INTEGER, userid INTEGER)');
		$db->exec('CREATE TABLE user_auth (id INTEGER)');
		$db->exec('CREATE TABLE user_auth_group (id INTEGER, enabled TEXT)');
		$db->exec('CREATE TABLE user_auth_group_members (group_id INTEGER, user_id INTEGER)');
		$db->exec('INSERT INTO user_auth VALUES (7), (8)');
		$db->exec("INSERT INTO user_auth_group VALUES (4, 'on'), (5, '')");
		$db->exec('INSERT INTO user_auth_group_members VALUES (4, 7), (5, 7)');

		// The grant is a user id, 0 for everyone, or a negated group id.
		foreach (['everyone' => 0, 'own' => 7, 'group' => -4, 'disabled group' => -5, 'other user' => 8, 'inactive' => 7] as $title => $grant) {
			$db->prepare('INSERT INTO weathermap_maps SELECT COUNT(*) + 1, COUNT(*) + 1, 1, ?, ?, ?, ? FROM weathermap_maps')->execute([$title === 'inactive' ? '' : 'on', hash('sha256', $title), $title, $title . '.conf']);
			$db->prepare('INSERT INTO weathermap_auth VALUES (?, ?)')->execute([$db->lastInsertId(), $grant]);
		}

		$feed = wm_run_feed_page(7, static function ($sql, $params = []) use ($db) {
			$statement = $db->prepare($sql);
			$statement->execute($params);

			return $statement->fetchAll(PDO::FETCH_ASSOC);
		});

		expect(array_map('strval', $feed->xpath('//item/title')))->toBe(['everyone', 'own', 'group']);
	});
});
