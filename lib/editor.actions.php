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

require_once __DIR__ . '/WeatherMap.config.php';
require_once __DIR__ . '/editor.history.php';

/** editor.actions.php
 *
 * All the functions used by the that wrap in request variables
 * and pass control to lower level functions in the weathermap classes
 * and the editor.inc.php file.
 * @param mixed $mapfile
 */

/**
 * Read an existing editor map and reject stale or unreadable targets.
 *
 * @param WeatherMap $map Engine receiving the configuration.
 * @param string $mapfile Configuration path.
 * @param bool $requireRevision Require the loaded page token for mutation paths.
 * @return bool Whether the map was loaded.
 */
function wm_editor_read_config($map, $mapfile, $requireRevision = false) {
	if (!is_file($mapfile) || !is_readable($mapfile)) {
		http_response_code(404);
		return false;
	}
	if (!$map->ReadConfig($mapfile)) {
		http_response_code(422);
		return false;
	}
	if (!is_string($map->config_revision)) {
		http_response_code(404);
		return false;
	}
	$revision = get_nfilter_request_var('config_revision');
	if (($requireRevision && (!is_string($revision) || $revision === '')) || ($revision !== null && $revision !== '' && (!is_string($revision) || !hash_equals(\WeathermapConfig\snapshotRevision($map->config_revision, $map->config_dependencies, $map->config_root_identity), $revision)))) {
		http_response_code(409);
		return false;
	}
	$map->editor_config_revision = $map->config_revision;
	return true;
}

/**
 * Propagate failed editor configuration saves to the AJAX caller.
 *
 * @param WeatherMap $map Engine containing the edited configuration.
 * @param string $mapfile Configuration path.
 * @param bool $createOnly Require a new destination for map creation.
 * @return bool Whether the complete configuration was saved.
 */
function wm_editor_write_config($map, $mapfile, $createOnly = false) {
	// WriteConfig() refuses a map with a skipped INCLUDE; say why rather than report a failed save.
	if ($map->refused_includes !== []) {
		http_response_code(422);
		return false;
	}
	if (!\WeathermapEditorHistory\write($map, $mapfile, $createOnly, $map->editor_config_revision)) {
		$current = is_file($mapfile) ? @hash_file('sha256', $mapfile) : false;
		$stale = $map->config_asset_conflict || !\WeathermapConfig\dependenciesMatch(array_merge($map->config_dependencies, $map->config_root_identity)) || $map->editor_config_revision !== null && $current !== false && $current !== $map->editor_config_revision;
		http_response_code($stale ? 409 : 500);
		return false;
	}
	return true;
}

/**
 * @return bool
 * @param  mixed $mapfile
 */
function newMap($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	require_once __DIR__ . '/editor.new-map-preset.php';
	wm_new_map_preset($map);
	return wm_editor_write_config($map, $mapfile, true);
}

/**
 * @param  mixed $mapfile
 * @return bool
 */
function newMapCopy($mapfile) {
	global $mapdir;

	$map = new WeatherMap;

	$map->context = 'editor';

	$sourcemapname = '';

	if (isset_request_var('sourcemap')) {
		$sourcemapname = get_nfilter_request_var('sourcemap');
	}

	$sourcemapname = wm_editor_sanitize_conffile($sourcemapname);

	if ($sourcemapname != '') {
		$sourcemap = $mapdir . '/' . $sourcemapname;

		if (file_exists($sourcemap) && is_readable($sourcemap)) {
			if (!$map->ReadConfig($sourcemap) || !is_string($map->config_revision)) {
				http_response_code(404);
				return false;
			}
			return wm_editor_write_config($map, $mapfile, true);
		}
	}
	http_response_code(404);
	return false;
}

/**
 * @param mixed $mapfile Configuration path.
 * @param WeatherMap|null $map Loaded control snapshot, or null for a standalone response.
 * @return void
 */
function getMapJavaScript($mapfile, $map = null) {
	if ($map === null) {
		$map = new WeatherMap;
		$map->context = 'editor';
		if (!wm_editor_read_config($map, $mapfile)) return;
	}

	print $map->asJS();
	print 'var WMConfigRevision = ' . json_encode(\WeathermapConfig\snapshotRevision($map->config_revision, $map->config_dependencies, $map->config_root_identity)) . ';';
	print 'var WMNotes = ' . json_encode(wm_editor_note_data($map), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';';
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function getMapAreaData($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile)) return;

	// we need to draw and throw away a map, to get the
	// dimensions for the imagemap.
	$map->DrawMap('null');

	$map->htmlstyle = 'editor';

	$map->PreloadMapHTML();

	print $map->SortedImagemap('weathermap_imap');
}

/**
 * @param  mixed $mapfile
 * @param  mixed $selected
 * @param  mixed $use_overlay
 * @param  mixed $use_relative_overlay
 * @return void
 */
