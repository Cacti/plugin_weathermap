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

require_once __DIR__ . '/../setup.php';
require_once __DIR__ . '/MapnameValidator.class.php';
require_once __DIR__ . '/editor.comment-style.php';
require_once __DIR__ . '/editor.notes.php';
require_once __DIR__ . '/interface-sources.php';

/** editor.inc.php
 *
 * All the functions used by the editor.
 */

/**
 * Return one bounded page of permitted graph picker results.
 *
 * @return void Outputs JSON picker results.
 */
function display_graphs() {
	$sql_where  = '';
	$sql_params = [];
	$offset     = max(0, (int) get_filter_request_var('offset'));
	$limit      = 100;

	if (get_nfilter_request_var('term') != '') {
		$sql_where .= 'WHERE title_cache LIKE ?';

		$sql_params[] = '%' . get_nfilter_request_var('term') . '%';
	} else {
		$sql_where .= '';
	}

	if (get_nfilter_request_var('graph_template_id') > 0) {
		$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . 'gl.graph_template_id = ?';

		$sql_params[] = get_filter_request_var('graph_template_id');
	}

	if (get_nfilter_request_var('target') == 'link_target_picker') {
		$hashes     = array_keys(wm_interface_sources());
		$sql_where .= ($sql_where != '' ? ' AND ' : 'WHERE ') . 'gl.snmp_query_id IN (SELECT id FROM snmp_query WHERE hash IN (' . implode(',', array_fill(0, count($hashes), '?')) . '))';
		$sql_params = array_merge($sql_params, $hashes);
	}

	$graph_ids = get_nfilter_request_var('graph_ids');

	if ($graph_ids !== '') {
		$ids = [];

		if (is_string($graph_ids) && strlen($graph_ids) <= 2000 && preg_match('/^[0-9]+(?:,[0-9]+){0,99}$/D', $graph_ids)) {
			foreach (explode(',', $graph_ids) as $id) {
				if ((int) $id > 0) {
					$ids[] = (int) $id;
				}
			}
		}
		$sql_where .= ($sql_where !== '' ? ' AND ' : 'WHERE ') . ($ids ? 'gl.id IN (' . implode(',', array_fill(0, cacti_sizeof($ids), '?')) . ')' : '1 = 0');
		$sql_params = array_merge($sql_params, $ids);
	}

	$graphs = db_fetch_assoc_prepared("SELECT DISTINCT gtg.local_graph_id AS id, gtg.title_cache AS title
		FROM graph_templates_graph AS gtg
		INNER JOIN graph_local AS gl
		ON gtg.local_graph_id = gl.id
		$sql_where
		ORDER BY title_cache, gtg.local_graph_id
		LIMIT " . ($limit + 1) . " OFFSET $offset",
		$sql_params);

	$has_more = cacti_sizeof($graphs) > $limit;
	$graphs   = array_slice($graphs, 0, $limit);
	$return   = [];

	if (cacti_sizeof($graphs)) {
		foreach ($graphs as $index => $g) {
			if (!is_graph_allowed($g['id'])) {
				unset($graphs[$index]);
			} else {
				$return[] = ['label' => $g['title'], 'value' => $g['title'], 'id' => $g['id']];
			}
		}
	}

	// Fetch filenames only for graph IDs already authorised above.
	if (get_nfilter_request_var('include_rrds') === '1' && $return) {
		$paths = db_fetch_assoc_prepared('SELECT DISTINCT gti.local_graph_id AS id, dtd.data_source_path AS path
			FROM graph_templates_item AS gti
			INNER JOIN data_template_rrd AS dtr ON dtr.id = gti.task_item_id
			INNER JOIN data_template_data AS dtd ON dtd.local_data_id = dtr.local_data_id
			WHERE gti.local_graph_id IN (' . implode(',', array_fill(0, count($return), '?')) . ')
			ORDER BY gti.local_graph_id, dtd.data_source_path', array_column($return, 'id'));
		foreach ($return as &$item) {
			$item['rrds'] = [];
			foreach ($paths as $path) {
				if ((int) $path['id'] === (int) $item['id'] && $path['path'] !== '') {
					$item['rrds'][] = basename(str_replace('\\', '/', $path['path']));
				}
			}
			$item['rrds'] = array_values(array_unique($item['rrds']));
		}
		unset($item);
	}

	print json_encode(get_nfilter_request_var('paged') == '1' ? [
		'items'          => $return,
		'offset'         => $offset,
		'next_offset'    => $has_more ? $offset + $limit : null,
		'next_label'     => __('Next results', 'weathermap'),
		'previous_label' => __('Previous results', 'weathermap')
	] : $return);
}

/**
 * Return one bounded page of permitted interface data sources.
 *
 * @return void Outputs JSON picker results.
 */
function display_datasources() {
	$sql_where  = '';
	$sql_params = [];
	$offset     = max(0, (int) get_filter_request_var('offset'));
	$limit      = 100;

	if (get_nfilter_request_var('term') != '') {
		$sql_where .= 'WHERE (name_cache LIKE ? OR dl.snmp_index LIKE ? OR hsc.field_value LIKE ?) AND dtd.data_source_path != ""';
		$sql_params[] = '%' . get_nfilter_request_var('term') . '%';
		$sql_params[] = '%' . get_nfilter_request_var('term') . '%';
		$sql_params[] = '%' . get_nfilter_request_var('term') . '%';
	} else {
		$sql_where .= 'WHERE dtd.data_source_path != ""';
	}

	$sql_where .= ' AND ' . wm_interface_source_sql('sq.hash', 'dtr.data_source_name', $sql_params);

	if (get_filter_request_var('local_graph_id') > 0) {
		$sql_where .= ' AND gti.local_graph_id = ?';
		$sql_params[] = get_filter_request_var('local_graph_id');
	}

	$graph_ids = get_nfilter_request_var('graph_ids');

	if ($graph_ids !== '') {
		$ids = [];

		if (is_string($graph_ids) && strlen($graph_ids) <= 2000 && preg_match('/^[0-9]+(?:,[0-9]+){0,99}$/D', $graph_ids)) {
			foreach (explode(',', $graph_ids) as $id) {
				if ((int) $id > 0) {
					$ids[] = (int) $id;
				}
			}
		}
		$sql_where .= ' AND ' . ($ids ? 'gti.local_graph_id IN (' . implode(',', array_fill(0, cacti_sizeof($ids), '?')) . ')' : '1 = 0');
		$sql_params = array_merge($sql_params, $ids);
	}

	$graphs = db_fetch_assoc_prepared("SELECT gti.local_graph_id AS id, dtd.name_cache AS title, MAX(hsc.field_value) AS interface_description, dtd.data_source_path AS path, sq.hash AS query_hash, COUNT(*) AS items
		FROM data_template_data AS dtd
		INNER JOIN data_local AS dl
		ON dl.id = dtd.local_data_id
		INNER JOIN snmp_query AS sq
		ON sq.id = dl.snmp_query_id
		INNER JOIN data_template_rrd AS dtr
		ON dtd.local_data_id = dtr.local_data_id
		INNER JOIN graph_templates_item AS gti
		ON gti.task_item_id = dtr.id
		LEFT JOIN host_snmp_cache AS hsc
		ON hsc.host_id = dl.host_id AND hsc.snmp_query_id = dl.snmp_query_id
		AND hsc.snmp_index = dl.snmp_index AND hsc.field_name = 'ifAlias'
		$sql_where
		GROUP BY gti.local_graph_id, dtd.name_cache, dtd.data_source_path, sq.hash
		ORDER BY dtd.name_cache, gti.local_graph_id, dtd.data_source_path, sq.hash
		LIMIT " . ($limit + 1) . " OFFSET $offset", $sql_params);

	$has_more = cacti_sizeof($graphs) > $limit;
	$graphs   = array_slice($graphs, 0, $limit);
	$return   = [];

	if (cacti_sizeof($graphs)) {
		foreach ($graphs as $index => $g) {
			if (!is_graph_allowed($g['id'])) {
				unset($graphs[$index]);
			} else {
				$description = trim($g['interface_description'] ?? '');
				$label       = $g['title'] . ($description !== '' ? ' — ' . $description : '');
				$target      = wm_interface_target(trim(str_replace('<path_rra>', '', $g['path']), '/'), (string) $g['query_hash']);
				$return[]    = ['label' => $label, 'value' => $label, 'id' => $target, 'local_graph_id' => $g['id']];
			}
		}
	}

	print json_encode(get_nfilter_request_var('paged') == '1' ? [
		'items'          => $return,
		'offset'         => $offset,
		'next_offset'    => $has_more ? $offset + $limit : null,
		'next_label'     => __('Next results', 'weathermap'),
		'previous_label' => __('Previous results', 'weathermap')
	] : $return);
}

/**
 * Clean up URI (function taken from Cacti) to protect against XSS
 * @param  mixed $str
 * @return mixed
 */
function wm_editor_sanitize_uri($str) {
	// CR and LF would start a new line in the saved map configuration.
	static $drop_char_match   =   [' ', '^', '$', '<', '>', '`', '\'', '"', '|', '+', '[', ']', '{', '}', ';', '!', '%', "\r", "\n"];
	static $drop_char_replace = ['', '', '',  '',  '',  '',  '',   '',  '',  '',  '',  '',  '',  '',  '',  '', '', '', ''];

	return str_replace($drop_char_match, $drop_char_replace, urldecode($str));
}

// much looser sanitise for general strings that shouldn't have HTML in them
/**
 * @param  string $str
 * @return mixed
 */
function wm_editor_sanitize_string($str) {
	// CR and LF would start a new line in the saved map configuration.
	static $drop_char_match   = ['<', '>', "\r", "\n"];
	static $drop_char_replace = ['', '', '', ''];

	return str_replace($drop_char_match, $drop_char_replace, html_escape($str));
}

/**
 * Preserve query separators in stored URLs while retaining the existing
 * escaping of characters that can break an HTML attribute.
 *
 * @param string $str URL to preserve.
 *
 * @return string URL with query separators and safe quoting.
 */
function wm_editor_sanitize_url($str) {
	return str_replace(['&amp;', "\r", "\n"], ['&', '', ''], wm_editor_sanitize_string($str));
}

/**
 * Build an HTML attribute list in which every value is escaped.
 *
 * Names must come from the caller, never from request or map data. A true
 * value renders a boolean attribute; false and null omit the attribute.
 * Values use plugin_weathermap_escape_attr() rather than html_escape(),
 * which does not double-encode, so a value such as "&amp;" round-trips.
 *
 * @param array<string, scalar|null> $attributes Attribute names and values, in output order.
 *
 * @throws InvalidArgumentException When a name is not a plain attribute name or a value is not scalar.
 *
 * @return string The attributes, each with a leading space.
 */
function wm_editor_attributes(array $attributes) {
	$out = '';

	foreach ($attributes as $name => $value) {
		if (!is_string($name) || !preg_match('/^[a-z][a-z0-9:-]*$/iD', $name)) {
			throw new InvalidArgumentException('Invalid HTML attribute name');
		}

		if ($value === false || $value === null) {
			continue;
		}

		if ($value === true) {
			$out .= ' ' . $name;
		} elseif (is_scalar($value)) {
			$out .= ' ' . $name . '="' . plugin_weathermap_escape_attr((string) $value) . '"';
		} else {
			throw new InvalidArgumentException('Invalid value for HTML attribute ' . $name);
		}
	}

	return $out;
}

/**
 * Build an <option> element with escaped attributes and label.
 *
 * The label uses the same escaping as attribute values so it round-trips.
 *
 * @param string                     $label      Unescaped option text.
 * @param array<string, scalar|null> $attributes Attributes for wm_editor_attributes().
 *
 * @return string The option element.
 */
function wm_editor_option($label, array $attributes = []) {
	return '<option' . wm_editor_attributes($attributes) . '>' . plugin_weathermap_escape_attr((string) $label) . '</option>';
}

/**
 * @param  mixed $bw
 * @return bool
 */
function wm_editor_validate_bandwidth($bw) {
	// D: a trailing newline would otherwise match and start a new config line.
	if (preg_match('/^(\d+\.?\d*[KMGT]?)$/D', $bw)) {
		return true;
	}

	return false;
}

/**
 * @param  mixed $input
 * @param  array $valid
 * @param  bool  $case_sensitive
 * @return bool
 */
function wm_editor_validate_one_of($input,$valid = [],$case_sensitive = false) {
	if (!$case_sensitive) {
		$input = strtolower($input);
	}

	foreach ($valid as $v) {
		if (!$case_sensitive) {
			$v = strtolower($v);
		}

		if ($v == $input) {
			return true;
		}
	}

	return false;
}

/**
 * Validate an editor action against an explicit allowlist.
 *
 * @param  mixed         $action Raw request action value.
 * @param  array<string> $valid  Allowed editor action names.
 * @return string        The matched action, or an empty string when absent or invalid.
 */
function wm_editor_sanitize_action($action, $valid = []) {
	if (!is_string($action) || $action === '') {
		return '';
	}

	if (!in_array($action, $valid, true)) {
		return '';
	}

	return $action;
}

/**
 * Reject a non-empty editor action that failed allowlist validation.
 *
 * Logs a warning with control characters stripped and sets HTTP 400 when
 * an unknown action name is supplied. Empty or absent actions stay permitted
 * so opening the editor UI without an action continues to render.
 *
 * @param  mixed  $raw_action Unvalidated request value.
 * @param  string $action     Result of wm_editor_sanitize_action().
 * @return bool   True when execution may proceed, false when it should abort.
 */
function wm_editor_action_is_permitted($raw_action, $action) {
	if ($raw_action === '' || $raw_action === null || $action !== '') {
		return true;
	}

	$safe_raw = is_string($raw_action)
		? (string) preg_replace('/[\x00-\x1f\x7f]/', '', $raw_action)
		: gettype($raw_action);

	http_response_code(400);
	cacti_log('WARNING: Invalid Weathermap editor action rejected: ' . $safe_raw, false, 'WEATHERMAP');

	return false;
}

/**
 * Check a new node name entered in the editor.
 *
 * Node names are written as `NODE name` and as link ends in `NODES a b`, and
 * the editor prints them into its inline script. A name must therefore be one
 * word with no control characters, and no quote, angle bracket or backslash.
 * A colon is refused too: NODES reads a trailing `:N`, `:NE10` and so on as
 * an offset, so such a name would not survive a reload.
 * Names already in a map file are not checked here; they are escaped on output.
 *
 * @param  mixed $name The requested name.
 * @return bool  Whether the name may be used.
 */
function wm_editor_valid_node_name($name) {
	return is_string($name) && $name !== '' && !preg_match('/[\x00-\x20\x7f"\'<>:\\\\]/', $name);
}

// Labels for Nodes, Links and Scales shouldn't have spaces in
/**
 * @param  string $str
 * @return mixed
 */
function wm_editor_sanitize_name($str) {
	return str_replace([' '], '', $str);
}

/**
 * @param  string $str
 * @return mixed
 */
function wm_editor_sanitize_selected($str) {
	$res = urldecode($str);

	if (! preg_match('/^(LINK|NODE):/',$res)) {
		return '';
	}

	return wm_editor_sanitize_name($res);
}

/**
 * @param  string $filename
 * @param  array  $allowed_exts
 * @return mixed
 */
function wm_editor_sanitize_file($filename,$allowed_exts = []) {
	$filename = wm_editor_sanitize_uri($filename);

	if ($filename == '') {
		return '';
	}

	$ok = false;

	foreach ($allowed_exts as $ext) {
		$match = '.' . $ext;

		if (strcasecmp(substr($filename, -strlen($match), strlen($match)), $match) === 0) {
			$ok = true;
		}
	}

	if (!$ok) {
		return '';
	}

	return $filename;
}

/**
 * Validate a config basename that has already been decoded by PHP.
 *
 * @param mixed $filename The decoded request value or local basename.
 *
 * @return string The unchanged basename, or an empty string when invalid.
 */
function wm_editor_sanitize_conffile($filename) {
	return MapnameValidator::sanitize($filename);
}

/**
 * Print the CSRF token for a form on the editor start page. The start page
 * does not load Cacti's scripts, so the token is not added to its forms
 * automatically, and Cacti rejects a POST that does not carry it.
 * @return void
 */
function wm_editor_csrf_input() {
	if (function_exists('csrf_get_tokens')) {
		print '<input name="__csrf_magic" type="hidden" value="' . html_escape(csrf_get_tokens()) . '">';
	}
}

/**
 * Render the editor start page: the editor scripts, the new map form and the
 * list of map files.
 *
 * @return void
 */
function show_editor_startpage() {
	global $mapdir, $config_loaded, $configerror;

	$matches = 0;

	getEditorJs();

	print get_md5_include_js('plugins/weathermap/js/editor.js');
	print get_md5_include_js('plugins/weathermap/js/editor.dialogs.js');
	print get_md5_include_js('plugins/weathermap/js/editor.picker.js');
	print get_md5_include_js('plugins/weathermap/js/editor.compact.js');
	print get_md5_include_js('plugins/weathermap/js/editor.assets.js');

	$errormessage = '';

	$weathermap_version = plugin_weathermap_numeric_version();

	if ($configerror != '') {
		$errormessage .= $configerror . '<p>';
	}

	html_start_box(__('Welcome to the PHP Weathermap %s Editor', $weathermap_version, 'weathermap'), '100%', false, 3, 'center', '');
	print '<tr>';
	print '<td>';
	print '<div>' . __('Use the editor to manage nodes, links, notes, colours and image uploads. Edit Raw Configuration provides settings beyond the forms. See the local documentation for workflows and configuration details.', 'weathermap') . '</div>';
	print '</td>';
	print '</tr>';
	html_end_box();

	print '<tr>';
	print __('Do you want to:', 'weathermap') . '<p>';
	print __('Create A New Map:', 'weathermap') . '<br>';
	print '<form method="POST">';
	print __('Named:', 'weathermap') . ' <input type="text" name="mapname" size="20">';

	print '<input name="action" type="hidden" value="newmap">';
	wm_editor_csrf_input();

	print '<button type="submit">' . __('Create', 'weathermap') . '</button>';

	print '<p><small>' . __('Note: filenames must end in .conf and contain no path separators or control characters', 'weathermap') . '</small></p>';
	print '</form>';

	$titles = [];
	$notes  = [];

	$errorstring = '';

	if (is_dir($mapdir)) {
		$n  = 0;
		$dh = opendir($mapdir);

		if ($dh) {
			while (false !== ($file = readdir($dh))) {
				$realfile = $mapdir . '/' . $file;
				$note     = '';

				// skip directories, unreadable files, .files and anything that doesn't come through the sanitiser unchanged
				if ((is_file($realfile)) && (is_readable($realfile)) && (!preg_match("/^\./",$file)) && (wm_editor_sanitize_conffile($file) == $file)) {
					if (!is_writable($realfile)) {
						$note .= '(read-only)';
					}

					$title = '(no title)';
					$fd    = fopen($realfile, 'r');

					if ($fd) {
						while (($buffer = fgets($fd, 4096)) !== false) {
							if (preg_match('/^\s*TITLE\s+(.*)/i', $buffer, $matches)) {
								$title = wm_editor_sanitize_string($matches[1]);
							}
						}

						fclose($fd);

						$titles[$file] = $title;
						$notes[$file]  = $note;

						$n++;
					}
				}
			}

			closedir($dh);
		} else {
			$errorstring = "Can't open mapdir to read.";
		}

		ksort($titles);

		if ($n == 0) {
			$errorstring = 'No files in mapdir';
		}
	} else {
		$errorstring = "NO DIRECTORY named $mapdir";
	}

	print 'OR<br />Create A New Map as a copy of an existing map:<br>';
	print '<form method="POST">';
	print 'Named: <input type="text" name="mapname" size="20"> based on ';

	print '<input name="action" type="hidden" value="newmapcopy">';
	wm_editor_csrf_input();
	print '<select name="sourcemap">';

	if ($errorstring == '') {
		foreach ($titles as $file=>$title) {
			$nicefile = plugin_weathermap_escape_attr($file);
			print "<option value=\"$nicefile\">$nicefile</option>\n";
		}
	} else {
		print '<option value="">' . html_escape($errorstring) . '</option>';
	}

	print '</select>';
	print '<button type="submit">' . __('Create Copy', 'weathermap') . '</button>';
	print '</form>';
	print 'OR<br />';
	print 'Open An Existing Map (looking in ' . html_escape($mapdir) . '):<ul class="filelist">';

	if ($errorstring == '') {
		foreach ($titles as $file=>$title) {
			// $title = $titles[$file];
			$note      = $notes[$file];
			$nicefile  = html_escape($file);
			$fileurl   = plugin_weathermap_escape_attr('?mapname=' . rawurlencode($file));
			$nicetitle = html_escape($title);

			print "<li>$note<a href='$fileurl'>$nicefile</a> - <span class='comment'>$nicetitle</span></li>";
		}
	} else {
		print '<li>' . html_escape($errorstring) . '</li>';
	}

	print '</ul>';

	print '</div>'; // dlgbody
	print '<div class="dlgHelp" id="start_help">PHP Weathermap ' . $weathermap_version
		. ' Copyright &copy; 2005-2019 Howard Jones - howie@thingy.com<br />The current version should always be <a href="http://www.network-weathermap.com/">available here</a>, along with other related software. PHP Weathermap is licensed under the GNU Public License, version 2. See COPYING for details. This distribution also includes the Overlib library by Erik Bosrup.</div>';

	print '</div>'; // dlgStart
	print '</div>'; // withjs
	print '</body></html>';
}

/**
 * @param  mixed $coord
 * @param  int   $gridsnap
 * @return mixed
 */
function snap($coord, $gridsnap = 0) {
	if ($gridsnap == 0) {
		return ($coord);
	} else {
		$rest = $coord % $gridsnap;

		return intval(($coord - $rest + round($rest / $gridsnap) * $gridsnap));
	}
}

/**
 * @param  mixed  $array
 * @param  mixed  $paramarray
 * @param  string $prefix
 * @return mixed
 */
function extract_with_validation($array, $paramarray, $prefix = '') {
	$all_present = true;
	$candidates  = [];

	foreach ($paramarray as $var) {
		$varname = $var[0];
		$vartype = $var[1];
		$varreqd = $var[2];

		if ($varreqd == 'req' && !array_key_exists($varname, $array)) {
			$all_present = false;
		}

		if (array_key_exists($varname, $array)) {
			$varvalue = $array[$varname];

			$waspresent = $all_present;

			switch ($vartype) {
				case 'int':
					if (!preg_match('/^\-*\d+$/', $varvalue)) {
						$all_present = false;
					}

					break;
				case 'float':
					if (!preg_match('/^\d+\.\d+$/', $varvalue)) {
						$all_present = false;
					}

					break;
				case 'yesno':
					if (!preg_match('/^(y|n|yes|no)$/i', $varvalue)) {
						$all_present = false;
					}

					break;
				case 'sqldate':
					if (!preg_match('/^\d\d\d\d\-\d\d\-\d\d$/i', $varvalue)) {
						$all_present = false;
					}

					break;
				case 'any':
					// we don't care at all

					break;
				case 'ip':
					if (!preg_match('/^((\d|[1-9]\d|2[0-4]\d|25[0-5]|1\d\d)(?:\.(\d|[1-9]\d|2[0-4]\d|25[0-5]|1\d\d)){3})$/', $varvalue)) {
						$all_present = false;
					}

					break;
				case 'alpha':
					if (!preg_match('/^[A-Za-z]+$/', $varvalue)) {
						$all_present = false;
					}

					break;
				case 'alphanum':
					if (!preg_match('/^[A-Za-z0-9]+$/', $varvalue)) {
						$all_present = false;
					}

					break;
				case 'bandwidth':
					if (!preg_match('/^\d+\.?\d*[KMGT]*$/i', $varvalue)) {
						$all_present = false;
					}

					break;
				default:
					// an unknown type counts as an error, really
					$all_present = false;

					break;
			}

			if ($all_present) {
				$candidates["{$prefix}{$varname}"] = $varvalue;
			}
		}
	}

	if ($all_present) {
		foreach ($candidates as $key => $value) {
			$GLOBALS[$key] = $value;
		}
	}

	return [$all_present, $candidates];
}

/**
 * List the relative configuration paths of one image library.
 *
 * @param  string $imagedir The objects or backgrounds library.
 * @return string[] Paths such as images/objects/<name>, in filename order.
 */
function get_imagelist($imagedir) {
	global $config;

	require_once __DIR__ . '/editor.assets.php';

	return array_column(wm_asset_library_images($imagedir, $config['base_path'] . '/plugins/weathermap'), 'path');
}

/**
 * Build editor selector entries from a library plus images the map already uses.
 *
 * Used paths missing from the library (for example outside images/) keep their
 * value; their preview URL is empty unless they sit under images/.
 *
 * @param  string      $kind The objects or backgrounds library.
 * @param  string[]    $used Image paths referenced by the map.
 * @param  string|null $root Optional plugin directory; defaults to the installed plugin.
 * @return array[] Entries {kind, name, url, path} sorted by path.
 */
function wm_editor_image_options($kind, $used = [], $root = null) {
	global $config;

	require_once __DIR__ . '/editor.assets.php';

	$entries = [];
	$paths   = [];

	foreach (wm_asset_library_images($kind, $root ?? $config['base_path'] . '/plugins/weathermap') as $image) {
		$entries[] = ['kind' => $kind, 'name' => $image['name'], 'url' => $image['url'], 'path' => $image['path']];
		$paths[$image['path']] = true;
	}

	foreach ($used as $image) {
		if (!is_string($image) || isset($paths[$image])) {
			continue;
		}

		$entries[] = ['kind' => $kind, 'name' => basename($image), 'url' => wm_asset_image_url($image), 'path' => $image];
		$paths[$image] = true;
	}

	// Same comparison as the sort() the editor applied to the plain path list.
	usort($entries, function ($a, $b) {
		return $a['path'] <=> $b['path'];
	});

	return $entries;
}

/**
 * Render one selector option whose preview source is the entry's encoded URL.
 *
 * @param  array       $entry    Entry from wm_editor_image_options().
 * @param  string|null $selected Path to mark selected, or null for none.
 * @return string The option element.
 */
function wm_editor_image_option($entry, $selected = null) {
	$display = ucfirst(str_replace(['.png', '.gif', '.jpg'], '', basename($entry['path'])));

	return wm_editor_option($display, ['selected' => $selected !== null && $entry['path'] == $selected, 'data-description' => $display, 'data-imagesrc' => $entry['url'], 'value' => $entry['path']]);
}

/**
 * Apply map-wide style choices to the DEFAULT node or link and to the items
 * that still inherit them. The fourth field of each row is 'int', 'float', or
 * a list of the only values accepted; any other value leaves the field as it is.
 *
 * @param  WeatherMap $map
 * @param  mixed      $inheritables
 * @return void
 */
function handle_inheritance(&$map, &$inheritables) {
	foreach ($inheritables as $inheritable) {
		$fieldname  = $inheritable[1];
		$formname   = $inheritable[2];
		$validation = $inheritable[3];

		$new = get_nfilter_request_var($formname);

		if (is_array($validation)) {
			if (!in_array($new, $validation, true)) {
				continue;
			}
		} elseif ($validation != '') {
			switch($validation) {
				case 'int':
					$new = intval($new);

					break;
				case 'float':
					$new = floatval($new);

					break;
			}
		}

		$old = ($inheritable[0] == 'node' ? $map->nodes['DEFAULT']->$fieldname : $map->links['DEFAULT']->$fieldname);

		if ($old != $new) {
			if ($inheritable[0] == 'node') {
				$map->nodes['DEFAULT']->$fieldname = $new;

				foreach ($map->nodes as $node_name => $node) {
					if ($node->name != ':: DEFAULT ::' && $old == $node->$fieldname) {
						$map->nodes[$node->name]->$fieldname = $new;
					}
				}
			} elseif ($inheritable[0] == 'link') {
				$map->links['DEFAULT']->$fieldname = $new;

				foreach ($map->links as $link_name => $link) {
					if ($link->name != ':: DEFAULT ::' && $old == $link->$fieldname) {
						$map->links[$link->name]->$fieldname = $new;
					}
				}
			}
		}
	}
}

/**
 * Render a font selector listing the map's registered fonts.
 *
 * @param  WeatherMap $map
 * @param  string     $name
 * @param  mixed      $current
 * @return string
 */
function get_fontlist(&$map,$name,$current) {
	$output = '<select class="fontcombo" name="' . html_escape($name) . '">';

	ksort($map->fonts);

	foreach ($map->fonts as $fontnumber => $font) {
		$output .= wm_editor_option(wm_editor_font_label($fontnumber, $font), ['selected' => $current == $fontnumber, 'value' => $fontnumber]);
	}

	$output .= '</select>';

	return ($output);
}

/**
 * @param  mixed $a_min
 * @param  mixed $a_max
 * @param  mixed $b_min
 * @param  mixed $b_max
 * @return bool
 */
function range_overlaps($a_min, $a_max, $b_min, $b_max) {
	if ($a_min > $b_max) {
		return false;
	}

	if ($b_min > $a_max) {
		return false;
	}

	return true;
}

/**
 * @param  mixed $a_min
 * @param  mixed $a_max
 * @param  mixed $b_min
 * @param  mixed $b_max
 * @return mixed
 */
function common_range($a_min,$a_max, $b_min, $b_max) {
	$min_overlap = max($a_min, $b_min);
	$max_overlap = min($a_max, $b_max);

	return [$min_overlap, $max_overlap];
}

/**
 * distance - find the distance between two points
 *
 * @param  mixed $ax
 * @param  mixed $ay
 * @param  mixed $bx
 * @param  mixed $by
 * @return mixed
 */
function distance($ax, $ay, $bx, $by) {
	$dx = $bx - $ax;
	$dy = $by - $ay;

	return sqrt($dx * $dx + $dy * $dy);
}

/**
 * @param  WeatherMap $map
 * @param  mixed      $targets
 * @param  bool       $ignore_tidied
 * @return void
 */
function tidy_links(&$map, $targets, $ignore_tidied = false) {
	// not very efficient, but it saves looking for special cases (a->b & b->a together)
	$ntargets = count($targets);
	$i        = 1;

	foreach ($targets as $target) {
		tidy_link($map, $target, $i, $ntargets, $ignore_tidied);
		$i++;
	}
}

/**
 * tidy_link - change link offsets so that link is horizontal or vertical, if possible.
 *             if not possible, change offsets to the closest facing compass points
 * @param  WeatherMap $map
 * @param  mixed      $target
 * @param  mixed      $linknumber
 * @param  mixed      $linktotal
 * @param  mixed      $ignore_tidied
 * @return void
 */
function tidy_link(&$map,$target, $linknumber = 1, $linktotal = 1, $ignore_tidied = false) {
	// print "\n-----------------------------------\nTidying $target...\n";
	if (isset($map->links[$target]) && isset($map->links[$target]->a)) {
		$node_a = $map->links[$target]->a;
		$node_b = $map->links[$target]->b;

		$new_a_offset = '0:0';
		$new_b_offset = '0:0';

		// Update TODO: if the nodes are already directly left/right or up/down, then use compass-points, not pixel offsets
		// (e.g. N90) so if the label changes, they won't need to be re-tidied

		// First bounding box in the node's boundingbox array is the icon, if there is one, or the label if not.
		$bb_a = $node_a->boundingboxes[0];
		$bb_b = $node_b->boundingboxes[0];

		// figure out if they share any x or y coordinates
		$x_overlap = range_overlaps($bb_a[0], $bb_a[2], $bb_b[0], $bb_b[2]);
		$y_overlap = range_overlaps($bb_a[1], $bb_a[3], $bb_b[1], $bb_b[3]);

		$a_x_offset = 0;
		$a_y_offset = 0;
		$b_x_offset = 0;
		$b_y_offset = 0;

		// if they are side by side, and there's some common y coords, make link horizontal
		if (!$x_overlap && $y_overlap) {
			// print "SIDE BY SIDE\n";

			// snap the X coord to the appropriate edge of the node
			if ($bb_a[2] < $bb_b[0]) {
				$a_x_offset = $bb_a[2] - $node_a->x;
				$b_x_offset = $bb_b[0] - $node_b->x;
			}

			if ($bb_b[2] < $bb_a[0]) {
				$a_x_offset = $bb_a[0] - $node_a->x;
				$b_x_offset = $bb_b[2] - $node_b->x;
			}

			// this should be true whichever way around they are
			[$min_overlap,$max_overlap] = common_range($bb_a[1],$bb_a[3],$bb_b[1],$bb_b[3]);

			$overlap = $max_overlap - $min_overlap;
			$n       = $overlap / ($linktotal + 1);

			$a_y_offset = $min_overlap + ($linknumber * $n) - $node_a->y;
			$b_y_offset = $min_overlap + ($linknumber * $n) - $node_b->y;

			$new_a_offset = sprintf('%d:%d', $a_x_offset,$a_y_offset);
			$new_b_offset = sprintf('%d:%d', $b_x_offset,$b_y_offset);
		}

		// if they are above and below, and there's some common x coords, make link vertical
		if (!$y_overlap && $x_overlap) {
			// print "ABOVE/BELOW\n";

			// snap the Y coord to the appropriate edge of the node
			if ($bb_a[3] < $bb_b[1]) {
				$a_y_offset = $bb_a[3] - $node_a->y;
				$b_y_offset = $bb_b[1] - $node_b->y;
			}

			if ($bb_b[3] < $bb_a[1]) {
				$a_y_offset = $bb_a[1] - $node_a->y;
				$b_y_offset = $bb_b[3] - $node_b->y;
			}

			[$min_overlap,$max_overlap] = common_range($bb_a[0],$bb_a[2],$bb_b[0],$bb_b[2]);

			$overlap = $max_overlap - $min_overlap;
			$n       = $overlap / ($linktotal + 1);

			// move the X coord to the centre of the overlapping area
			$a_x_offset = $min_overlap + ($linknumber * $n) - $node_a->x;
			$b_x_offset = $min_overlap + ($linknumber * $n) - $node_b->x;

			$new_a_offset = sprintf('%d:%d', $a_x_offset,$a_y_offset);
			$new_b_offset = sprintf('%d:%d', $b_x_offset,$b_y_offset);
		}

		// if no common coordinates, figure out the best diagonal...
		if (!$y_overlap && !$x_overlap) {
			$pt_a = new WMPoint($node_a->x, $node_a->y);
			$pt_b = new WMPoint($node_b->x, $node_b->y);

			$line = new WMLineSegment($pt_a, $pt_b);

			$tangent = $line->vector;
			$tangent->normalise();

			$normal = $tangent->getNormal();

			$pt_a->AddVector($normal, 15 * ($linknumber - 1));
			$pt_b->AddVector($normal, 15 * ($linknumber - 1));

			$a_x_offset = $pt_a->x - $node_a->x;
			$a_y_offset = $pt_a->y - $node_a->y;

			$b_x_offset = $pt_b->x - $node_b->x;
			$b_y_offset = $pt_b->y - $node_b->y;

			$new_a_offset = sprintf('%d:%d', $a_x_offset,$a_y_offset);
			$new_b_offset = sprintf('%d:%d', $b_x_offset,$b_y_offset);
		}

		// unwritten/implied - if both overlap, you're doing something weird and you're on your own
		// finally, update the offsets
		$map->links[$target]->a_offset = $new_a_offset;
		$map->links[$target]->b_offset = $new_b_offset;

		// and also add a note that this link was tidied, and is eligible for automatic tidying
		$map->links[$target]->add_hint('_tidied', '1');
	}
}

/**
 * @param  WeatherMap $map
 * @return void
 */
function untidy_links(&$map) {
	foreach ($map->links as $link) {
		$link->a_offset = 'C';
		$link->b_offset = 'C';
	}
}

/**
 * @param  WeatherMap $map
 * @param  bool       $ignore_tidied
 * @return void
 */
function retidy_links(&$map, $ignore_tidied = false) {
	$routes = [];
	$done   = [];

	foreach ($map->links as $link) {
		if (isset($link->a)) {
			$route = $link->a->name . ' ' . $link->b->name;

			if (strcmp($link->a->name, $link->b->name) > 0) {
				$route = $link->b->name . ' ' . $link->a->name;
			}

			$routes[$route][] = $link->name;
		}
	}

	foreach ($map->links as $link) {
		if (isset($link->a)) {
			$route = $link->a->name . ' ' . $link->b->name;

			if (strcmp($link->a->name, $link->b->name) > 0) {
				$route = $link->b->name . ' ' . $link->a->name;
			}

			if (($ignore_tidied || $link->get_hint('_tidied') == 1) && !isset($done[$route]) && isset($routes[$route])) {
				if (sizeof($routes[$route]) == 1) {
					tidy_link($map, $link->name);

					$done[$route] = 1;
				} else {
					// handle multi-links specially...
					tidy_links($map, $routes[$route]);

					// mark it so we don't do it again when the other links come by
					$done[$route] = 1;
				}
			}
		}
	}
}

/**
 * @param  string $str
 * @return void
 */
function editor_log($str) {
	// $f = fopen('editor.log','a');
	// fputs($f, $str);
	// fclose($f);
}

/**
 * Explain why a map with a skipped INCLUDE cannot be saved from the editor.
 *
 * @return string The translated explanation.
 */
function wm_editor_skipped_include_text() {
	return __('This map has an INCLUDE that was skipped because the file is not a .conf file in the configs directory or beside the map. Saving would drop what that file defines, so changes cannot be saved until the INCLUDE is fixed.', 'weathermap');
}

/**
 * The editor page notice for a map loaded with a skipped INCLUDE.
 *
 * @param WeatherMap $map The map the editor loaded.
 * @return string Escaped HTML, or an empty string when every INCLUDE was read.
 */
function wm_editor_skipped_include_notice($map) {
	if (empty($map->refused_includes)) {
		return '';
	}

	return "<div class='wm_warning' id='wm-skipped-include' role='alert'><p>" . html_escape(wm_editor_skipped_include_text()) . '</p></div>';
}

/**
 * @return void
 */
function getEditorJs() {
	?>
	<script type='text/javascript' <?php print plugin_weathermap_csp_nonce(); ?>>
	var sessionMessageOk    = '<?php print __esc('Ok', 'weathermap'); ?>';
	var sessionMessageTitle = '<?php print __esc('Operation successful', 'weathermap'); ?>';
	var sessionMessageSave  = '<?php print __esc('The Operation was successful.  Details are below.', 'weathermap'); ?>';
	var sessionMessagePause = '<?php print __esc('Pause', 'weathermap'); ?>';

	var moveNodeHelp  = '<?php print __esc('Click on the map where you would like to move the node to.', 'weathermap'); ?>';
	var viaLinkHelp   = '<?php print __esc('Click on the map via which point you want to redirect link.', 'weathermap'); ?>';
	var addLinkHelp   = '<?php print __esc('Click on the first node for the start of the link.', 'weathermap'); ?>';
	var timeStHelp    = '<?php print __esc('Click on the map where you would like to put the timestamp.', 'weathermap'); ?>';
	var posLegendHelp = '<?php print __esc('Click on the map where you would like to put the legend.', 'weathermap'); ?>';
	var addNodeHelp   = '<?php print __esc('Click on the map where you would like to add a new node.', 'weathermap'); ?>';

	var wmEditorText = <?php print json_encode([
		'imageText0' => __('−', 'weathermap'),
		'imageText1' => __('No images in this library yet.', 'weathermap'),
		'imageText2' => __('Choose a PNG, JPG or GIF to upload.', 'weathermap'),
		'imageText3' => __('The request failed. Please try again.', 'weathermap'),
		'imageText4' => __('Upload failed.', 'weathermap'),
		'imageText5' => __('Choose a PNG, JPG or GIF file up to 5 MB.', 'weathermap'),
		'imageText6' => __('No gradient', 'weathermap'),
		'imageText7' => __('Custom colour', 'weathermap'),
		'imageText8' => __('Remove range', 'weathermap'),
		'imageText9' => __('Delete %s', '%s', 'weathermap'),
		'imageText10' => __('Delete image "%s" from the server?', '%s', 'weathermap'),
		'imageText11' => __('Images: %s', '%s', 'weathermap'),
		'imageText13' => __('Uploaded %s', '%s', 'weathermap'),
		'imageText14' => __('Label Only', 'weathermap'),
		'imageText15' => __('No background', 'weathermap'),
		'imageUsed' => __('Used by: %s', '%s', 'weathermap'),
		'imageUnused' => __('Not used by a map', 'weathermap'),

		'colourText0' => __('No gradient', 'weathermap'),
		'colourText1' => __('Custom colour', 'weathermap'),
		'colourText2' => __('−', 'weathermap'),
		'colourText3' => __('No DEFAULT ranges. See Advanced settings for named scales.', 'weathermap'),
		'colourText4' => __('The request failed. Please try again.', 'weathermap'),
		'colourText5' => __('Upload failed.', 'weathermap'),
		'colourText6' => __('Choose a PNG, JPG or GIF file up to 5 MB.', 'weathermap'),
		'colourText7' => __('Remove range', 'weathermap'),
		'colourText8' => __('Custom (%s)', '%s', 'weathermap'),
		'historyUndo' => __('Undo', 'weathermap'),
		'historyRedo' => __('Redo', 'weathermap'),
		'historyEmpty' => __('No map changes to undo or redo.', 'weathermap'),
		'historyAvailable' => __('Undo: %s steps; Redo: %s steps.', '%s', '%s', 'weathermap'),
		'historyDialog' => __('Save or cancel the open dialog before using Undo or Redo.', 'weathermap'),
		'historyStorage' => __('Undo and Redo require browser session storage.', 'weathermap'),
		'saveError' => __('Unable to save changes. Please try again.', 'weathermap'),
		'skippedInclude' => wm_editor_skipped_include_text(),
		'staleError' => __('This map has changed since you opened it. Reload the editor before saving your changes.', 'weathermap'),
		'backgroundColour' => __('Map Background Colour', 'weathermap'),
		'borderColour' => __('Link Border Colour', 'weathermap'),
		'includedScaleHelp' => __('Scales from included configurations are read-only here. Edit their source files to change them.', 'weathermap'),
		'rangeScale' => __('Scale', 'weathermap'),
		'rangeFrom' => __('From (usually %)', 'weathermap'),
		'rangeTo' => __('To (usually %)', 'weathermap'),
		'rangeLabel' => __('Label', 'weathermap'),
		'rangeColour' => __('Colour', 'weathermap'),
		'gradientColour' => __('Gradient End', 'weathermap'),
		'palette' => ['Black' => __('Black', 'weathermap'), 'White' => __('White', 'weathermap'), 'Blue' => __('Blue', 'weathermap'), 'Red' => __('Red', 'weathermap'), 'Green' => __('Green', 'weathermap'), 'Purple' => __('Purple', 'weathermap'), 'Orange' => __('Orange', 'weathermap'), 'Grey' => __('Grey', 'weathermap'), 'None' => __('None', 'weathermap')],
		'iconSearchPlaceholder' => __('Search icons…', 'weathermap'),
		'iconSearchLabel' => __('Search node icons', 'weathermap'),
		'iconGroupLabel' => __('Node icons', 'weathermap'),
		'iconChoosePrompt' => __('Choose an icon', 'weathermap'),
		'iconMatchCount' => __('Matching icons: %s', '%s', 'weathermap'),
		'iconNoMatches' => __('No matching icons', 'weathermap'),

		'currentInterface'     => __('Current interface', 'weathermap'),
		'advanced'             => __('Advanced settings', 'weathermap'),
		'hideAdvanced'         => __('Hide advanced settings', 'weathermap'),
		'useInterface'         => __('Use interface', 'weathermap'),
		'changeInterface'      => __('Traffic interface', 'weathermap'),
		'searchInterface'      => __('Search device or interface', 'weathermap'),
		'noInterface'          => __('No interface selected', 'weathermap'),
		'addNoteHelp' => __('Click on the map where you would like to add a note.', 'weathermap'),
		'noteTitle' => __('Note', 'weathermap'),
		'noteDeleteTitle' => __('Delete Note Confirmation', 'weathermap'),
		'noteDeleteAction' => __('Delete Note', 'weathermap'),
		'noteDelete' => __('Delete note "%s"?', '%s', 'weathermap'),
		'noteError' => __('Unable to save changes. Please try again.', 'weathermap'),
		'currentGraph'         => __('Current graph: %s', '%s', 'weathermap'),
		'customConfig'         => __('Custom configuration — see Advanced settings', 'weathermap'),
		'chooseInterface'      => __('Choose an interface below', 'weathermap'),
		'bandwidthIn'          => __('Bandwidth into %s', '%s', 'weathermap'),
		'bandwidthOut'         => __('Bandwidth out of %s', '%s', 'weathermap'),
		'graphSelected'        => __('Graph %s — data, click destination and hover graph selected. Save to apply.', '%s', 'weathermap'),
		'trafficHoverHint' => __('Shown first on hover. Use interface sets this automatically; change it only for a custom preview URL.', 'weathermap'),
		'combinedSources' => __('Combined traffic from %s sources', '%s', 'weathermap'),
		'sourceAdded' => __('Traffic source added to the map total. Hover and click graphs are unchanged. Save to apply.', 'weathermap'),
		'sourceAlreadyAdded' => __('This source is already included. Select a different source in this search box to add more.', 'weathermap'),
		'removeSource' => __('Remove source', 'weathermap'),
		'sourceRemoved' => __('Measured source removed. Hover and click graphs are unchanged. Save to apply.', 'weathermap'),
		'noMeasuredSources' => __('No measured traffic sources selected.', 'weathermap'),
		'chooseSourceFirst' => __('Choose an additional interface from the search results above, then click Add traffic source.', 'weathermap'),
		'sourceReady' => __('Additional interface selected. Add traffic source keeps the primary interface and other sources.', 'weathermap'),
		'primarySource' => __('Primary source — use "Use interface" at the top to change', 'weathermap'),
		'choosePrimaryFirst' => __('Choose the primary traffic interface in the main form first.', 'weathermap'),
		'chooseSource' => __('Add additional traffic sources', 'weathermap'),
		'linkAdvancedHint' => __('Adjust traffic label positions, or use custom sources and URLs. Leave sources and URLs unchanged for a normal traffic link.', 'weathermap'),
		'customSourcesChanged' => __('Custom traffic sources changed. Save to apply. Hover graphs and click destination are unchanged.', 'weathermap'),
		'extraUrlsHint' => __('One additional image URL maximum. This is the same preview managed under Additional hover graphs.', 'weathermap'),
		'trafficSources' => __('Traffic sources', 'weathermap'),
		'trafficSourcesHint' => __('Optional: add other interfaces to the map total. Change the primary interface in the main form; remove extra sources below. Hover and click graphs stay unchanged. A matching aggregate graph must be configured separately in Cacti. Save applies changes.', 'weathermap'),
		'additionalGraph' => __('Additional graph', 'weathermap'),
		'noGraphRrd' => __('No RRD file listed for this graph', 'weathermap'),
		'customHoverGraph' => __('Custom hover graph', 'weathermap'),
		'removeHoverGraph' => __('Remove graph', 'weathermap'),
		'hoverLimit' => __('One additional graph maximum. Replace or remove it to choose another.', 'weathermap'),
		'additionalGraphs' => __('Additional hover graphs', 'weathermap'),
		'clickDestination' => __('Click destination', 'weathermap'),
		'clickDestinationHint' => __('Usually leave this set to the traffic graph. Change it only to open a different graph or page when clicking the link. This does not change measured traffic or hover graphs.', 'weathermap'),
		'appearance' => __('Appearance', 'weathermap'),
		'bandwidthHint' => __('Capacity, for example 100M or 1G.', 'weathermap'),
		'commentsHint' => __('Text along the link; the percentage sets its position.', 'weathermap'),
		'appearanceComments' => __('Appearance and comments', 'weathermap'),
		'linkHelp' => __('Help', 'weathermap'),
		'linkPurpose'          => __('Choose a traffic interface and capacity, then Save. Additional hover graphs adds optional previews. Advanced settings contains custom traffic sources and URLs. Edit Raw Configuration edits map syntax directly.', 'weathermap'),
		'browseInterface'      => __('Type a device or interface, or browse all', 'weathermap'),
		'browseAll'            => __('Browse all', 'weathermap'),
		'applyInterfaceHint' => __('Choose a primary interface, then click "Use interface". Additional sources and hover graphs are kept. Save applies changes.', 'weathermap'),
		'lookingUp'            => __('Looking up device and interface...', 'weathermap'),
		'customInterface'      => __('Custom or unavailable interface', 'weathermap'),
		'unavailableInterface' => __('Interface name unavailable', 'weathermap'),
		'displayName'          => __('Display name', 'weathermap'),
		'icon'                 => __('Icon', 'weathermap'),
		'graphType'            => __('Graph type', 'weathermap'),
		'hoverGraphs'          => __('Hover graphs', 'weathermap'),
		'deleteNode'           => __('Delete Node', 'weathermap'),
		'nodePurpose'          => __('For a node used as a label or icon at the end of a link, the main controls are enough. Advanced adds hover graphs such as CPU, memory or traffic, custom click destinations and the internal node ID.', 'weathermap'),
		'nodeDisplayHelp'      => __('Display name and icon: Choose what appears on the map. Display name position places the name over the icon. Map position (X, Y) sets the node coordinates; Move lets you place the node on the map.', 'weathermap'),
		'nodeHoverHelp'        => __('Hover graphs: Filter by graph type and search for a graph. Add includes another graph; Replace replaces the existing hover graphs. Save applies your changes.', 'weathermap'),
		'nodeAdvancedHelp'     => __('Advanced: The internal name identifies the node in the map configuration. Info URLs set the click destination; Hover Graph URLs set the images shown on hover. Use these for custom destinations or external graphs.', 'weathermap'),
		'searchGraph'          => __('Search device or graph', 'weathermap'),
		'hoverSummary'         => __('Hover graphs: %s', '%s', 'weathermap'),
		'unavailableGraph'     => __('unavailable graph', 'weathermap'),
		'customImages'         => __('custom images', 'weathermap'),
		'noHover'              => __('No hover graphs configured', 'weathermap'),
		'internalLink'         => __('Internal link ID: %s', '%s', 'weathermap'),
		'nodeTitle'            => __('Node: %s', '%s', 'weathermap'),
		'deleteLinkPrompt'     => __('Remove the link between %1$s and %2$s?', '%1$s', '%2$s', 'weathermap'),
		'keepLinkNodes'        => __('The nodes and Cacti graphs will remain.', 'weathermap'),
	], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
	var delNodePrompt = <?php print json_encode(__('Delete %s from this map?', '%s', 'weathermap'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
	var delNodeConnected = <?php print json_encode(__('Connected links to remove: %s.', '%s', 'weathermap'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
	var delNodeKeepDevice = <?php print json_encode(__('The Cacti device and its graphs will remain.', 'weathermap'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

	var delNodeWarning  = '<?php print __esc('WARNING: Pressing \'Delete Node\' will delete this Node.', 'weathermap'); ?>';
	var delNodeTitle    = '<?php print __esc('Delete Node Confirmation', 'weathermap'); ?>';
	var delLinkWarning  = '<?php print __esc('WARNING: Pressing \'Delete Link\' will delete this Link.', 'weathermap'); ?>';
	var delLinkTitle    = '<?php print __esc('Delete Link Confirmation', 'weathermap'); ?>';
	var txtCancel       = '<?php print __esc('Cancel', 'weathermap'); ?>';
	var txtDelLink      = '<?php print __esc('Delete Link', 'weathermap'); ?>';
	var txtDelNode      = '<?php print __esc('Delete Node', 'weathermap'); ?>';
	var txtPosition     = '<?php print __esc('Position', 'weathermap'); ?>';

	var txtNodeActions = '<?php print __esc('Node Actions', 'weathermap'); ?>';
	var txtLinkActions = '<?php print __esc('Link Actions', 'weathermap'); ?>';
	var txtMove        = '<?php print __esc('Move', 'weathermap'); ?>';
	var txtClone       = '<?php print __esc('Clone', 'weathermap'); ?>';
	var txtEdit        = '<?php print __esc('Edit Raw Configuration', 'weathermap'); ?>';
	var txtDelete      = '<?php print __esc('Delete', 'weathermap'); ?>';
	var txtVia         = '<?php print __esc('Via', 'weathermap'); ?>';
	var txtTidy        = '<?php print __esc('Tidy', 'weathermap'); ?>';
	var txtProperties  = '<?php print __esc('Properties', 'weathermap'); ?>';

	// seed the help text. Done in a big lump here, so we could make a foreign language version someday.

	var helptexts = {
		'link_target':        '<?php print __esc('Where should Weathermap get data for this link? This can either be an RRD file, or an HTML with special comments in it (normally from MRTG).', 'weathermap'); ?>',
		'link_width':         '<?php print __esc('How wide the link arrow will be drawn, in pixels.', 'weathermap'); ?>',
		'link_infourl':       '<?php print __esc('If you are using the \'overlib\' HTML style then this is the URL that will be opened when you click on the link', 'weathermap'); ?>',
		'link_hover':         '<?php print __esc('If you are using the \'overlib\' HTML style then this is the URL of the image that will be shown when you hover over the link', 'weathermap'); ?>',
		'link_bandwidth_in':  '<?php print __esc('The bandwidth from the first node to the second node', 'weathermap'); ?>',
		'link_bandwidth_out': '<?php print __esc('The bandwidth from the second node to the first node (if that is different)', 'weathermap'); ?>',
		'link_commentin':     '<?php print __esc('The text that will appear alongside the link', 'weathermap'); ?>',
		'link_commentout':    '<?php print __esc('The text that will appear alongside the link', 'weathermap'); ?>',
		'node_infourl':       '<?php print __esc('If you are using the \'overlib\' HTML style then this is the URL that will be opened when you click on the node', 'weathermap'); ?>',
		'node_hover':         '<?php print __esc('If you are using the \'overlib\' HTML style then this is the URL of the image that will be shown when you hover over the node', 'weathermap'); ?>',
		'node_x':             '<?php print __esc('How far from the left to position the node, in pixels', 'weathermap'); ?>',
		'node_y':             '<?php print __esc('How far from the top to position the node, in pixels', 'weathermap'); ?>',
		'node_label':         '<?php print __esc('The text that appears on the node', 'weathermap'); ?>',
		'node_new_name':      '<?php print __esc('The name used for this node when defining links', 'weathermap'); ?>',
		'tb_newfile':         '<?php print __esc('Change to a different file, or start creating a new one.', 'weathermap'); ?>',
		'tb_addnode':         '<?php print __esc('Add a new node to the map', 'weathermap'); ?>',
		'tb_addlink':         '<?php print __esc('Add a new link to the map, by joining two nodes together.', 'weathermap'); ?>',
		'hover_tb_newfile':   '<?php print __esc('Select a different map to edit, or start a new one.', 'weathermap'); ?>',

		// These are the default text - what appears when nothing more interesting
		// is happening. One for each dialog/location.
		'link_default':       '<?php print __esc('This is where help appears for links', 'weathermap'); ?>',
		'map_default':        '<?php print __esc('This is where help appears for maps', 'weathermap'); ?>',
		'node_default':       '<?php print __esc('This is where help appears for nodes', 'weathermap'); ?>',
		'tb_default':         '<?php print __esc('or click a Node or Link to edit its properties', 'weathermap'); ?>'
	};
	</script>
	<?php
}