function drawMap($mapfile, $selected, $use_overlay, $use_relative_overlay) {
	header('Content-type: image/png');

	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile)) return;

	if ($selected != '') {
		if (substr($selected, 0, 5) == 'NODE:') {
			$nodename = substr($selected, 5);
			if (isset($map->nodes[$nodename])) {
				$map->nodes[$nodename]->selected = 1;
			}
		}

		if (substr($selected, 0, 5) == 'LINK:') {
			$linkname = substr($selected, 5);
			if (isset($map->links[$linkname])) {
				$map->links[$linkname]->selected = 1;
			}
		}
	}

	$map->sizedebug = true;
	$map->DrawMap('', '', 250, true, $use_overlay, $use_relative_overlay);
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function showConfig($mapfile) {
	header('Content-type: text/plain');

	if (!is_file($mapfile)) {
		http_response_code(404);
		return;
	}

	$fd = @fopen($mapfile, 'r');
	if ($fd === false) {
		http_response_code(404);
		return;
	}

	while (!feof($fd)) {
		$buffer = fgets($fd, 4096);
		print $buffer;
	}

	fclose($fd);
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function fetchConfig($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile)) return;

	header('Content-type: text/plain');

	$item_name = get_nfilter_request_var('item_name');
	$item_type = get_nfilter_request_var('item_type');

	$ok = false;

	if ($item_type == 'node') {
		if (isset($map->nodes[$item_name])) {
			print $map->nodes[$item_name]->WriteConfig();
			$ok = true;
		}
	}

	if ($item_type == 'link') {
		if (isset($map->links[$item_name])) {
			print $map->links[$item_name]->WriteConfig();
			$ok = true;
		}
	}

	if (!$ok) {
		print "# the request item didn't exist. That's probably a bug.\n";
	}
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function setNodeConfig($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$node_name   = get_nfilter_request_var('node_name');
	$node_config = get_nfilter_request_var('item_configtext');

	if (isset($map->nodes[$node_name])) {
		$map->nodes[$node_name]->config_override = $node_config;

		if (!wm_editor_write_config($map, $mapfile)) return;
	}
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function setLinkConfig($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$link_name   = get_nfilter_request_var('link_name');
	$link_config = get_nfilter_request_var('item_configtext');

	if (isset($map->links[$link_name])) {
		$map->links[$link_name]->config_override = $link_config;

		if (!wm_editor_write_config($map, $mapfile)) return;
	}
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function setNodeProperties($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$node_name     = get_nfilter_request_var('node_name');
	$new_node_name = get_nfilter_request_var('node_new_name');

	// A name the editor cannot store safely keeps the current name; the other properties are still saved.
	if (!wm_editor_valid_node_name($new_node_name)) {
		$new_node_name = $node_name;
	}

	// first check if there's a rename...
	if ($node_name != $new_node_name) {
		if (!isset($map->nodes[$new_node_name])) {
			// we need to rename the node first.
			$newnode                    = $map->nodes[$node_name];
			$newnode->name              = $new_node_name;
			$map->nodes[$new_node_name] = $newnode;

			unset($map->nodes[$node_name]);

			// find the references elsewhere to the old node name.
			// First, relatively-positioned NODEs
			foreach ($map->nodes as $node) {
				if ($node->relative_to == $node_name) {
					$map->nodes[$node->name]->relative_to = $new_node_name;
				}
			}

			// Next, LINKs that use this NODE as an end.
			foreach ($map->links as $link) {
				if (isset($link->a)) {
					if ($link->a->name == $node_name) {
						$map->links[$link->name]->a = $newnode;
					}

					if ($link->b->name == $node_name) {
						$map->links[$link->name]->b = $newnode;
					}

					// while we're here, VIAs can also be relative to a NODE,
					// so check if any of those need to change
					if ((count($link->vialist) > 0)) {
						$vv = 0;

						foreach ($link->vialist as $v) {
							if (isset($v[2]) && $v[2] == $node_name) {
								// die PHP4, die!
								$map->links[$link->name]->vialist[$vv][2] = $new_node_name;
							}

							$vv++;
						}
					}
				}
			}
		} else {
			// silently ignore attempts to rename a node to an existing name
			$new_node_name = $node_name;
		}
	}

	// by this point, and renaming has been done, and new_node_name will always be the right name
	$map->nodes[$new_node_name]->label       = wm_editor_sanitize_string(get_nfilter_request_var('node_label'));
	// Leave existing custom offsets intact unless a supported position is selected.
	$labelposition = get_nfilter_request_var('node_labelposition');
	if (in_array($labelposition, ['N60', 'C', 'S60'], true)) {
		$map->nodes[$new_node_name]->labeloffset = $labelposition;
		$map->nodes[$new_node_name]->add_hint('editor_label_position', $labelposition);
		$map->nodes[$new_node_name]->labeloffsetx = 0;
		$map->nodes[$new_node_name]->labeloffsety = 0;
	}
	$map->nodes[$new_node_name]->infourl[IN] = wm_editor_sanitize_url(get_nfilter_request_var('node_infourl'));

	$urls = preg_split('/\s+/', trim(get_nfilter_request_var('node_hover')), -1, PREG_SPLIT_NO_EMPTY);

	$map->nodes[$new_node_name]->overliburl[IN]  = $urls;
	$map->nodes[$new_node_name]->overliburl[OUT] = $urls;

	$map->nodes[$new_node_name]->x = intval(get_nfilter_request_var('node_x'));
	$map->nodes[$new_node_name]->y = intval(get_nfilter_request_var('node_y'));

	if (get_nfilter_request_var('node_iconfilename') == '--NONE--') {
		$map->nodes[$new_node_name]->iconfile = '';
	} elseif (get_nfilter_request_var('node_iconfilename') == '--AICON--') {
		// $map->nodes[$new_node_name]->iconfile = '--AICON--';
	} else {
		$iconfile                             = str_replace(["\r", "\n"], '', stripslashes(get_nfilter_request_var('node_iconfilename')));
		$map->nodes[$new_node_name]->iconfile = $iconfile;
	}

	if (!wm_editor_write_config($map, $mapfile)) return;
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function setLinkProperties($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$link_name = get_nfilter_request_var('link_name');

	if (strpos($link_name, ' ') === false) {
		$map->links[$link_name]->width        = floatval(get_nfilter_request_var('link_width'));
		$map->links[$link_name]->infourl[IN]  = wm_editor_sanitize_url(get_nfilter_request_var('link_infourl'));
		$map->links[$link_name]->infourl[OUT] = wm_editor_sanitize_url(get_nfilter_request_var('link_infourl'));

		$urls = preg_split('/\s+/', get_nfilter_request_var('link_hover'), -1, PREG_SPLIT_NO_EMPTY);

		$map->links[$link_name]->overliburl[IN]  = $urls;
		$map->links[$link_name]->overliburl[OUT] = $urls;

		$map->links[$link_name]->comments[IN]      = wm_editor_sanitize_string(get_nfilter_request_var('link_commentin'));
		$map->links[$link_name]->comments[OUT]     = wm_editor_sanitize_string(get_nfilter_request_var('link_commentout'));
		$map->links[$link_name]->commentoffset_in  = intval(get_nfilter_request_var('link_commentposin'));
		$map->links[$link_name]->commentoffset_out = intval(get_nfilter_request_var('link_commentposout'));

		wm_link_apply_overrides($map, $map->links[$link_name], get_nfilter_request_var('link_commentstyle'), get_nfilter_request_var('link_labelposmode'), get_nfilter_request_var('link_labelposin'), get_nfilter_request_var('link_labelposout'));

		$targets         = preg_split('/\s+/', trim(get_nfilter_request_var('link_target')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$new_target_list = [];

		foreach ($targets as $target) {
			// we store the original TARGET string, and line number, along with the breakdown, to make nicer error messages later
			$newtarget = [$target, 'traffic_in', 'traffic_out', 0, $target];

			// if it's an RRD file, then allow for the user to specify the
			// DSs to be used. The default is traffic_in, traffic_out, which is
			// OK for Cacti (most of the time), but if you have other RRDs...
			if (preg_match('/(.*\.rrd):([\-a-zA-Z0-9_]+):([\-a-zA-Z0-9_]+)$/i', $target, $matches)) {
				$newtarget[0] = trim($matches[1]);
				$newtarget[1] = trim($matches[2]);
				$newtarget[2] = trim($matches[3]);
			}

			// now we've (maybe) messed with it, we'll store the array of target specs
			$new_target_list[] = $newtarget;
		}

		$map->links[$link_name]->targets = $new_target_list;

		$bwin  = get_nfilter_request_var('link_bandwidth_in');
		$bwout = get_nfilter_request_var('link_bandwidth_out');

		if (isset_request_var('link_bandwidth_out_cb') && get_nfilter_request_var('link_bandwidth_out_cb') == 'symmetric') {
			$bwout = $bwin;
		}

		if (wm_editor_validate_bandwidth($bwin)) {
			$map->links[$link_name]->max_bandwidth_in_cfg = $bwin;
			$map->links[$link_name]->max_bandwidth_in     = unformat_number($bwin, $map->kilo);
		}

		if (wm_editor_validate_bandwidth($bwout)) {
			$map->links[$link_name]->max_bandwidth_out_cfg = $bwout;
			$map->links[$link_name]->max_bandwidth_out     = unformat_number($bwout, $map->kilo);
		}

		$viastyle = get_nfilter_request_var('viastyle');

		if (!wm_editor_validate_one_of($viastyle, ['curved', 'angled'])) {
			$viastyle = $map->links[$link_name]->viastyle;
		}

		$map->links[$link_name]->viastyle = $viastyle;

		// $map->links[$link_name]->SetBandwidth($bwin,$bwout);

		if (!wm_editor_write_config($map, $mapfile)) return;
	}
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function setMapProperties($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	// Omitted by older clients: keep the existing background.
	$background_colour = get_nfilter_request_var('map_background_colour');
	if ($background_colour !== null && $background_colour !== '') {
		if (!is_string($background_colour) || !preg_match('/^#[0-9a-f]{6}$/iD', $background_colour)) {
			http_response_code(400);
			return;
		}
		if (strtolower($background_colour) !== sprintf('#%02x%02x%02x', $map->colours['DEFAULT']['BG']['red1'], $map->colours['DEFAULT']['BG']['green1'], $map->colours['DEFAULT']['BG']['blue1'])) $map->colour_overrides['background'] = true;
		foreach (['red1', 'green1', 'blue1'] as $i => $channel) {
			$map->colours['DEFAULT']['BG'][$channel] = hexdec(substr($background_colour, 1 + 2 * $i, 2));
		}
	}
	$map->title              = wm_editor_sanitize_string(get_nfilter_request_var('map_title'));
	$map->keytext['DEFAULT'] = wm_editor_sanitize_string(get_nfilter_request_var('map_legend'));
	$map->stamptext          = wm_editor_sanitize_string(get_nfilter_request_var('map_stamp'));

	$map->htmloutputfile  = wm_editor_sanitize_file(get_nfilter_request_var('map_htmlfile'), ['html']);
	$map->imageoutputfile = wm_editor_sanitize_file(get_nfilter_request_var('map_pngfile'), ['png', 'jpg', 'gif', 'jpeg']);

	$map->width  = intval(get_nfilter_request_var('map_width'));
	$map->height = intval(get_nfilter_request_var('map_height'));

	// XXX sanitise this a bit
	if (get_nfilter_request_var('map_bgfile') == '--NONE--') {
		$map->background = '';
	} else {
		$map->background = wm_editor_sanitize_file(stripslashes(get_nfilter_request_var('map_bgfile')), ['png', 'jpg', 'gif', 'jpeg']);
	}

	$background_sizing = get_nfilter_request_var('map_background_sizing');
	if (is_string($background_sizing) && in_array($background_sizing, ['fit', 'stretch', 'image'], true)) {
		$map->add_hint('background_sizing', $background_sizing);
	}


	$bwin  = get_nfilter_request_var('map_linkdefaultbwin');
	$bwout = get_nfilter_request_var('map_linkdefaultbwout');

	$bwin_old  = $map->links['DEFAULT']->max_bandwidth_in_cfg;
	$bwout_old = $map->links['DEFAULT']->max_bandwidth_out_cfg;

	if (!wm_editor_validate_bandwidth($bwin)) {
		$bwin = $bwin_old;
	}

	if (! wm_editor_validate_bandwidth($bwout)) {
		$bwout = $bwout_old;
	}

	if (($bwin_old != $bwin) || ($bwout_old != $bwout)) {
		$map->links['DEFAULT']->max_bandwidth_in_cfg  = $bwin;
		$map->links['DEFAULT']->max_bandwidth_out_cfg = $bwout;
		$map->links['DEFAULT']->max_bandwidth_in      = unformat_number($bwin, $map->kilo);
		$map->links['DEFAULT']->max_bandwidth_out     = unformat_number($bwout, $map->kilo);

		// $map->defaultlink->SetBandwidth($bwin,$bwout);
		foreach ($map->links as $link) {
			if (($link->max_bandwidth_in_cfg == $bwin_old) || ($link->max_bandwidth_out_cfg == $bwout_old)) {
				// $link->SetBandwidth($bwin,$bwout);
				$link_name = $link->name;

				$map->links[$link_name]->max_bandwidth_in_cfg  = $bwin;
				$map->links[$link_name]->max_bandwidth_out_cfg = $bwout;
				$map->links[$link_name]->max_bandwidth_in      = unformat_number($bwin, $map->kilo);
				$map->links[$link_name]->max_bandwidth_out     = unformat_number($bwout, $map->kilo);
			}
		}
	}

	if (!wm_editor_write_config($map, $mapfile)) return;
	db_execute_prepared('UPDATE weathermap_maps
		SET titlecache = ?
		WHERE configfile = ?',
		[$map->title, basename($mapfile)]);
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function setMapStyle($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	if (wm_editor_validate_one_of(get_nfilter_request_var('mapstyle_htmlstyle'), ['static', 'overlib'], false)) {
		$map->htmlstyle = strtolower(get_nfilter_request_var('mapstyle_htmlstyle'));
	}

	$map->keyfont             = get_filter_request_var('mapstyle_legendfont');
	// Only the styles the KEYSTYLE parser reads; anything else keeps the current style.
	$keystyle = get_nfilter_request_var('mapstyle_keystyle');
	if (is_string($keystyle) && wm_editor_validate_one_of($keystyle, ['classic', 'horizontal', 'vertical', 'inverted', 'tags'], false)) {
		$map->keystyle['DEFAULT'] = strtolower($keystyle);
	}

	$inheritables = [
		['link', 'labelstyle',    'mapstyle_linklabels', ['bits', 'percent', 'unformatted', 'none']],
		['link', 'overlibwidth',  'mapstyle_linkwidth',  'int'],
		['link', 'overlibheight', 'mapstyle_linkheight', 'int'],
		['link', 'arrowstyle',    'mapstyle_arrowstyle', ['classic', 'compact']],

		['node', 'labelfont',     'mapstyle_nodefont',   'int'],
		['node', 'overlibwidth',  'mapstyle_nodewidth',  'int'],
		['node', 'overlibheight', 'mapstyle_nodeheight', 'int'],
	];

	handle_inheritance($map, $inheritables);

	$width = get_nfilter_request_var('mapstyle_defaultwidth');
	if (is_scalar($width) && is_numeric($width) && (float)$width > 0 && is_finite((float)$width)) {
		wm_comment_update_default($map, 'width', (float)$width);
	}
	wm_link_apply_default_positions($map, get_nfilter_request_var('mapstyle_labelposin'), get_nfilter_request_var('mapstyle_labelposout'));
	wm_comment_update_default($map, 'bwfont', wm_comment_resolve_font($map, get_nfilter_request_var('mapstyle_linkfont')));
	wm_comment_apply_style($map, get_nfilter_request_var('mapstyle_commentfont'), null, isset_request_var('mapstyle_commentcurve') ? get_nfilter_request_var('mapstyle_commentcurve') : '0', get_nfilter_request_var('mapstyle_commentstyle'));

	if (!wm_editor_write_config($map, $mapfile)) return;
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function addLink($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$a = get_nfilter_request_var('param');
	$b = get_nfilter_request_var('param2');

	$log = "[$a -> $b]";

	if ($a != $b && isset($map->nodes[$a]) && isset($map->nodes[$b])) {
		$newlink = new WeatherMapLink;

		$newlink->Reset($map);

		$newlink->a = $map->nodes[$a];
		$newlink->b = $map->nodes[$b];

		// $newlink->SetBandwidth($map->defaultlink->max_bandwidth_in_cfg, $map->defaultlink->max_bandwidth_out_cfg);

		$newlink->width = $map->links['DEFAULT']->width;

		// make sure the link name is unique. We can have multiple links between
		// the same nodes, these days
		$newlinkname = "$a-$b";

		while (array_key_exists($newlinkname,$map->links)) {
			$newlinkname .= 'a';
		}

		$newlink->name            = $newlinkname;
		$newlink->defined_in      = $map->configfile;
		$map->links[$newlinkname] = $newlink;
		array_push($map->seen_zlayers[$newlink->zorder], $newlink);

		if (!wm_editor_write_config($map, $mapfile)) return;
	}
}

/**
 * @param  mixed $mapfile
 * @param  mixed $grid_snap_value
 * @return void
 */
function placeLegend($mapfile, $grid_snap_value) {
	$map = new WeatherMap;

	$map->context = 'editor';

	$x = snap(intval(get_nfilter_request_var('x')), $grid_snap_value);
	$y = snap(intval(get_nfilter_request_var('y')), $grid_snap_value);

	$scalename = wm_editor_sanitize_name(get_nfilter_request_var('param'));

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$map->keyx[$scalename] = $x;
	$map->keyy[$scalename] = $y;

	if (!wm_editor_write_config($map, $mapfile)) return;
}

/**
 * @param  mixed $mapfile
 * @param  mixed $grid_snap_value
 * @return void
 */
function placeStamp($mapfile, $grid_snap_value) {
	$map = new WeatherMap;

	$map->context = 'editor';

	$x = snap(intval(get_nfilter_request_var('x')), $grid_snap_value);
	$y = snap(intval(get_nfilter_request_var('y')), $grid_snap_value);

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$map->timex = $x;
	$map->timey = $y;

	if (!wm_editor_write_config($map, $mapfile)) return;
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function viaLink($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	$x = intval(get_nfilter_request_var('x'));
	$y = intval(get_nfilter_request_var('y'));

	$link_name = wm_editor_sanitize_name(get_nfilter_request_var('link_name'));

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	if (isset($map->links[$link_name])) {
		$map->links[$link_name]->vialist = [[0 =>$x, 1=>$y]];
		if (!wm_editor_write_config($map, $mapfile)) return;
	}
}

/**
 * @param  mixed $mapfile
 * @param  mixed $grid_snap_value
 * @return void
 */
function moveNode($mapfile, $grid_snap_value) {
	$map = new WeatherMap;

	$map->context = 'editor';

	$x = snap(intval(get_nfilter_request_var('x')), $grid_snap_value);
	$y = snap(intval(get_nfilter_request_var('y')), $grid_snap_value);

	$node_name = wm_editor_sanitize_name(get_nfilter_request_var('node_name'));

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	if (!isset($map->nodes[$node_name])) {
		http_response_code(404);
		return;
	}
	if (isset($map->nodes[$node_name])) {
		$node = $map->nodes[$node_name];
		if ($node->relative_to != '') {
			$anchor = $map->nodes[$node->relative_to] ?? null;
			if ($node->defined_in !== $map->configfile || !$node->relative_resolved || $anchor === null || $anchor->x === null || $anchor->y === null) {
				http_response_code(422);
				return;
			}
			if ($x == $node->x && $y == $node->y) {
				return;
			}
			// Children must compare against the original template when the map is serialized.
			$moved = clone $node;
			$moved->moveRelativeTo($anchor, $x, $y);
			$node->config_override = rtrim($moved->WriteConfig(), "\r\n");
			$x = $moved->x;
			$y = $moved->y;
		}
		// This is a complicated bit. Find out if this node is involved in any
		// links that have VIAs. If it is, we want to rotate those VIA points
		// about the *other* node in the link
		foreach ($map->links as $link) {
			if ((count($link->vialist) > 0) && (($link->a->name == $node_name) || ($link->b->name == $node_name))) {
				// get the other node from us
				$pivot = $link->a;

				if ($link->a->name == $node_name) {
					$pivot = $link->b;
				}

				if ($link->b->name == $node_name) {
					$pivot = $link->a;
				}

				if (($link->a->name == $node_name) && ($link->b->name == $node_name)) {
					// this is a weird special case, but it is possible
					// $log .= "Special case for node1->node1 links\n";
					$dx = $node->x - $x;
					$dy = $node->y - $y;

					for ($i = 0; $i < count($link->vialist); $i++) {
						if (isset($link->vialist[$i][2])) {
							continue;
						}
						$link->vialist[$i][0] = $link->vialist[$i][0] - $dx;
						$link->vialist[$i][1] = $link->vialist[$i][1] - $dy;
					}
				} else {
					$pivx = $pivot->x;
					$pivy = $pivot->y;

					$dx_old = $pivx - $node->x;
					$dy_old = $pivy - $node->y;
					$dx_new = $pivx - $x;
					$dy_new = $pivy - $y;

					$l_old  = sqrt($dx_old * $dx_old + $dy_old * $dy_old);
					$l_new  = sqrt($dx_new * $dx_new + $dy_new * $dy_new);

					// Coincident endpoints have no previous direction or length to transform the VIAs.
					if ($l_old == 0) {
						continue;
					}
					$angle_old = rad2deg(atan2(-$dy_old,$dx_old));
					$angle_new = rad2deg(atan2(-$dy_new,$dx_new));

					// $log .= "$pivx,$pivy\n$dx_old $dy_old $l_old => $angle_old\n";
					// $log .= "$dx_new $dy_new $l_new => $angle_new\n";

					// the geometry stuff uses a different point format, helpfully
					$points = [];

					foreach ($link->vialist as $via) {
						$points[] = $via[0];
						$points[] = $via[1];
					}

					$scalefactor = $l_new / $l_old;
					// $log .= "Scale by $scalefactor along link-line";

					// rotate so that link is along the axis
					rotateAboutPoint($points, $pivx, $pivy, deg2rad($angle_old));

					// do the scaling in here
					for ($i = 0; $i < (count($points) / 2); $i++) {
						$basex          = ($points[$i * 2] - $pivx) * $scalefactor + $pivx;
						$points[$i * 2] = $basex;
					}

					// rotate back so that link is along the new direction
					rotateAboutPoint($points, $pivx, $pivy, deg2rad(-$angle_new));

					// now put the modified points back into the vialist again
					$v = 0;
					$i = 0;

					foreach ($points as $p) {
						// skip a point if it positioned relative to a node. Those shouldn't be rotated (well, IMHO)
						if (!isset($link->vialist[$v][2])) {
							$link->vialist[$v][$i] = $p;
						}

						$i++;

						if ($i == 2) {
							$i = 0;
							$v++;
						}
					}
				}
			}
		}

		if ($node->relative_to == '') {
			$node->x = $x;
			$node->y = $y;
		}

		if (!wm_editor_write_config($map, $mapfile)) return;
	}
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function linkTidy($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$target = wm_editor_sanitize_name(get_nfilter_request_var('param'));

	if (isset($map->links[$target])) {
		// draw a map and throw it away, to calculate all the bounding boxes
		$map->DrawMap('null');

		tidy_link($map, $target);

		if (!wm_editor_write_config($map, $mapfile)) return;
	}
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function reTidy($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	// draw a map and throw it away, to calculate all the bounding boxes
	$map->DrawMap('null');
	retidy_links($map);

	if (!wm_editor_write_config($map, $mapfile)) return;
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function reTidyAll($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	// draw a map and throw it away, to calculate all the bounding boxes
	$map->DrawMap('null');
	retidy_links($map,true);

	if (!wm_editor_write_config($map, $mapfile)) return;
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function unTidy($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	// draw a map and throw it away, to calculate all the bounding boxes
	$map->DrawMap('null');
	untidy_links($map);

	if (!wm_editor_write_config($map, $mapfile)) return;
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function deleteLink($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$target = wm_editor_sanitize_name(get_nfilter_request_var('param'));
	$log    = 'delete link ' . $target;

	if (isset($map->links[$target])) {
		unset($map->links[$target]);

		if (!wm_editor_write_config($map, $mapfile)) return;
	}
}

/**
 * @param  mixed $mapfile
 * @param  mixed $grid_snap_value
 * @return void
 */
function addNode($mapfile, $grid_snap_value) {
	$map = new WeatherMap;

	$map->context = 'editor';

	$x = snap(intval(get_nfilter_request_var('x')), $grid_snap_value);
	$y = snap(intval(get_nfilter_request_var('y')), $grid_snap_value);

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$newnodename = sprintf('node%05d', time() % 10000);

	while (array_key_exists($newnodename,$map->nodes)) {
		$newnodename .= 'a';
	}

	$node = new WeatherMapNode;

	$node->name     = $newnodename;
	$node->template = 'DEFAULT';
	$node->Reset($map);

	$node->x          = $x;
	$node->y          = $y;
	$node->defined_in = $map->configfile;

	array_push($map->seen_zlayers[$node->zorder], $node);

	// only insert a label if there's no LABEL in the DEFAULT node.
	// otherwise, respect the template.
	if ($map->nodes['DEFAULT']->label == $map->nodes[':: DEFAULT ::']->label) {
		$node->label = 'Node';
	}

	$map->nodes[$node->name] = $node;
	$log                     = "added a node called $newnodename at $x,$y to $mapfile";

	if (!wm_editor_write_config($map, $mapfile)) return;
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function editorSettings($mapfile) {
	global $use_overlay, $use_relative_overlay, $grid_snap_value;

	$map = new WeatherMap;

	$map->context = 'editor';

	// have to do this, otherwise the editor will be unresponsive afterwards - not actually going to change anything!
	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$use_overlay          = (isset_request_var('editorsettings_showvias') ? intval(get_nfilter_request_var('editorsettings_showvias')) : false);
	$use_relative_overlay = (isset_request_var('editorsettings_showrelative') ? intval(get_nfilter_request_var('editorsettings_showrelative')) : false);
	$grid_snap_value      = (isset_request_var('editorsettings_gridsnap') ? intval(get_nfilter_request_var('editorsettings_gridsnap')) : 0);

	// This AJAX action exits before the entry page's cookie write.
	cacti_cookie_set('wmeditor', ($use_overlay ? '1' : '0') . ':' . ($use_relative_overlay ? '1' : '0') . ':' . intval($grid_snap_value));
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function deleteNode($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$target = wm_editor_sanitize_name(get_nfilter_request_var('param'));

	if (!isset($map->nodes[$target])) {
		http_response_code(404);
		return;
	}
	if (isset($map->nodes[$target])) {
		$log = 'delete node ' . $target;

		foreach ($map->links as $link) {
			if (isset($link->a)) {
				if (($target == $link->a->name) || ($target == $link->b->name)) {
					unset($map->links[$link->name]);
				}
			}
		}

		unset($map->nodes[$target]);

		if (!wm_editor_write_config($map, $mapfile)) return;
	}
}

/**
 * Clone a selected node into its owning map with a placement offset.
 *
 * @param string $mapfile Validated editor map path.
 *
 * @return void
 */
function cloneNode($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile, true)) return;

	$target = wm_editor_sanitize_name(get_nfilter_request_var('param'));

	if (isset($map->nodes[$target])) {
		$log = 'clone node ' . $target;

		$newnodename = $target;

		do {
			$newnodename = $newnodename . '_copy';
		} while (isset($map->nodes[$newnodename]));

		$node = new WeatherMapNode;

		$node->Reset($map);
		$node->CopyFrom($map->nodes[$target]);

		// CopyFrom skips this one, because it's also the function used by template inheritance
		// - but for Clone, we DO want to copy the template too
		$node->template = $map->nodes[$target]->template;

		$node->name = $newnodename;
		$node->x += 30;
		$node->y += 30;
		$node->defined_in = $map->configfile;

		$map->nodes[$newnodename] = $node;

		array_push($map->seen_zlayers[$node->zorder], $node);

		if (!wm_editor_write_config($map, $mapfile)) return;
	}
}

/**
 * @param  mixed $mapfile
 * @return void
 */
function displayFontSamples($mapfile) {
	$map = new WeatherMap;

	$map->context = 'editor';

	if (!wm_editor_read_config($map, $mapfile)) return;

	ksort($map->fonts);
	header('Content-type: image/png');

	$keyfont   = 2;
	$keyheight = imagefontheight($keyfont) + 2;

	$sampleheight = 32;
	// $im = imagecreate(250,imagefontheight(5)+5);
	$im    = imagecreate(2000,$sampleheight);
	$imkey = imagecreate(2000, max(1, $keyheight));

	$white    = imagecolorallocate($im,255,255,255);
	$black    = imagecolorallocate($im,0,0,0);
	$whitekey = imagecolorallocate($imkey,255,255,255);
	$blackkey = imagecolorallocate($imkey,0,0,0);

	$x = 3;

	foreach ($map->fonts as $fontnumber => $font) {
		$string    = 'Abc123%';
		$keystring = "Font $fontnumber";

		[$width,$height]   = $map->myimagestringsize($fontnumber, $string);
		[$kwidth,$kheight] = $map->myimagestringsize($keyfont, $keystring);

		if ($kwidth > $width) {
			$width = $kwidth;
		}

		$y = ($sampleheight / 2) + ($height / 2);

		$map->myimagestring($im, $fontnumber, $x, $y, $string, $black);
		$map->myimagestring($imkey, $keyfont, $x, $keyheight, "Font $fontnumber", $blackkey);

		$x = $x + $width + 6;
	}

	$im2 = imagecreate(max(1, (int) $x), max(1, $sampleheight + $keyheight));

	imagecopy($im2, $im, 0, 0, 0, 0, $x, $sampleheight);
	imagecopy($im2,$imkey, 0, $sampleheight, 0, 0, $x, $keyheight);

	unset($im);
	imagepng($im2);

	unset($im2);
}

/**
 * @param  WeatherMap $map
 * @return void
 */
function fixMapBackgroundAndImages(&$map) {
	global $config;

	// build up the editor's list of used images
	if ($map->background != '') {
		// Update the location of the backgrounds
		if (!file_exists($config['base_path'] . '/plugins/weathermap/' . $map->background)) {
			if (file_exists($config['base_path'] . '/plugins/weathermap/images/backgrounds/' . basename($map->background))) {
				$map->background = 'images/backgrounds/' . basename($map->background);
			}
		}
	}

	foreach ($map->nodes as $n) {
		if ($n->iconfile != '' && ! preg_match('/^(none|nink|inpie|outpie|box|rbox|gauge|round)$/', $n->iconfile)) {
			// Update the location of the objects
			if (!file_exists($config['base_path'] . '/plugins/weathermap/' . $n->iconfile)) {
				if (file_exists($config['base_path'] . '/plugins/weathermap/images/objects/' . basename($n->iconfile))) {
					$map->used_images[] = 'images/objects/' . basename($n->iconfile);
				}
			}

			$map->used_images[] = $n->iconfile;
		}
	}
}

/**
 * @param  mixed $mapname
 * @param  mixed $selected
 * @return mixed
 */
function getImageURL($mapname, $selected) {
	// now we'll just draw the full editor page, with our new knowledge
	$imageurl = 'weathermap-cacti-plugin-editor.php?mapname=' . rawurlencode($mapname) . '&action=draw';

	if ($selected != '') {
		$imageurl .= '&selected=' . wm_editor_sanitize_selected($selected);
	}

	$imageurl .= '&unique=' . time();

	return $imageurl;
}

/**
 * Validate a PHP upload and store its decoded image.
 *
 * @param string $kind The destination library category.
 * @param array $file The PHP upload metadata from $_FILES.
 *
 * @return string The stored image filename.
 */
function wm_asset_upload_image($kind, $file) {
	if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) throw new InvalidArgumentException(__('Choose a PNG, JPG or GIF file up to 5 MB.', 'weathermap'));
	return wm_asset_store_image($kind, $file['tmp_name'], $file['name']);
}
/**
 * Read or mutate an image library and emit a JSON response.
 *
 * @param string $mapfile The current validated map path.
 * @param string $action The library operation requested by the editor.
 *
 * @return void Errors are returned as HTTP 400 JSON responses.
 */
function wm_editor_assets($mapfile, $action) {
	header('Content-Type: application/json');
	try {
		if ($action !== 'image_data' && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new InvalidArgumentException(__('Use POST to save changes.', 'weathermap'));
		if ($action !== 'image_data') {
			$map = new WeatherMap;
			$map->context = 'editor';
			if (!wm_editor_read_config($map, $mapfile, true)) {
				echo json_encode(['error' => http_response_code() === 409
					? __('This map has changed since you opened it. Reload the editor before saving your changes.', 'weathermap')
					: __('Cannot read the map configuration.', 'weathermap')]);
				return;
			}
		}
		if ($action === 'image_data') {
			$result = ['images' => wm_asset_image_list()];
		} elseif ($action === 'upload_image') {
			$references = wm_asset_image_reference_index();
			$name = wm_asset_upload_image(get_nfilter_request_var('image_kind'), $_FILES['image_file'] ?? []);
			$result = ['name' => $name, 'images' => wm_asset_image_list($references)];
		} else {
			$name = get_nfilter_request_var('image_name');
			$path = wm_asset_image_path(get_nfilter_request_var('image_kind'), $name);
			require_once __DIR__ . '/WeatherMap.config.php';
			$lock = \WeathermapConfig\acquire();
			if (!$lock) throw new RuntimeException(__('Could not lock map configurations.', 'weathermap'));
			$referenceLocks = [];
			try {
				$references = wm_asset_locked_reference_index(dirname(__DIR__) . '/configs', $referenceLocks);
				if (wm_asset_image_users($name, get_nfilter_request_var('image_kind'), $references)) throw new InvalidArgumentException(__('This image is still referenced by a map configuration.', 'weathermap'));
				if (!is_file($path) || !unlink($path)) throw new RuntimeException(__('Could not delete the image.', 'weathermap'));
			} finally {
				foreach ($referenceLocks as $referenceLock) \WeathermapConfig\release($referenceLock);
				\WeathermapConfig\release($lock);
			}
			$result = ['images' => wm_asset_image_list($references)];
		}
		echo json_encode($result);
	} catch (Throwable $error) {
		http_response_code($error instanceof InvalidArgumentException ? 400 : 500);
		echo json_encode(['error' => $error->getMessage()]);
	}
}

/**
 * Read or save editor colour settings and emit a JSON response.
 *
 * @param string $mapfile The validated map configuration path.
 * @param string $action The requested colour operation.
 *
 * @return void Errors are returned as JSON with the appropriate HTTP status.
 */
function wm_editor_colours($mapfile, $action) {
	header('Content-Type: application/json');
	$lock = false;
	try {
		if ($action !== 'colour_data' && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new InvalidArgumentException(__('Use POST to save changes.', 'weathermap'));
		require_once __DIR__ . '/WeatherMap.config.php';
		$lock = \WeathermapConfig\acquire(dirname($mapfile));
		if (!$lock) throw new RuntimeException(__('Could not lock map configurations.', 'weathermap'));
		$map = new WeatherMap;
		$map->context = 'editor';
		if (!$map->ReadConfig($mapfile) || !is_string($map->config_revision)) throw new RuntimeException(__('Cannot read the map configuration.', 'weathermap'));
		$currentRevision = \WeathermapConfig\snapshotRevision($map->config_revision, $map->config_dependencies, $map->config_root_identity);
		$revision = get_nfilter_request_var('config_revision');
		if (($action === 'set_map_colours' || ($revision !== null && $revision !== '')) && (!is_string($revision) || !hash_equals($currentRevision, $revision))) {
			http_response_code(409);
			echo json_encode(['error' => __('This map has changed since you opened it. Reload the editor before saving your changes.', 'weathermap')]);
			return;
		}
		if ($action === 'set_map_colours') {
			$payload = get_nfilter_request_var('colours_json');
			if (!is_string($payload)) throw new InvalidArgumentException(__('Invalid colour settings.', 'weathermap'));
			$data = json_decode($payload, true);
			if (!is_array($data)) throw new InvalidArgumentException(__('Invalid colour settings.', 'weathermap'));
			if ($map->refused_includes !== []) {
				http_response_code(422);
				echo json_encode(['error' => wm_editor_skipped_include_text()]);
				return;
			}
			wm_asset_save_colours($map, $data);
			if (!\WeathermapEditorHistory\write($map, $mapfile, false, $map->config_revision, $lock)) {
				$current = @hash_file('sha256', $mapfile);
				if ($current !== $map->config_revision || !\WeathermapConfig\dependenciesMatch(array_merge($map->config_dependencies, $map->config_root_identity))) {
					http_response_code(409);
					echo json_encode(['error' => __('This map has changed since you opened it. Reload the editor before saving your changes.', 'weathermap')]);
					return;
				}
				throw new RuntimeException(__('Could not save the map configuration.', 'weathermap'));
			}
		}
		echo json_encode(['colours' => wm_asset_colour_data($map), 'revision' => \WeathermapConfig\snapshotRevision($map->config_revision, $map->config_dependencies, $map->config_root_identity)]);
	} catch (Throwable $error) {
		http_response_code($error instanceof InvalidArgumentException ? 400 : 500);
		echo json_encode(['error' => $error->getMessage()]);
	} finally {
		if ($lock) \WeathermapConfig\release($lock);
	}
}

/**
 * Save a note through the authenticated editor request path.
 *
 * @param string $mapfile Validated configuration path.
 * @param int $grid_snap_value Placement grid spacing.
 *
 * @return void
 */
function setNoteProperties($mapfile, $grid_snap_value) {
	$map = new WeatherMap;
	$map->context = 'editor';
	if (!wm_editor_read_config($map, $mapfile, true)) return;
	$values = [];
	foreach (['name', 'text', 'font', 'colour', 'x', 'y', 'align'] as $field) {
		$values[$field] = get_nfilter_request_var('note_' . $field);
	}
	if (!wm_editor_save_note($map, $values, $grid_snap_value)) {
		http_response_code(400);
		return;
	}
	wm_editor_write_config($map, $mapfile);
}
