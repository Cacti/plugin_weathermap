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

include_once('../../include/auth.php');
require_once __DIR__ . '/setup.php';

global $config;
include_once($config['library_path'] . '/rrd.php');
include_once($config['base_path'] . '/plugins/weathermap/lib/WeatherMap.class.php');
include_once($config['base_path'] . '/plugins/weathermap/lib/poller-common.php');
require_once __DIR__ . '/lib/map-title.php';

$weathermap_confdir = realpath(__DIR__ . '/configs');

$actions = [
	'1' => __('Delete', 'weathermap'),
	'2' => __('Duplicate', 'weathermap'),
	'3' => __('Disable', 'weathermap'),
	'4' => __('Enable', 'weathermap'),
//	'5' => __('Change Permissions', 'weathermap'),
//	'6' => __('Change Group', 'weathermap'),
	'7' => __('Rebuild Now', 'weathermap')
];

$perm_actions = [
	'1' => __('Grant Access', 'weathermap'),
	'2' => __('Revoke Access', 'weathermap')
];

set_default_action();

$wm_post_actions = [
	'actions', 'enable_poller_output', 'group_update', 'groupadmin_delete', 'chgroup_update',
	'map_settings_delete', 'save', 'perms_add_user', 'perms_delete_user', 'delete_map',
	'deactivate_map', 'activate_map', 'move_map_up', 'move_map_down', 'move_group_up',
	'move_group_down', 'addmap', 'dupmap', 'newmap', 'rebuildnow'
];

if (!wm_require_post($wm_post_actions, get_request_var('action'))) {
	exit;
}

switch (get_request_var('action')) {
	case 'actions':
		weathermap_form_actions();

		break;
	case 'enable_poller_output':
		weathermap_setting_save(0, 'rrd_use_poller_output', 1);
		header('Location: weathermap-cacti-plugin-mgmt.php?action=map_settings&id=0');

		break;
	case 'group_update':
		$id      = get_filter_request_var('id');
		$newname = get_request_var('gname');

		if ($id >= 0 && $newname != '') {
			weathermap_group_update($id, $newname);
		}

		if (empty($id) && $newname != '') {
			weathermap_group_create($newname);
		}

		header('Location: weathermap-cacti-plugin-mgmt.php?action=groupadmin');

		break;
	case 'groupadmin_delete':
		$id = get_filter_request_var('id');

		if ($id >= 1) {
			weathermap_group_delete($id);
		}

		header('Location: weathermap-cacti-plugin-mgmt.php?action=groupadmin');

		break;
	case 'group_form':
		$id = -1;

		top_header();
		wm_mgmt_post_script();

		$id = get_filter_request_var('id');

		if ($id >= 0) {
			weathermap_group_form($id);
		}

		bottom_footer();

		break;
	case 'groupadmin':
		top_header();
		wm_mgmt_post_script();

		weathermap_group_editor();

		bottom_footer();

		break;
	case 'chgroup_update':
		$mapid   = -1;
		$groupid = -1;

		$mapid   = get_filter_request_var('map_id');
		$groupid = get_filter_request_var('new_group');

		if (($groupid > 0) && ($mapid >= 0)) {
			weathermap_set_group($mapid, $groupid);
		}

		header('Location: weathermap-cacti-plugin-mgmt.php');

		break;
	case 'chgroup':
		top_header();
		wm_mgmt_post_script();
		weathermap_chgroup(get_filter_request_var('id'));
		bottom_footer();

		break;
	case 'map_settings_delete':
		$mapid     = get_filter_request_var('mapid');
		$settingid = get_filter_request_var('id');

		if (!is_null($mapid) && !is_null($settingid)) {
			weathermap_setting_delete($mapid, $settingid);
		}

		header('Location: weathermap-cacti-plugin-mgmt.php?action=map_settings&id=' . $mapid);

		break;
	case 'save':
		$mapid     = get_filter_request_var('mapid');
		$settingid = get_filter_request_var('id');
		$name      = get_nfilter_request_var('name');
		$value     = get_nfilter_request_var('value');

		weathermap_setting_update($mapid, $settingid, $name, $value);

		header('Location: weathermap-cacti-plugin-mgmt.php?action=map_settings&id=' . $mapid);

		break;
	case 'map_settings_form':
		top_header();
		wm_mgmt_post_script();

		$mapid = get_filter_request_var('mapid');
		$id    = get_filter_request_var('id');

		if ($id > 0) {
			weathermap_map_settings_form($mapid, $id);
		} else {
			weathermap_map_settings_form($mapid);
		}

		bottom_footer();

		break;
	case 'map_settings':
		top_header();
		wm_mgmt_post_script();
		weathermap_map_settings(get_filter_request_var('id'));
		bottom_footer();

		break;
	case 'perms_add_user':
		$mapid  = get_filter_request_var('mapid');
		$userid = get_filter_request_var('userid');

		perms_add_user($mapid, $userid);
		header('Location: weathermap-cacti-plugin-mgmt.php?action=perms_edit&id=' . $mapid);

		break;
	case 'perms_delete_user':
		$mapid  = get_filter_request_var('mapid');
		$userid = get_filter_request_var('userid');

		perms_delete_user($mapid, $userid);
		header('Location: weathermap-cacti-plugin-mgmt.php?action=perms_edit&id=' . $mapid);

		break;
	case 'perms_edit':
		top_header();
		wm_mgmt_post_script();
		perms_list(get_filter_request_var('id'));
		bottom_footer();

		break;
	case 'delete_map':
		map_delete(get_filter_request_var('id'));

		header('Location: weathermap-cacti-plugin-mgmt.php');

		break;
	case 'deactivate_map':
		map_deactivate(get_filter_request_var('id'));

		header('Location: weathermap-cacti-plugin-mgmt.php');

		break;
	case 'activate_map':
		map_activate(get_filter_request_var('id'));

		header('Location: weathermap-cacti-plugin-mgmt.php');

		break;
	case 'move_map_up':
		$id = get_filter_request_var('id');

		map_move($id, -1);

		header('Location: weathermap-cacti-plugin-mgmt.php');

		break;
	case 'move_map_down':
		$id = get_filter_request_var('id');

		map_move($id, 1);

		header('Location: weathermap-cacti-plugin-mgmt.php');

		break;
	case 'move_group_up':
		$id = get_filter_request_var('id');

		weathermap_group_move($id, -1);

		header('Location: weathermap-cacti-plugin-mgmt.php?action=groupadmin');

		break;
	case 'move_group_down':
		$id = get_filter_request_var('id');

		weathermap_group_move($id, 1);

		header('Location: weathermap-cacti-plugin-mgmt.php?action=groupadmin');

		break;
	case 'viewconfig':
		top_graph_header();

		if (isset_request_var('file')) {
			preview_config(get_nfilter_request_var('file'));
		} else {
			print __('No such file.', 'weathermap');
		}

		bottom_footer();

		break;
	case 'delete_config':
		if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); break; }
		require_once __DIR__ . '/lib/editor.config-delete.php';
		$file = get_nfilter_request_var('file');
		$result = wm_config_delete($weathermap_confdir, $file);
		if ($result === 'deleted') {
			raise_message('config_deleted', html_escape(__('Configuration file %s deleted.', $file, 'weathermap')), MESSAGE_LEVEL_INFO);
		} elseif ($result === 'used') {
			raise_message('config_in_use', html_escape(__('Configuration file %s is used by a map. Remove that map first.', $file, 'weathermap')), MESSAGE_LEVEL_ERROR);
		} else {
			raise_message('config_delete_failed', __('Unable to delete the configuration file.', 'weathermap'), MESSAGE_LEVEL_ERROR);
		}
		header('Location: weathermap-cacti-plugin-mgmt.php?action=addmap_picker');
		break;
	case 'addmap_picker':
		top_header();
		wm_mgmt_post_script();

		if (isset_request_var('show') && get_nfilter_request_var('show') == 'all') {
			addmap_picker(true);
		} else {
			addmap_picker(false);
		}

		bottom_footer();

		break;
	case 'addmap':
		if (isset_request_var('file')) {
			add_config(get_nfilter_request_var('file'));

			header('Location: weathermap-cacti-plugin-mgmt.php');
		} else {
			print __('No such file.', 'weathermap');
		}

		break;
	case 'dupmap':
		if (isset_request_var('mapid') && isset_request_var('file') && isset_request_var('title')) {
			map_duplicate(get_filter_request_var('mapid'), get_nfilter_request_var('title'), get_nfilter_request_var('file'));

			header('Location: weathermap-cacti-plugin-mgmt.php');
		}

		break;
	case 'newmap':
		if (isset_request_var('srcmap') && get_nfilter_request_var('srcmap') != '-1') {
			newMap(get_nfilter_request_var('newfile'), get_nfilter_request_var('srcmap'), get_nfilter_request_var('newtitle'));
		} else {
			newMap(get_nfilter_request_var('newfile'), '', get_nfilter_request_var('newtitle'));
		}

		header('Location: weathermap-cacti-plugin-mgmt.php?action=addmap_picker&header=false');

		break;
	case 'rebuildnow':
		$start = microtime(true);

		// Don't hold the request (and the user's session) while the poller renders.
		if (weathermap_run_maps(__DIR__, true, [], false)) {
			$end = microtime(true);

			raise_message('rebuild_all', __('All Maps have been Rebuilt in %0.2f Seconds!', $end - $start, 'weathermap'), MESSAGE_LEVEL_INFO);
		} else {
			raise_message('rebuild_all', __('Maps are being rendered now. Please try again shortly.', 'weathermap'), MESSAGE_LEVEL_WARN);
		}

		header('Location: ' . $config['url_path'] . 'plugins/weathermap/weathermap-cacti-plugin-mgmt.php?header=false');
		exit;
	default:
		// by default, just list the map setup
		top_header();
		wm_mgmt_post_script();

		maplist();

		// Ensure that the map config file directory is writable
		$mapdir = $config['base_path'] . '/plugins/weathermap/configs';

		if (!is_writable($mapdir)) {
			cacti_log("FATAL: The map config directory ($mapdir) is not writable by the web server user. You will not be able to edit any files until this is corrected. [WMEDIT01]", true, 'WEATHERMAP');

			raise_message_javascript(__('Weathermap Permission Error', 'weathermap'), __('Editor directory permissions are not correct!', 'weathermap'), __('The Web Service account must have access to the WeatherMap config directory which it does not have.  Correct this issue, and then relaunch the Editor', 'weathermap'));
		}

		bottom_footer();

		break;
}

/**
 * Builds the Cancel/Continue button bar shown on the bulk-action
 * confirmation page. Only the Continue submit button's tooltip differs
 * between actions, so the already-localized title text is supplied by
 * the caller.
 *
 * @param string $continue_title The escaped title/tooltip for the
 *                               Continue submit button.
 *
 * @return string The HTML for the Cancel and Continue buttons.
 */
function weathermap_action_save_buttons($continue_title) {
	return "<button type='button' class='ui-button ui-corner-all ui-widget' id='wm_cancel'>" . __esc('Cancel') . '</button>&nbsp;' .
		"<button type='submit' class='ui-button ui-corner-all ui-widget' title='" . $continue_title . "'>" . __esc('Continue') . '</button>';
}

/**
 * Builds the confirmation table row shared by the simple bulk actions
 * (delete/disable/enable/rebuild), which differ only in their prompt
 * text. The caller supplies the already-localized message.
 *
 * @param string $message The localized confirmation prompt.
 * @param string $list    The <li> markup listing the affected maps.
 *
 * @return string The confirmation table row HTML.
 */
function weathermap_action_confirm_row($message, $list) {
	return "<tr>
				<td class='topBoxAlt'>
					<p>" . $message . "</p>
					<div class='itemlist'><ul>$list</ul></div>
				</td>
			</tr>";
}

/**
 * Handles all bulk-action form submissions for the map/permissions
 * lists: applying per-map user/group permission checkbox changes
 * ('associate_perms'), and (via the shared 'selected_items' bulk-action
 * flow) delete/duplicate/disable/enable/rebuild-now actions on selected
 * maps, rendering a confirmation page on first display and performing
 * the action on confirmed submission. Called from this script's main
 * request-dispatch switch when action=actions.
 *
 * @return void
 *
 * @global array $actions Map of drp_action value => action label, used
 *                        for the bulk-actions confirmation display.
 */
function weathermap_form_actions() {
	global $actions;

	$action = get_nfilter_request_var('drp_action');
	if (!is_scalar($action) || !isset($actions[$action])) {
		http_response_code(400);
		return;
	}

	$save_html = '';

	// if we are to save this form, instead of display it
	if (isset_request_var('associate_perms')) {
		$removed = $added = 0;

		$mapid = get_filter_request_var('mapid');

		foreach ($_POST as $var => $val) {
			if (preg_match('/^chk_([0-9:a-z]+)$/', $var, $matches)) {
				$parts = explode(':', $matches[1]);

				// ================= input validation =================
				input_validate_input_number($parts[0]);
				// ====================================================

				if (get_nfilter_request_var('drp_action') == '1') {
					$added++;

					if ($parts[1] == 'group') {
						db_execute_prepared('REPLACE INTO weathermap_auth
							(userid, mapid)
							VALUES (?, ?)',
							[-(int) $parts[0], $mapid]);
					} else {
						db_execute_prepared('REPLACE INTO weathermap_auth
							(userid, mapid)
							VALUES (?, ?)',
							[$parts[0], $mapid]);
					}
				} else {
					$removed++;

					if ($parts[1] == 'group') {
						db_execute_prepared('DELETE FROM weathermap_auth
							WHERE userid = ? AND mapid = ?',
							[-(int) $parts[0], $mapid]);
					} else {
						db_execute_prepared('DELETE FROM weathermap_auth
							WHERE userid = ? AND mapid = ?',
							[$parts[0], $mapid]);
					}
				}
			}
		}

		header('Location: weathermap-cacti-plugin-mgmt.php?action=perms_edit&header=false&id=' . get_nfilter_request_var('mapid'));
		exit;
	}

	if (isset_request_var('selected_items')) {
		$selected_items = sanitize_unserialize_selected_items(get_nfilter_request_var('selected_items'));

		if ($selected_items != false) {
			if (get_nfilter_request_var('drp_action') === '1') { // delete
				for ($i = 0; ($i < cacti_count($selected_items)); $i++) {
					// ================= input validation =================
					input_validate_input_number($selected_items[$i]);
					// ====================================================

					map_delete($selected_items[$i]);
				}
			} elseif (get_nfilter_request_var('drp_action') === '2') { // duplicate
				for ($i = 0; ($i < cacti_count($selected_items)); $i++) {
					// ================= input validation =================
					input_validate_input_number($selected_items[$i]);
					// ====================================================

					$titlecache = get_nfilter_request_var('title_format');
					$configfile = get_nfilter_request_var('configfile_format');

					map_duplicate($selected_items[$i], $titlecache, $configfile);
				}
			} elseif (get_nfilter_request_var('drp_action') === '3') { // disable
				for ($i = 0; ($i < cacti_count($selected_items)); $i++) {
					// ================= input validation =================
					input_validate_input_number($selected_items[$i]);
					// ====================================================

					map_deactivate($selected_items[$i]);
				}
			} elseif (get_nfilter_request_var('drp_action') === '4') { // enable
				for ($i = 0; ($i < cacti_count($selected_items)); $i++) {
					// ================= input validation =================
					input_validate_input_number($selected_items[$i]);
					// ====================================================

					map_activate($selected_items[$i]);
				}
			} elseif (get_nfilter_request_var('drp_action') === '7') { // run now
				$maps = [];

				if (cacti_sizeof($selected_items)) {
					foreach ($selected_items as $item) {
						// ================= input validation =================
						input_validate_input_number($item);
						// ====================================================

						$maps[] = $item;
					}

					$start = microtime(true);

					if (weathermap_run_maps(__DIR__, true, $maps, false)) {
						$end = microtime(true);

						raise_message('rebuild_selected', __('The %d Selected Maps have been Rebuilt in %0.2f Seconds!', cacti_sizeof($maps), $end - $start, 'weathermap'), MESSAGE_LEVEL_INFO);
					} else {
						raise_message('rebuild_selected', __('Maps are being rendered now. Please try again shortly.', 'weathermap'), MESSAGE_LEVEL_WARN);
					}
				}
			}
		}

		header('Location: weathermap-cacti-plugin-mgmt.php?header=false');

		exit;
	}

	// setup some variables
	$list = '';

	// loop through each of the graphs selected on the previous page and get more info about them
	foreach ($_POST as $var => $val) {
		if (preg_match('/^chk_([0-9]+)$/', $var, $matches)) {
			// ================= input validation =================
			input_validate_input_number($matches[1]);
			// ====================================================

			$list .= '<li>' . html_escape(db_fetch_cell_prepared('SELECT titlecache FROM weathermap_maps WHERE id = ?', [$matches[1]])) . '</li>';
			$array[] = $matches[1];
		}
	}

	top_header();
	wm_mgmt_post_script();

	form_start('weathermap-cacti-plugin-mgmt.php', 'actions');

	html_start_box($actions[$action], '60%', false, 3, 'center', '');

	if (isset($array)) {
		if (get_nfilter_request_var('drp_action') === '1') { // delete
			print weathermap_action_confirm_row(__n('Click \'Continue\' to delete the following Weather Map.', 'Click \'Continue\' to delete following Weather Maps.', cacti_sizeof($array)), $list);

			$save_html = weathermap_action_save_buttons(__esc_n('Delete Weather Map', 'Delete Weather Maps', cacti_sizeof($array)));
		} elseif (get_nfilter_request_var('drp_action') === '2') { // duplicate
			print "<tr>
				<td class='topBoxAlt'>
					<p>" . __n('Click \'Continue\' to duplicate the following Weather Map. You can optionally change the title format for the new Weather Map.', 'Click \'Continue\' to duplicate following Weather Maps. You can optionally change the title format for the new Weather Maps.', cacti_sizeof($array)) . "</p>
					<div class='itemlist'><ul>$list</ul></div>
					<p><strong>" . __('Title Format:') . '</strong><br>';

			form_text_box('title_format', '<map_title> (1)', '', '255', '30', 'text');

			print '</p>';

			print '<p><strong>' . __('Config File Format:') . '</strong><br>';

			form_text_box('configfile_format', '<map_config> (1)', '', '255', '30', 'text');

			print '</p>
				</td>
			</tr>';

			$save_html = weathermap_action_save_buttons(__esc_n('Duplicate Weather Map', 'Duplicate Weather Maps', cacti_sizeof($array)));
		} elseif (get_nfilter_request_var('drp_action') === '3') { // disable
			print weathermap_action_confirm_row(__n('Click \'Continue\' to disable the following Weather Map. You can optionally change the title format for the new Weather Map.', 'Click \'Continue\' to disable following Weather Maps. You can optionally change the title format for the new Weather Maps.', cacti_sizeof($array)), $list);

			$save_html = weathermap_action_save_buttons(__esc_n('Disable Weather Map', 'Disable Weather Maps', cacti_sizeof($array)));
		} elseif (get_nfilter_request_var('drp_action') === '4') { // enable
			print weathermap_action_confirm_row(__n('Click \'Continue\' to enable the following Weather Map. You can optionally change the title format for the new Weather Map.', 'Click \'Continue\' to enable following Weather Maps. You can optionally change the title format for the new Weather Maps.', cacti_sizeof($array)), $list);

			$save_html = weathermap_action_save_buttons(__esc_n('Enable Weather Map', 'Enable Weather Maps', cacti_sizeof($array)));
		} elseif (get_nfilter_request_var('drp_action') === '7') { // run now
			print weathermap_action_confirm_row(__n('Click \'Continue\' to Rebuild the following Weather Map. You can optionally change the title format for the new Weather Map.', 'Click \'Continue\' to Rebuild the following Weather Maps. You can optionally change the title format for the new Weather Maps.', cacti_sizeof($array)), $list);

			$save_html = weathermap_action_save_buttons(__esc_n('Rebuild Weather Map', 'Rebuild Weather Maps', cacti_sizeof($array)));
		}
	} else {
		raise_message(40);
		header('Location: weathermap-cacti-plugin-mgmt.php?header=false');
		exit;
	}

	print "<tr>
        <td class='saveRow'>
            <input type='hidden' name='action' value='actions'>
            <input type='hidden' name='selected_items' value='" . (cacti_sizeof($array) ? serialize($array) : '') . "'>
            <input type='hidden' name='drp_action' value='" . html_escape(get_nfilter_request_var('drp_action')) . "'>
            $save_html
        </td>
    </tr>\n";

	html_end_box();

	form_end();

	print "	<script type='text/javascript' " . plugin_weathermap_csp_nonce() . ">\n" .
		"		$(function() {\n" .
		"			$('#wm_cancel').on('click', function() {\n" .
		"				cactiReturnTo();\n" .
		"			});\n" .
		"		});\n" .
		"	</script>\n";

	bottom_footer();
}

/**
 * Renumbers the sortorder column of all maps, per group, to a
 * consistent 1-based sequence (after a map is deleted, inserted, or
 * moved between groups). Only sequential consistency is guaranteed,
 * not any particular ordering beyond the existing group_id/sortorder.
 * Called after map list/group membership changes.
 *
 * @return void
 */
function map_resort() {
	$list = db_fetch_assoc('SELECT *
		FROM weathermap_maps
		ORDER BY group_id, sortorder');

	$i      = 1;
	$last_g = -1;

	if (cacti_sizeof($list)) {
		foreach ($list as $map) {
			if ($last_g != $map['group_id']) {
				$last_g = $map['group_id'];
				$i      = 1;
			}

			db_execute_prepared('UPDATE weathermap_maps
				SET sortorder = ?
				WHERE id = ?',
				[$i, $map['id']]);

			$i++;
		}
	}
}

/**
 * Renumbers the sortorder column of all map groups to a consistent
 * 1-based sequence (after a group is deleted or inserted). Called
 * after group list changes.
 *
 * @return void
 */
function weathermap_group_resort() {
	$list = db_fetch_assoc('SELECT *
		FROM weathermap_groups
		ORDER BY sortorder');

	$i = 1;

	foreach ($list as $group) {
		db_execute_prepared('UPDATE weathermap_groups
			SET sortorder = ?
			WHERE id = ?',
			[$i, $group['id']]);

		$i++;
	}
}

/**
 * Swaps a map's sort order with its neighbor in the given direction
 * within its group, effectively moving it up or down one position in
 * the map list. Called from the map list's up/down reorder actions.
 *
 * @param int $mapid     The weathermap_maps id to move.
 * @param int $direction The direction to move: -1 (up) or +1 (down).
 *
 * @return void
 */
function map_move($mapid, $direction) {
	$source = db_fetch_row_prepared('SELECT *
		FROM weathermap_maps
		WHERE id = ?',
		[$mapid]);

	if (cacti_sizeof($source)) {
		$oldorder = $source['sortorder'];
		$group    = $source['group_id'];

		$neworder = $oldorder + $direction;

		$target = db_fetch_row_prepared('SELECT *
			FROM weathermap_maps
			WHERE group_id = ?
			AND sortorder = ?',
			[$group, $neworder]);

		if (cacti_sizeof($target)) {
			$otherid = $target['id'];

			// move $mapid in direction $direction
			db_execute_prepared('UPDATE weathermap_maps
				SET sortorder = ?
				WHERE id = ?',
				[$neworder, $mapid]);

			// then find the other one with the same sortorder and move that in the opposite direction
			db_execute_prepared('UPDATE weathermap_maps
				SET sortorder = ?
				WHERE id = ?',
				[$oldorder, $otherid]);
		}
	}
}

/**
 * Swaps a group's sort order with its neighbor in the given direction,
 * effectively moving it up or down one position in the group list.
 * Called from the group list's up/down reorder actions.
 *
 * @param int $id        The weathermap_groups id to move.
 * @param int $direction The direction to move: -1 (up) or +1 (down).
 *
 * @return void
 */
function weathermap_group_move($id, $direction) {
	$source = db_fetch_row_prepared('SELECT *
		FROM weathermap_groups
		WHERE id = ?',
		[$id]);

	if (cacti_sizeof($source)) {
		$oldorder = $source['sortorder'];

		$neworder = $oldorder + $direction;

		$target = db_fetch_row_prepared('SELECT *
			FROM weathermap_groups
			WHERE sortorder = ?',
			[$neworder]);

		if (cacti_sizeof($target)) {
			$otherid = $target['id'];

			// move $mapid in direction $direction
			db_execute_prepared('UPDATE weathermap_groups SET sortorder = ? WHERE id = ?', [$neworder, $id]);

			// then find the other one with the same sortorder and move that in the opposite direction
			db_execute_prepared('UPDATE weathermap_groups SET sortorder = ? WHERE id = ?', [$oldorder, $otherid]);
		}
	}
}

/**
 * Renders the main map list's filter box (row-count selector and text
 * filter input), showing the last poller run's stats in the box title.
 * Called from maplist() before rendering the map table.
 *
 * @return void
 *
 * @global array $item_rows Cacti's standard row-count option list, used
 *                         to populate the rows-per-page dropdown.
 */
function wm_filter() {
	global $item_rows;

	$last_stats = read_config_option('weathermap_last_stats', true);

	html_start_box(__esc('Weather Maps [ Run Details: %s ]', $last_stats, 'weathermap'), '100%', false, 3, 'center', 'weathermap-cacti-plugin-mgmt.php?action=addmap_picker');
	?>
	<tr class='even'>
		<td>
			<form id='form_wm' action='weathermap-cacti-plugin-mgmt.php'>
			<table class='filterTable'>
				<tr>
					<td>
						<?php print __('Search', 'weathermap'); ?>
					</td>
					<td>
						<input type='text' class='ui-state-default ui-corner-all' id='filter' size='25' value='<?php print html_escape_request_var('filter'); ?>'>
					</td>
					<td>
						<?php print __('Maps', 'weathermap'); ?>
					</td>
					<td>
						<select id='rows'>
							<option value='-1'<?php print (get_request_var('rows') == '-1' ? ' selected>' : '>') . __('Default', 'weathermap'); ?></option>
							<?php
							if (cacti_sizeof($item_rows)) {
								foreach ($item_rows as $key => $value) {
									print "<option value='" . $key . "'" . (get_request_var('rows') == $key ? ' selected' : '') . '>' . $value . '</option>';
								}
							}
	?>
						</select>
					</td>
					<td>
						<span>
							<button type='submit' class='ui-button ui-corner-all ui-widget' id='refresh1'><?php print __esc_x('Button: use filter settings', 'Go', 'weathermap'); ?></button>
							<button type='button' class='ui-button ui-corner-all ui-widget' id='clear1'><?php print __esc_x('Button: reset filter settings', 'Clear', 'weathermap'); ?></button>
							<button type='button' id='wm_group_settings'><?php print __esc('Group Settings', 'weathermap'); ?></button>
							<button type='button' id='wm_map_settings' title='<?php print __esc('Cacti Weathermap Map Settings', 'weathermap'); ?>'><?php print __esc('Map Settings', 'weathermap'); ?></button>
							<button type='button' id='wm_settings' title='<?php print __esc('Cacti Weathermap Settings', 'weathermap'); ?>'><?php print __esc('Settings', 'weathermap'); ?></button>
							<button type='button' id='wm_rebuild' title='<?php print __esc('Rebuild all maps now in background', 'weathermap'); ?>'><?php print __esc('Rebuild All', 'weathermap'); ?></button>
							<a id='wm_docs' class='ui-button ui-corner-all ui-widget' href='docs/index.html' target='_blank' rel='noopener' title='<?php print __esc('Local Documentation', 'weathermap'); ?>'><?php print __esc('Docs', 'weathermap'); ?></a>
						</span>
					</td>
				</tr>
			</table>
			</form>
			<script type='text/javascript' <?php print plugin_weathermap_csp_nonce(); ?>>

			function applyFilter() {
				strURL  = 'weathermap-cacti-plugin-mgmt.php?header=false';
				strURL += '&filter='+$('#filter').val();
				strURL += '&rows='+$('#rows').val();
				loadPageNoHeader(strURL);
			}

			function clearFilter() {
				strURL = 'weathermap-cacti-plugin-mgmt.php?clear=1&header=false';
				loadPageNoHeader(strURL);
			}

			$(function() {
				$('#refresh1').on('click', function(event) {
					event.preventDefault();
					applyFilter();
				});

				$('#clear1').on('click', function() {
					clearFilter();
				});

				$('#rows').on('change', function() {
					applyFilter();
				});

				$('#form_wm').on('submit', function(event) {
					event.preventDefault();
					applyFilter();
				});

				$('#wm_group_settings').on('click', function() {
					loadPageNoHeader(urlPath + 'plugins/weathermap/weathermap-cacti-plugin-mgmt.php?action=groupadmin&header=false');
				});

				$('#wm_map_settings').on('click', function() {
					loadPageNoHeader(urlPath + 'plugins/weathermap/weathermap-cacti-plugin-mgmt.php?action=map_settings&id=0&header=false');
				});

				$('#wm_rebuild').on('click', function() {
					loadPageUsingPost(urlPath + 'plugins/weathermap/weathermap-cacti-plugin-mgmt.php', {action: 'rebuildnow', header: 'false', __csrf_magic: csrfMagicToken});
				});

				$('#wm_settings').on('click', function() {
					window.location.assign(urlPath + 'settings.php?tab=wmap');
				});
			});

			</script>
		</td>
	</tr>
	<?php

	html_end_box();
}

/**
 * Fetches the paginated/filtered list of maps (with their group names)
 * matching the current text filter, and the total matching count for
 * pagination. Called from maplist() to populate the map list table.
 *
 * @param int $total_rows Reference, populated with the total number of
 *                        matching maps (ignoring pagination).
 * @param int $rows       The number of rows per page to return.
 *
 * @return array The matching weathermap_maps rows (with 'groupname')
 *              for the current page.
 */
function get_map_records(&$total_rows, &$rows) {
	// form the 'where' clause for our main sql query
	if (get_request_var('filter') != '') {
		$sql_where = 'WHERE (wm.titlecache LIKE ' . db_qstr('%' . get_request_var('filter') . '%') . ' OR ' .
			'wm.configfile LIKE ' . db_qstr('%' . get_request_var('filter') . '%') . ')';
	} else {
		$sql_where = '';
	}

	$total_rows = db_fetch_cell("SELECT COUNT(*)
		FROM weathermap_maps AS wm
		INNER JOIN weathermap_groups AS wmg
		ON wm.group_id = wmg.id
		$sql_where");

	$sql_order = 'ORDER BY group_id, sortorder';
	$sql_limit = ' LIMIT ' . ($rows * (get_request_var('page') - 1)) . ',' . $rows;

	return db_fetch_assoc("SELECT wm.*, wmg.name AS groupname
		FROM weathermap_maps AS wm
		INNER JOIN weathermap_groups AS wmg
		ON wm.group_id = wmg.id
		$sql_where
		$sql_order
		$sql_limit");
}

/**
 * Renders the main map management list page: last poller run stats, the
 * filter box, a sortable/paginated table of maps grouped by group with
 * reorder/activate/deactivate/duplicate/permissions/edit links, and the
 * bulk-actions dropdown. Called from this script's main
 * request-dispatch switch as the default view.
 *
 * @return void
 *
 * @global array $actions Map of drp_action value => action label, used
 *                        for the bulk-actions dropdown.
 */
function maplist() {
	global $actions;

	$last_started     = read_config_option('weathermap_last_started_file', true);
	$last_finished    = read_config_option('weathermap_last_finished_file', true);
	$last_start_time  = intval(read_config_option('weathermap_last_start_time', true));
	$last_finish_time = intval(read_config_option('weathermap_last_finish_time', true));
	$poller_interval  = intval(read_config_option('poller_interval'));
	$boost_enabled    = read_config_option('boost_rrd_update_enable');

	$has_global_poller_output = false;

	if ($boost_enabled == 'on') {
		$result = db_fetch_row("SELECT optvalue
			FROM weathermap_settings
			WHERE optname = 'rrd_use_poller_output'
			AND mapid = 0");

		if (isset($result['optvalue'])) {
			$has_global_poller_output = $result['optvalue'];
		} else {
			$has_global_poller_output = false;
		}

		if (!$has_global_poller_output) {
			print '<div align="center" class="wm_warning"><p>';

			print __('You are using the Boost plugin to update RRD files. Because this delays data being written to the files, it causes issues with Weathermap updates. You can resolve this by using Weathermap\'s \'poller_output\' support, which grabs data directly from the poller. %s You can enable that globally by clicking here %s', '<a class="wmPostAction" href="?action=enable_poller_output">', '</a>', 'weathermap');

			print '</p></div>';
		}
	}

	print weathermap_poller_warning_html($last_started, $last_finished, $last_start_time, $last_finish_time, $poller_interval);

	// ================= input validation and session storage =================
	$filters = [
		'rows' => [
			'filter'  => FILTER_VALIDATE_INT,
			'pageset' => true,
			'default' => '-1'
		],
		'page' => [
			'filter'  => FILTER_VALIDATE_INT,
			'default' => '1'
		],
		'filter' => [
			'filter'  => FILTER_DEFAULT,
			'pageset' => true,
			'default' => ''
		],
		'sort_column' => [
			'filter'  => FILTER_CALLBACK,
			'default' => 'name',
			'options' => ['options' => 'sanitize_search_string']
		],
		'sort_direction' => [
			'filter'  => FILTER_CALLBACK,
			'default' => 'ASC',
			'options' => ['options' => 'sanitize_search_string']
		]
	];

	validate_store_request_vars($filters, 'sess_wmm');
	// ================= input validation =================

	wm_filter();

	$total_rows = 0;

	if (get_request_var('rows') == '-1') {
		$rows = read_config_option('num_rows_table');
	} else {
		$rows = get_request_var('rows');
	}

	$maps = get_map_records($total_rows, $rows);

	$nav = html_nav_bar('weathermap-cacti-plugin-mgmt.php?filter=' . get_request_var('filter'), MAX_DISPLAY_PAGES, (int) get_request_var('page'), (int) $rows, (int) $total_rows, 5, __('Maps'), 'page', 'main');

	form_start('weathermap-cacti-plugin-mgmt.php', 'chk');

	print $nav;

	html_start_box('', '100%', false, 3, 'center', '');

	$display_text = [
		[
			'display' => __('Title', 'weathermap'),
		],
		[
			'display' => __('Config File', 'weathermap'),
		],
		[
			'display' => __('ID', 'weathermap'),
			'align'   => 'center',
		],
		[
			'display' => __('Group', 'weathermap'),
		],
		[
			'display' => __('Enabled', 'weathermap'),
		],
		[
			'display' => __('Settings', 'weathermap'),
		],
		[
			'display' => __('Sort Order', 'weathermap'),
			'align'   => 'center',
		],
		[
			'display' => __('Order', 'weathermap'),
			'align'   => 'center',
		],
		[
			'display' => __('Accessible By', 'weathermap'),
		],
		[
			'display' => __('Last Duration', 'weathermap'),
			'align'   => 'right'
		],
		[
			'display' => __('Last Runtime', 'weathermap'),
			'align'   => 'right'
		]
	];

	html_header_checkbox($display_text, false);

	$query = db_fetch_assoc("SELECT id, username
		FROM user_auth
		WHERE enabled = 'on'");

	$users[0] = __('Anyone', 'weathermap');

	foreach ($query as $user) {
		$users[$user['id']] = $user['username'];
	}

	$had_warnings = 0;

	if (is_array($maps)) {
		foreach ($maps as $map) {
			form_alternate_row('line' . $map['id']);

			$output = '<a class="mapLink wm-edit-map" title="' . __esc('Click to start editor with this file', 'weathermap') . '"
				href="' . html_escape('weathermap-cacti-plugin-editor.php?header=false&action=nothing&return_to=manage&mapname=' . rawurlencode($map['configfile'])) . '">' .
				html_escape($map['titlecache']) . '
			</a>';

			if ($map['warncount'] > 0) {
				$had_warnings++;

				$output .= '<a class="pic linkEditMain" title="' . __esc('Check cacti.log for this Map', 'weathermap') . '"
					href="' . html_escape('../../clog_user.php?tail_lines=500&message_type=2&action=view_logfile&filter=' . $map['configfile']) . '">
					<i class="deviceRecovering fa fa-exclamation-triangle"></i>
				</a>';
			}

			form_selectable_cell($output, $map['id']);
			form_selectable_cell(html_escape($map['configfile']), $map['id']);
			form_selectable_cell($map['id'], $map['id'], '', 'center');

			form_selectable_cell('<a class="pic linkEditMain" title="' . __esc('Click to change group', 'weathermap') . '"
					href="' . html_escape('weathermap-cacti-plugin-mgmt.php?action=chgroup&id=' . $map['id']) . '">' .
					html_escape($map['groupname']) .
				'</a>', $map['id']);

			if ($map['active'] == 'on') {
				$url = '<a class="pic deviceUp wmPostAction" title="' . __esc('Click to Deactivate', 'weathermap') . '"
                        href="' . html_escape('weathermap-cacti-plugin-mgmt.php?action=deactivate_map&id=' . $map['id']) . '">' .
						__('Yes', 'weathermap') . '
                    </a>';

				form_selectable_cell($url, $map['id'], '', 'wm_enabled');
			} else {
				$url = '<a class="pic deviceDown wmPostAction" title="' . __esc('Click to Activate', 'weathermap') . '"
						href="' . html_escape('weathermap-cacti-plugin-mgmt.php?action=activate_map&id=' . $map['id']) . '">' .
						__('No', 'weathermap') . '
					</a>';

				form_selectable_cell($url, $map['id'], '', 'wm_disabled');
			}

			$url = '<a class="pic linkEditMain" href="' . html_escape('weathermap-cacti-plugin-mgmt.php?action=map_settings&id=' . $map['id']) . '">';

			$setting_count = db_fetch_cell_prepared('SELECT COUNT(*)
				FROM weathermap_settings
				WHERE mapid = ?',
				[$map['id']]);

			if ($setting_count > 0) {
				$url .= __('%d Specials', $setting_count, 'weathermap');
			} else {
				$url .= __('Standard', 'weathermap');
			}

			$url .= '</a>';

			form_selectable_cell($url, $map['id']);

			$url  = '<a class="pic wmPostAction" title="' . __esc('Move Map Up', 'weathermap') . '"
				href="' . html_escape('weathermap-cacti-plugin-mgmt.php?action=move_map_up&id=' . $map['id']) . '">
				<i class="fa fa-caret-up moveArrow"></i>
			</a>';

			$url .= '<a class="pic wmPostAction" title="' . __esc('Move Map Down', 'weathermap') . '"
				href="' . html_escape('weathermap-cacti-plugin-mgmt.php?action=move_map_down&id=' . $map['id']) . '">
				<i class="fa fa-caret-down moveArrow"></i>
			</a>';

			form_selectable_cell($url, $map['id'], '', 'center');

			form_selectable_cell($map['sortorder'], $map['id'], '', 'center');

			$ulist = db_fetch_row_prepared('SELECT
				SUM(CASE WHEN userid = 0 THEN 1 ELSE NULL END) AS `special`,
				SUM(CASE WHEN userid > 0 THEN 1 ELSE NULL END) AS `users`,
				SUM(CASE WHEN userid < 0 THEN 1 ELSE NULL END) AS `groups`
				FROM weathermap_auth
				WHERE mapid = ?
				HAVING `special` > 0 OR `users` > 0 OR `groups` > 0',
				[$map['id']]);

			$url = '<a class="pic linkEditMain" title="' . __esc('Click to edit permissions', 'weathermap') . '"
				href="' . html_escape('weathermap-cacti-plugin-mgmt.php?action=perms_edit&id=' . $map['id'] . '&header=false') . '">';

			if (cacti_sizeof($ulist) == 0) {
				$url .= __('No Users', 'weathermap');
			} else {
				$found = false;

				if ($ulist['special'] > 0) {
					$found = true;
					$url .= __('All Users', 'weathermap');
				}

				if ($ulist['groups'] > 0) {
					$url .= ($found ? ', ' : '') . ($ulist['groups'] == 1 ? __('1 Group', 'weathermap') : __('%d Groups', $ulist['groups'], 'weathermap'));
					$found = true;
				}

				if ($ulist['users'] > 0) {
					$url .= ($found ? ', ' : '') . ($ulist['users'] == 1 ? __('1 User', 'weathermap') : __('%d Users', $ulist['users'], 'weathermap'));
				}
			}

			$url .= '</a>';

			form_selectable_cell($url, $map['id']);

			form_selectable_cell(round($map['duration'], 2), $map['id'], '', 'right');
			form_selectable_cell(date('m-d H:i:s', $map['last_runtime']), $map['id'], '', 'right');

			form_checkbox_cell($map['titlecache'], $map['id']);

			form_end_row();
		}
	}

	if (!cacti_sizeof($maps)) {
		print '<tr><td><em>' . __esc('No Weathermaps Found', 'weathermap') . '</em></td></tr>';
	}

	html_end_box();

	draw_actions_dropdown($actions);

	form_end();

	$showversionbox = read_config_option('weathermap_showversion');
	if ($showversionbox == 'on') {
		weathermap_footer_links();
	}

	?>
	<script type='text/javascript' <?php print plugin_weathermap_csp_nonce(); ?>>
	$(function() {
		$('.mapLink').off('click').on('click', function(event) {
			event.preventDefault();
			event.stopPropagation();
			document.location = $(this).attr('href');
		});
	});
	</script>
	<?php
}

/**
 * Rebuilds the weathermap_config_cache table (creating it if needed)
 * from scratch by scanning the configs directory for '.conf' files,
 * recording each file's size/timestamps/title and matching it to an
 * existing weathermap_maps row where possible. Called from
 * addmap_picker() before listing available config files to add as new
 * maps.
 *
 * @return void This function redirects and calls exit() if the configs
 *             directory is missing.
 *
 * @global string $weathermap_confdir The configured path to the
 *                                    weathermap configs directory.
 */
function create_prime_mapcache() {
	global $weathermap_confdir;

	require_once __DIR__ . '/lib/editor.config-delete.php';

	// Create the map cache if it does not already exist
	db_execute('CREATE TABLE IF NOT EXISTS weathermap_config_cache (
		map_id INT UNSIGNED NOT NULL default "0",
		filename VARCHAR(255) NOT NULL default "",
		realfile VARCHAR(255) NOT NULL default "",
		filesize INT UNSIGNED NOT NULL default "0",
		title VARCHAR(128) NOT NULL default "",
		status VARCHAR(10) NOT NULL default "",
		create_time timestamp NOT NULL default CURRENT_TIMESTAMP(),
		modify_time timestamp NOT NULL default CURRENT_TIMESTAMP(),
		present tinyint NOT NULL default "1",
		PRIMARY KEY (filename))
		ENGINE=InnoDB
		ROW_FORMAT=Dynamic
		COMMENT="Holds a cache of map files"');

	db_execute('TRUNCATE TABLE weathermap_config_cache');

	$loaded = [];

	// find out what maps are already in the database, so we can skip those
	$maps = db_fetch_assoc('SELECT * FROM weathermap_maps');

	if (is_array($maps)) {
		foreach ($maps as $map) {
			$registered = $map['configfile'];
			$resolved = realpath(wm_config_registered_path($weathermap_confdir, $registered));
			$loaded[$map['id']] = $resolved !== false && dirname($resolved) === realpath($weathermap_confdir) ? basename($resolved) : $registered;
		}
	}

	if (is_dir($weathermap_confdir)) {
		foreach (glob("$weathermap_confdir/*.conf") ?: [] as $file) {
			$save = [];

			$file             = basename($file);
			$save['filename'] = $file;
			$save['realfile'] = $weathermap_confdir . '/' . $file;
			$save['map_id']   = array_search($file, $loaded, true);
			$save['title']    = wmap_get_title($save['realfile']);
			$save['present']  = 1;

			$stats = stat($save['realfile']);

			if (is_array($stats) && cacti_sizeof($stats)) {
				$save['create_time'] = date('Y-m-d H:i:s', $stats['ctime']);
				$save['modify_time'] = date('Y-m-d H:i:s', $stats['mtime']);
				$save['filesize']    = $stats['size'];
			} else {
				$save['create_time'] = '0000-00-00';
				$save['modify_time'] = '0000-00-00';
				$save['filesize']    = 0;
			}

			sql_save($save, 'weathermap_config_cache');
		}

		db_execute('DELETE FROM weathermap_config_cache WHERE present = 0');
	} else {
		raise_message('directory_missing',  __('There is no directory named %s.  You must create it, and set it to be readable by the webserver. If you want to upload configuration files from inside Cacti, then it must be <i>writable</i> by the webserver too.', $weathermap_confdir, 'weathermap'), MESSAGE_LEVEL_ERROR);

		header('Location: weathermap-cacti-plugin-mgmt.php');
		exit;
	}
}

/**
 * Renders the 'add map' picker's filter box (row-count selector and
 * text filter input) for browsing existing config files not yet added
 * as maps. Called from addmap_picker() before rendering the config
 * file list table.
 *
 * @return void
 *
 * @global array $item_rows Cacti's standard row-count option list, used
 *                         to populate the rows-per-page dropdown.
 */
function addmap_filter() {
	global $item_rows;

	html_start_box(__('Existing Configuration Files', 'weathermap'), '100%', false, 3, 'center', '');

	?>
	<tr class='even'>
		<td>
			<form id='form_maps' action='weathermap-cacti-plugin-mgmt.php'>
			<table class='filterTable'>
				<tr>
					<td>
						<?php print __('Search', 'weathermap'); ?>
					</td>
					<td>
						<input type='text' class='ui-state-default ui-corner-all' id='filter' name='filter' size='25' value='<?php print html_escape_request_var('filter'); ?>'>
					</td>
					<td>
						<?php print __('Num Files', 'weathermap'); ?>
					</td>
					<td>
						<select id='rows' name='rows'>
							<option value='-1'<?php print (get_request_var('rows') == '-1' ? ' selected>' : '>') . __('Default', 'weathermap'); ?></option>
							<?php
							if (cacti_sizeof($item_rows)) {
								foreach ($item_rows as $key => $value) {
									print "<option value='$key'" . (get_request_var('rows') == $key ? ' selected' : '') . '>' . html_escape($value) . '</option>';
								}
							}
	?>
						</select>
					</td>
					<td>
						<span>
							<input type='checkbox' id='has_maps' <?php print(get_request_var('has_maps') == 'true' ? 'checked' : ''); ?>>
							<label for='has_maps'><?php print __('Has Maps', 'weathermap'); ?></label>
						</span>
					</td>
					<td>
						<span>
							<button type='submit' class='ui-button ui-corner-all ui-widget' id='refresh2' title='<?php print __esc('Set/Refresh Filters', 'weathermap'); ?>'><?php print __esc('Go', 'weathermap'); ?></button>
							<button type='button' class='ui-button ui-corner-all ui-widget' id='clear2' title='<?php print __esc('Clear Filters', 'weathermap'); ?>'><?php print __esc('Clear', 'weathermap'); ?></button>
						</span>
					</td>
				</tr>
			</table>
			</form>
		</td>
	</tr>
	<?php

	html_end_box();

	html_start_box(__('Create Options', 'weathermap'), '100%', false, 3, 'center', '');

	?>
	<tr class='even'>
		<td>
			<form id='form_newmap'>
				<table class='filterTable'>
					<tr>
						<td>
							<?php print __('New Map', 'weathermap'); ?>
						</td>
						<td>
							<input id='newfile' class='ui-state-default ui-corner-all' name='newfile' type='text' size='25' value='' placeholder='<?php print __('Name including .conf', 'weathermap'); ?>'>
						</td>
						<td><label for='newtitle'><?php print __esc('Map Title', 'weathermap'); ?></label></td>
						<td><input id='newtitle' class='ui-state-default ui-corner-all' name='newtitle' type='text' size='25' value='' placeholder='<?php print __esc('Optional map title', 'weathermap'); ?>'></td>
						<td>
							<?php print __('Source Map', 'weathermap'); ?>
						</td>
						<td>
							<select id='srcmap' name='srcmap'>
								<option value='-1'><?php print __('Empty File', 'weathermap'); ?></option>
								<?php
								$maps = db_fetch_assoc('SELECT configfile
									FROM weathermap_maps
									ORDER BY configfile');

								if (cacti_sizeof($maps)) {
									foreach ($maps as $map) {
										print "<option value='" . html_escape($map['configfile']) . "'>" . html_escape($map['configfile']) . '</option>';
									}
								}
								?>
							</select>
						</td>
						<td>
							<button type='submit'><?php print __('Create', 'weathermap'); ?></button>
						</td>
					</tr>
				</table>
			</form>
			<script type='text/javascript' <?php print plugin_weathermap_csp_nonce(); ?>>
			function applyFilter() {
				var strURL  = 'weathermap-cacti-plugin-mgmt.php?action=addmap_picker&header=false';

				strURL += '&filter='+$('#filter').val();
				strURL += '&rows='+$('#rows').val();
				strURL += '&has_maps='+$('#has_maps').is(':checked');
				loadPageNoHeader(strURL);
			}

			function clearFilter() {
				var strURL = 'weathermap-cacti-plugin-mgmt.php?action=addmap_picker&clear=1&header=false';
				loadPageNoHeader(strURL);
			}

			$(function() {
				$('#refresh2').on('click', function(event) {
					event.preventDefault();
					applyFilter();
				});

				$('#has_maps').on('click', function() {
					applyFilter();
				});

				$('#clear2').on('click', function() {
					clearFilter();
				});

				$('#rows').on('change', function() {
					applyFilter();
				});

				$('#form_maps').on('submit', function(event) {
					event.preventDefault();
					applyFilter();
				});

				$('#form_newmap').on('submit', function(event) {
					event.preventDefault();

					var strURL = 'weathermap-cacti-plugin-mgmt.php?action=newmap';
					var json   = {
						__csrf_magic: csrfMagicToken,
						newfile: $('#newfile').val(),
						newtitle: $('#newtitle').val(),
						srcmap: $('#srcmap').val()
					};

					loadPageUsingPost(strURL, json);
				});
			});
			</script>
		</td>
	</tr>
	<?php

	html_end_box();
}

/**
 * Renders the 'Add Map' picker page: rebuilds the config file cache,
 * validates/stores this view's filter request variables, renders the
 * filter box, then displays a sortable/paginated table of discovered
 * config files (optionally including ones already added as maps) with
 * a preview/add action for each. Called from this script's main
 * request-dispatch switch when action=addmap_picker.
 *
 * @param bool $show_all Whether to include config files already
 *                       associated with an existing map.
 *
 * @return void
 *
 * @global string $weathermap_confdir The configured path to the
 *                                    weathermap configs directory.
 * @global array  $item_rows          Cacti's standard row-count option
 *                                    list, used to populate the rows
 *                                    dropdown.
 */
function addmap_picker($show_all = false) {
	global $weathermap_confdir, $item_rows;

	// ================= input validation and session storage =================
	$filters = [
		'rows' => [
			'filter'  => FILTER_VALIDATE_INT,
			'pageset' => true,
			'default' => '-1'
		],
		'page' => [
			'filter'  => FILTER_VALIDATE_INT,
			'default' => '1'
		],
		'filter' => [
			'filter'  => FILTER_DEFAULT,
			'pageset' => true,
			'default' => ''
		],
		'sort_column' => [
			'filter'  => FILTER_CALLBACK,
			'default' => 'filename',
			'options' => ['options' => 'sanitize_search_string']
		],
		'sort_direction' => [
			'filter'  => FILTER_CALLBACK,
			'default' => 'ASC',
			'options' => ['options' => 'sanitize_search_string']
		],
		'has_maps' => [
			'filter'  => FILTER_VALIDATE_REGEXP,
			'options' => ['options' => ['regexp' => '(true|false)']],
			'pageset' => true,
			'default' => read_config_option('default_has') == 'on' ? 'true' : 'false'
		]
	];

	validate_store_request_vars($filters, 'sess_mapcache');
	// ================= input validation =================

	if (get_request_var('rows') == '-1') {
		$rows = read_config_option('num_rows_table');
	} else {
		$rows = get_request_var('rows');
	}

	addmap_filter();

	// Update the map cache table
	create_prime_mapcache();

	$sql_where  = '';
	$sql_params = [];
	$sql_order  = get_order_string();
	$sql_limit  = ' LIMIT ' . ($rows * (get_request_var('page') - 1)) . ',' . $rows;

	if (get_request_var('filter') != '') {
		$sql_where    = ($sql_where != '' ? ' AND ' : 'WHERE ') . 'wmc.title LIKE ? OR wmc.filename LIKE ?';
		$sql_params[] = '%' . get_request_var('filter') . '%';
		$sql_params[] = '%' . get_request_var('filter') . '%';
	}

	if (get_request_var('has_maps') == 'true') {
		$sql_where = ($sql_where != '' ? ' AND ' : 'WHERE ') . 'wmc.map_id > 0';
	}

	$maps = db_fetch_assoc_prepared("SELECT wmc.*
		FROM weathermap_config_cache AS wmc
		LEFT JOIN weathermap_maps AS wm
		ON wm.id = wmc.map_id
		$sql_where
		$sql_order
		$sql_limit", $sql_params);

	$total_rows = db_fetch_cell_prepared("SELECT COUNT(*)
		FROM weathermap_config_cache AS wmc
		LEFT JOIN weathermap_maps AS wm
		ON wm.id = wmc.map_id
		$sql_where", $sql_params);

	$display_text = [
		'nosort' => [
			'display' => __('Actions', 'weathermap'),
		],
		'title' => [
			'display' => __('Title', 'weathermap'),
			'sort'    => 'ASC'
		],
		'filename' => [
			'display' => __('Config File', 'weathermap'),
			'sort'    => 'ASC'
		],
		'create_time' => [
			'display' => __('Create Date', 'weathermap'),
			'sort'    => 'DESC',
			'align'   => 'right'
		],
		'modify_time' => [
			'display' => __('Last Modified', 'weathermap'),
			'sort'    => 'DESC',
			'align'   => 'right'
		],
		'filesize' => [
			'display' => __('Size', 'weathermap'),
			'sort'    => 'DESC',
			'align'   => 'right'
		]
	];

	$nav = html_nav_bar('weathermap-cacti-plugin-mgmt.php?action=addmap_picker&filter=' . get_request_var('filter'), MAX_DISPLAY_PAGES, (int) get_request_var('page'), (int) $rows, (int) $total_rows, 5, __('Config Files'), 'page', 'main');

	print $nav;

	html_start_box('', '100%', false, 3, 'center', '');

	html_header_sort($display_text, get_request_var('sort_column'), get_request_var('sort_direction'), 1);

	if (cacti_sizeof($maps)) {
		$i = 0;

		foreach ($maps as $map) {
			form_alternate_row();

			$action = '';

			if ($map['map_id'] == 0) {
				$file   = basename($map['filename']);
				$url    = html_escape('weathermap-cacti-plugin-mgmt.php?action=addmap&file=' . rawurlencode($file));
				$tip    = __esc('Add the configuration file %s to Weathermap', $file, 'weathermap');
				$value  = '<i class="fa fa-plus"></i>';
				$action = "<a class='pic deviceUp wmPostAction' href='$url' title='$tip'>$value</a>";
			} else {
				$file    = basename($map['filename']);
				$newfile = map_get_next_name($file);

				$url = html_escape('weathermap-cacti-plugin-mgmt.php?' .
					'action=dupmap' .
					'&mapid=' . (int) $map['map_id'] .
					'&file=' . rawurlencode($file) .
					'&title=' . rawurlencode($map['title'] . __(' Copy', 'weathermap')));

				$tip    = __esc('Duplicate the configuration file %s and add to Weathermap as %s', $file, $newfile, 'weathermap');
				$value  = '<i class="fa fa-copy"></i>';
				$action = "<a class='pic deviceRecovering wmPostAction' href='$url' title='$tip'>$value</a>";
			}

			$tip   = __esc('View the configuration file %s in a new window', $file, 'weathermap');
			$url   = html_escape('weathermap-cacti-plugin-mgmt.php?action=viewconfig&file=' . rawurlencode($file));
			$value = '<i class="fa fa-binoculars"></i>';

			$action .= "<a target='_new' href='$url' title='$tip'>$value</a>";


			if ($map['map_id'] == 0) {
				require_once __DIR__ . '/lib/editor.config-delete.php';
				$action .= wm_config_delete_button(basename($map['filename']));
			}

			form_selectable_cell($action, $i, '1%');

			if ($map['map_id'] > 0) {
				$file = $map['filename'] . ' [ ' . __('NOTE: Already in use. Click duplicate to create a new file.', 'weathermap') . ' ]';
			} else {
				$file = $map['filename'];
			}

			form_selectable_cell(filter_value($map['title'], get_request_var('filter')), $i);

			form_selectable_cell(filter_value($file, get_request_var('filter')), $i);

			form_selectable_cell($map['create_time'], $i, '', 'right');

			form_selectable_cell($map['modify_time'], $i, '', 'right');

			form_selectable_cell(number_format_i18n($map['filesize']), $i, '', 'right');

			form_end_row();
		}
	} else {
		print '<tr><td>' . __esc('No files were found in the configs directory.', 'weathermap') . '</td></tr>';
	}

	html_end_box();
	require_once __DIR__ . '/lib/editor.config-delete.php';
	wm_config_delete_script();

	if (cacti_sizeof($maps)) {
		print $nav;
	}
}

/**
 * Renders a raw text preview of a discovered config file's contents,
 * after verifying it actually resolves inside the configs directory
 * (guarding against path traversal). Called from this script's main
 * request-dispatch switch when action=preview_config.
 *
 * @param string $file The config filename (relative to the configs
 *                     directory) to preview.
 *
 * @return void This function redirects and calls exit() if the path is
 *             invalid/missing.
 *
 * @global string $weathermap_confdir The configured path to the
 *                                    weathermap configs directory.
 */
function preview_config($file) {
	global $weathermap_confdir;

	chdir($weathermap_confdir);

	$path_parts = pathinfo($file);
	$file_dir   = realpath($path_parts['dirname'] ?? '');

	if ($file_dir != $weathermap_confdir) {
		raise_message('path_mismatch', __esc('The path %s is not in the config directory.', $file, 'weathermap'), MESSAGE_LEVEL_ERROR);

		header('Location: weathermap-cacti-plugin-mgmt.php?action=addmap_picker');
		exit;
	} else {
		html_start_box(__esc('Preview of %s', $file, 'weathermap'), '100%', false, 3, 'center', '');

		print '<tr><td class="textArea">';
		print '<pre>';

		$realfile = $weathermap_confdir . '/' . $file;

		if (is_file($realfile)) {
			$fd = fopen($realfile, 'r');
			assert($fd !== false);

			while (!feof($fd)) {
				$buffer = fgets($fd, 4096);
				print html_escape($buffer);
			}

			fclose($fd);
		} else {
			raise_message('path_missing', __esc('The path %s does not appear to exist in the config directory', $file, 'weathermap'), MESSAGE_LEVEL_ERROR);
			header('Location: weathermap-cacti-plugin-mgmt.php?action=addmap_picker');
			exit;
		}

		print '</pre>';
		print '</td></tr>';

		html_end_box();
	}
}

/**
 * Registers a discovered config file as a new weathermap_maps entry
 * (extracting its title, granting the current user access, generating
 * a unique file hash, and re-sorting the map list), after verifying it
 * actually resolves inside the configs directory (guarding against
 * path traversal). Called from this script's main request-dispatch
 * switch when action=add_config.
 *
 * @param string $file The config filename (relative to the configs
 *                     directory) to add as a new map.
 *
 * @return void
 *
 * @global string $weathermap_confdir The configured path to the
 *                                    weathermap configs directory.
 */
function add_config($file) {
	global $weathermap_confdir;

	chdir($weathermap_confdir);

	$path_parts = pathinfo($file);
	$file_dir   = realpath($path_parts['dirname'] ?? '');

	if ($file_dir != $weathermap_confdir) {
		// someone is trying to read arbitrary files?
		// print "$file_dir != $weathermap_confdir";
		print '<h3>' . __('Path mismatch', 'weathermap') . '</h3>';
	} else {
		require_once __DIR__ . '/lib/editor.config-delete.php';
		require_once __DIR__ . '/lib/WeatherMap.config.php';
		$directory_lock = \WeathermapConfig\acquire($weathermap_confdir, false);
		if (!$directory_lock && (is_writable($weathermap_confdir) || file_exists($weathermap_confdir . '/.weathermap-config.lock'))) {
			raise_message('path_missing', __esc('The configuration file is unavailable. Please retry.', 'weathermap'), MESSAGE_LEVEL_ERROR);
			return;
		}
		try {
			$file = basename($file);
			$realfile = $weathermap_confdir . '/' . $file;

			// Only an existing map configuration (.conf) file can be added.
			if (substr($file, -5) !== '.conf' || !is_file($realfile)) {
				raise_message('path_missing', __esc('The path %s does not appear to exist in the config directory', $file, 'weathermap'), MESSAGE_LEVEL_ERROR);
				return;
			}

			$lock = wm_config_lock($realfile);
			if ($lock === false) {
				raise_message('path_missing', __esc('The configuration file is unavailable. Please retry.', 'weathermap'), MESSAGE_LEVEL_ERROR);
				return;
			}
			try {
				$title    = wmap_get_title($realfile);

				db_execute_prepared("INSERT INTO weathermap_maps
					(configfile, titlecache, active, imagefile, htmlfile, filehash, config)
					VALUES (?, ?, 'on', '', '', '', '')",
					[$file, $title]);

				$last_id = db_fetch_insert_id();
				$myuid   = (isset($_SESSION['sess_user_id']) ? intval($_SESSION['sess_user_id']) : 1);

				db_execute_prepared('INSERT INTO weathermap_auth
					(mapid, userid)
					VALUES (?, ?)',
					[$last_id, $myuid]);

				db_execute_prepared('UPDATE weathermap_maps
					SET filehash = LEFT(MD5(CONCAT(id, configfile, rand())), 20)
					WHERE id = ?',
					[$last_id]);

				map_resort();
			} finally {
				flock($lock, LOCK_UN);
				fclose($lock);
			}
		} finally {
			if ($directory_lock) \WeathermapConfig\release($directory_lock);
		}
	}
}

/**
 * Extracts a map's display title by scanning its config file's TITLE/
 * TITLEPOS directives, falling back to a '(No Title)' placeholder if
 * none is found or the file doesn't exist. Called from
 * create_prime_mapcache() and add_config() when cataloging/adding
 * config files.
 *
 * @param string $filename The config file path (or bare filename,
 *                        resolved relative to the configs directory)
 *                        to read.
 *
 * @return string The extracted title, or a localized '(No Title)'
 *              placeholder.
 *
 * @global string $weathermap_confdir The configured path to the
 *                                    weathermap configs directory.
 */
function wmap_get_title($filename) {
	global $weathermap_confdir;

	if ($filename == basename($filename)) {
		$filename = $weathermap_confdir . '/' . $filename;
	}

	$title = __('(No Title)', 'weathermap');

	if (file_exists($filename)) {
		$fd = fopen($filename, 'r');
		assert($fd !== false);

		if (is_resource($fd)) {
			while (($buffer = fgets($fd, 4096)) !== false) {

				if (preg_match('/^\s*TITLE\s+(.*)/i', $buffer, $matches)) {
					$title = $matches[1];
				}

				// this regexp is tweaked from the ReadConfig version, to only match TITLEPOS lines *with* a title appended
				if (preg_match('/^\s*TITLEPOS\s+\d+\s+\d+\s+(.+)/i', $buffer, $matches)) {
					$title = $matches[1];
				}

				// strip out any DOS line endings that got through
				$title = str_replace("\r", '', $title);
			}

			fclose($fd);
		}
	}

	return ($title);
}

/**
 * Marks a map inactive (hidden from viewers). Called from the map
 * list's bulk/inline 'deactivate' action.
 *
 * @param int $id The weathermap_maps id to deactivate.
 *
 * @return void
 */
function map_deactivate($id) {
	db_execute_prepared('UPDATE weathermap_maps
		SET active = "off"
		WHERE id = ?',
		[$id]);
}

/**
 * Marks a map active (visible to viewers). Called from the map list's
 * bulk/inline 'activate' action.
 *
 * @param int $id The weathermap_maps id to activate.
 *
 * @return void
 */
function map_activate($id) {
	db_execute_prepared('UPDATE weathermap_maps
		SET active = "on"
		WHERE id = ?',
		[$id]);
}

/**
 * Deletes a map along with its authorization and settings rows, then
 * re-sorts the remaining maps. Called from the map list's bulk/inline
 * 'delete' action.
 *
 * @param int $id The weathermap_maps id to delete.
 *
 * @return void
 */
function map_delete($id) {
	db_execute_prepared('DELETE FROM weathermap_maps WHERE id = ?', [$id]);
	db_execute_prepared('DELETE FROM weathermap_auth WHERE mapid = ?', [$id]);
	db_execute_prepared('DELETE FROM weathermap_settings WHERE mapid = ?', [$id]);

	map_resort();
}

/**
 * Generates a config filename for a map duplicate, appending an
 * incrementing '_copy'-style suffix if the base name is already taken.
 * Tries up to 5 suffixed candidates; if all 5 are already taken, the
 * final (5th) candidate is returned without a further existence check,
 * so uniqueness is not strictly guaranteed in that edge case. Called
 * from map_duplicate() to choose the new map's config filename.
 *
 * @param string $basename The source map's config filename to base the
 *                        new name on.
 * @param string $pattern  The suffix pattern to append when the base
 *                        name is taken.
 *
 * @return string The generated unique config filename (with '.conf'
 *               extension).
 */
function map_get_next_name($basename, $pattern = 'copy') {
	global $weathermap_confdir;

	$file = basename($basename, '.conf');
	$i    = 0;

	if (!file_exists("$weathermap_confdir/$file" . '.conf')) {
		return $file . '.conf';
	}

	while ($i < 5) {
		if (!file_exists("$weathermap_confdir/$file" . '_' . $pattern . '.conf')) {
			$file .= '_' . $pattern;

			break;
		} else {
			$file .= '_' . $pattern;
		}

		$i++;
	}

	return $file . '.conf';
}

/**
 * Duplicates an existing map as a new map: copies its database row
 * (with a fresh sort order and cleared runtime fields), its
 * authorization and settings rows, and its config file on disk
 * (substituting the new title into the copied file's TITLE line), then
 * immediately runs the new map. Called from the map list's 'duplicate'
 * action.
 *
 * @param int         $id          The source weathermap_maps id to
 *                                 duplicate.
 * @param string      $titlecache  The title format for the new map,
 *                                 optionally containing a
 *                                 '<map_title>' placeholder for the
 *                                 original title.
 * @param string|null $configfile  Optional title format (with
 *                                 '<map_config>' placeholder) for the
 *                                 new config filename; null generates
 *                                 one automatically via
 *                                 map_get_next_name().
 *
 * @return void
 */
function map_duplicate($id, $titlecache, $configfile = null) {
	$map = db_fetch_row_prepared('SELECT * FROM weathermap_maps WHERE id = ?', [$id]);

	$neworder = db_fetch_cell('SELECT MAX(sortorder) FROM weathermap_maps') + 1;

	if (cacti_sizeof($map)) {
		if ($configfile == null) {
			$configfile = map_get_next_name($map['configfile']);
		} else {
			$interim_config = basename($map['configfile'], '.conf');

			$newmap     = clean_up_name(str_replace('<map_config>', $interim_config, $configfile));
			$configfile = map_get_next_name($newmap);
		}

		$save                 = [];
		$save['id']           = 0;
		$save['sortorder']    = $neworder;
		$save['group_id']     = $map['group_id'];
		$save['active']       = $map['active'];
		$save['configfile']   = $configfile;
		$save['titlecache']   = map_clean_title(str_replace('<map_title>', $map['titlecache'], $titlecache));
		$save['imagefile']    = '';
		$save['htmlfile']     = '';
		$save['filehash']     = '';
		$save['warncount']    = 0;
		if (db_column_exists('weathermap_maps', 'debug')) {
			$save['debug'] = 'off';
		}
		$save['config']       = '';
		$save['thumb_height'] = $map['thumb_height'];
		$save['thumb_width']  = $map['thumb_width'];
		$save['schedule']     = $map['schedule'];
		$save['archiving']    = $map['archiving'];
		$save['duration']     = 0;
		$save['last_runtime'] = 0;

		/* ReadConfig() parses the config with fgets($fd, 4096), so a TITLE line
		 * at or beyond that chunk size is split and its tail is read as a
		 * separate directive.  map_clean_title() removes control characters but
		 * not length, so reject an over-length cleaned title before the config
		 * is written, matching newMap(), so a duplicate title cannot inject
		 * directives across the chunk boundary. */
		if (strlen($save['titlecache']) > 4088) {
			raise_message('map_message', __esc('Map title is too long. Use at most 4088 bytes after escaping.', 'weathermap'), MESSAGE_LEVEL_ERROR);
			return;
		}

		$confdir = __DIR__ . '/configs';

		$oldfile = $confdir . '/' . $map['configfile'];
		$newfile = $confdir . '/' . $save['configfile'];

		require_once __DIR__ . '/lib/WeatherMap.config.php';
		$lock = \WeathermapConfig\acquire($confdir);
		if (!$lock) {
			raise_message('map_message', __('Could not lock map configurations.', 'weathermap'), MESSAGE_LEVEL_ERROR);
			return;
		}
		$newid = 0;
		$created = false;
		try {
			$contents = is_file($oldfile) ? file_get_contents($oldfile) : false;
			if ($contents === false) throw new RuntimeException(__('The new Map with the name %s was unable to locate the config file %s to copy', $save['titlecache'], $map['configfile'], 'weathermap'));
			$previousDirectory = getcwd();
			try {
				chdir(__DIR__);
				$assetMap = new WeatherMap;
				if (!$assetMap->ReadConfig($oldfile) || $assetMap->config_revision !== hash('sha256', $contents)) throw new RuntimeException(__('Could not save the map configuration.', 'weathermap'));
			} finally { chdir($previousDirectory); }
			$dependencies = $assetMap->config_dependencies;
			foreach ($assetMap->config_root_identity as $logical => $state) $dependencies[$logical] = $state;
			if (!isset($dependencies[realpath($oldfile)])) $dependencies[realpath($oldfile)] = $assetMap->config_revision;
			/* The title pre-check assumes the global TITLE sits at column 0, as
			 * WriteConfig() emits it, and measures the title alone.  The
			 * substitution below is a whole-file str_replace(), so it rewrites
			 * the title on every line that holds it -- an indented TITLE line, or
			 * even a comment or label that happens to contain "TITLE <old>".
			 * map_duplicate_title_overflows_line() rejects the copy when any such
			 * rewritten line would cross ReadConfig()'s fgets($fd, 4096) boundary
			 * and have its tail parsed as a separate directive. */
			if (map_duplicate_title_overflows_line($map['titlecache'], $save['titlecache'], $contents)) {
				throw new RuntimeException(__('Map title is too long. Use at most 4088 bytes after escaping.', 'weathermap'));
			}

			$contents = str_replace("TITLE {$map['titlecache']}", "TITLE {$save['titlecache']}", $contents);

			$assets = array_unique(array_merge($assetMap->ManagedImagePaths(), WeatherMap::ManagedImagePathsFromConfig($contents)));
			$validateAssets = function () use ($assets) {
				foreach ($assets as $asset) {
					if (!preg_match('/\{[^}]+\}/', $asset) && !is_file(__DIR__ . '/' . $asset)) return false;
				}
				return true;
			};
			if (!\WeathermapConfig\atomicWrite($newfile, $contents, false, null, true, $lock, $dependencies, $validateAssets)) throw new RuntimeException(__('Could not save the map configuration.', 'weathermap'));
			$created = true;
			$newid = sql_save($save, 'weathermap_maps');
			if (!$newid) throw new RuntimeException(__('Could not register the new map.', 'weathermap'));

			if (db_execute_prepared("INSERT INTO weathermap_auth
				(userid, mapid)
				SELECT userid, ? AS mapid
				FROM weathermap_auth
				WHERE mapid = ?", [$newid, $id]) === false) throw new RuntimeException(__('Could not register the new map.', 'weathermap'));
			if (db_execute_prepared("INSERT INTO weathermap_settings
				(mapid, groupid, optname, optvalue)
				SELECT ? AS mapid, groupid, optname, optvalue
				FROM weathermap_settings
				WHERE mapid = ?", [$newid, $id]) === false) throw new RuntimeException(__('Could not register the new map.', 'weathermap'));
		} catch (Throwable $error) {
			// Keep a recoverable config whenever removal of its registration is uncertain.
			$mapRowRemoved = !$newid;
			if ($newid) {
				foreach (['weathermap_auth' => 'mapid', 'weathermap_settings' => 'mapid', 'weathermap_maps' => 'id'] as $table => $column) {
					try {
						$removed = db_execute_prepared("DELETE FROM $table WHERE $column = ?", [$newid]) !== false;
						if ($table === 'weathermap_maps') $mapRowRemoved = $removed;
						if (!$removed) cacti_log('Weathermap clone cleanup incomplete: ' . $table . ' record removal failed for map ' . $newid, false, 'WEATHERMAP');
					} catch (Throwable $cleanupError) {
						cacti_log('Weathermap clone cleanup incomplete: ' . $table . ': ' . $cleanupError->getMessage(), false, 'WEATHERMAP');
					}
				}
			}
			if ($created && $mapRowRemoved && !@unlink($newfile)) cacti_log('Weathermap clone cleanup incomplete: config removal failed: ' . $newfile, false, 'WEATHERMAP');
			cacti_log('Weathermap map clone failed: ' . $error->getMessage(), false, 'WEATHERMAP');
			raise_message('map_message', __('Could not create the map copy. Please try again.', 'weathermap'), MESSAGE_LEVEL_ERROR);
			return;
		} finally {
			\WeathermapConfig\release($lock);
		}
		raise_message('new_map_' . $newid, __esc('The new Map with the name %s was created using config file %s', $save['titlecache'], $save['configfile'], 'weathermap'), MESSAGE_LEVEL_INFO);
		// A render already running leaves the copy to the next poller run.
		weathermap_run_maps(__DIR__, true, [$newid], false);
	}
}

/**
 * Moves a map to a different group and re-sorts the map list. Called
 * from the map settings form when the user changes a map's group
 * assignment.
 *
 * @param int $mapid   The weathermap_maps id to move.
 * @param int $groupid The target weathermap_groups id.
 *
 * @return void
 */
function weathermap_set_group($mapid, $groupid) {
	db_execute_prepared('UPDATE weathermap_maps
		SET group_id = ?
		WHERE id = ?',
		[$groupid, $mapid]);

	map_resort();
}

/**
 * Grants a user (or user group, via a negative id convention elsewhere
 * in this file) access to view a map. Called from the map permissions
 * editor when adding an authorized user/group.
 *
 * @param int $mapid  The weathermap_maps id to grant access to.
 * @param int $userid The user (or negative group) id to grant access
 *                    for.
 *
 * @return void
 */
function perms_add_user($mapid, $userid) {
	db_execute_prepared('INSERT INTO weathermap_auth
		(mapid, userid)
		VALUES(?, ?)',
		[$mapid, $userid]);
}

/**
 * Revokes a user's (or user group's) access to view a map. Called from
 * the map permissions editor when removing an authorized user/group.
 *
 * @param int $mapid  The weathermap_maps id to revoke access from.
 * @param int $userid The user (or negative group) id to revoke access
 *                    for.
 *
 * @return void
 */
function perms_delete_user($mapid, $userid) {
	db_execute_prepared('DELETE FROM weathermap_auth
		WHERE mapid = ?
		AND userid = ?',
		[$mapid, $userid]);
}

/**
 * Validates and stores the map permissions list's filter request
 * variables (rows, page, user type, text filter, has-perms toggle)
 * into the session. Called from perms_list() before rendering the
 * permissions table.
 *
 * @return void
 */
function perms_request_validation() {
	// ================= input validation and session storage =================
	$filters = [
		'rows' => [
			'filter'  => FILTER_VALIDATE_INT,
			'pageset' => true,
			'default' => '-1'
		],
		'page' => [
			'filter'  => FILTER_VALIDATE_INT,
			'default' => '1'
		],
		'type' => [
			'filter'  => FILTER_VALIDATE_INT,
			'pageset' => true,
			'default' => '-1'
		],
		'filter' => [
			'filter'  => FILTER_DEFAULT,
			'pageset' => true,
			'default' => ''
		],
		'has_perms' => [
			'filter'  => FILTER_VALIDATE_REGEXP,
			'options' => ['options' => ['regexp' => '(true|false)']],
			'pageset' => true,
			'default' => read_config_option('default_has') == 'on' ? 'true' : 'false'
		]
	];

	validate_store_request_vars($filters, 'sess_wm_perfs');
	// ================= input validation =================
}

/**
 * Renders the map permissions list's filter box (row-count selector,
 * user-type filter, text filter, has-perms toggle), titled with the
 * target map's name. Called from perms_list() before rendering the
 * permissions table.
 *
 * @param int $id The weathermap_maps id whose permissions are being
 *                edited.
 *
 * @return void
 *
 * @global array $item_rows Cacti's standard row-count option list, used
 *                         to populate the rows-per-page dropdown.
 */
function perms_filter($id) {
	global $item_rows;

	$title = db_fetch_cell_prepared('SELECT titlecache
		FROM weathermap_maps
		WHERE id = ?',
		[$id]);

	html_start_box(__esc('Weathermap Permissions for Map [ %s ]', $title, 'weathermap'), '100%', false, 3, 'center', '');
	?>
	<tr class='even'>
		<td>
			<form id='form_perms' action='weathermap-cacti-plugin-mgmt.php'>
			<table class='filterTable'>
				<tr>
					<td>
						<?php print __('Search', 'weathermap'); ?>
					</td>
					<td>
						<input type='text' class='ui-state-default ui-corner-all' id='filter' size='25' value='<?php print html_escape_request_var('filter'); ?>'>
					</td>
					<td>
						<?php print __('Type', 'weathermap'); ?>
					</td>
					<td>
						<select id='type'>
							<option value='-1'<?php print (get_request_var('type') == '-1' ? ' selected>' : '>') . __('All', 'weathermap'); ?></option>
							<option value='0'<?php print (get_request_var('type') == '0' ? ' selected>' : '>') . __('Users', 'weathermap'); ?></option>
							<option value='1'<?php print (get_request_var('type') == '1' ? ' selected>' : '>') . __('User Groups', 'weathermap'); ?></option>
						</select>
					</td>
					<td>
						<?php print __('Rows', 'weathermap'); ?>
					</td>
					<td>
						<select id='rows'>
							<option value='-1'<?php print (get_request_var('rows') == '-1' ? ' selected>' : '>') . __('Default', 'weathermap'); ?></option>
							<?php
							if (cacti_sizeof($item_rows)) {
								foreach ($item_rows as $key => $value) {
									print "<option value='" . $key . "'";

									if (get_request_var('rows') == $key) {
										print ' selected';
									} print '>' . $value . "</option>\n";
								}
							}
	?>
						</select>
					</td>
					<td>
						<span>
							<input type='checkbox' id='has_perms' <?php print(get_request_var('has_perms') == 'true' ? 'checked' : ''); ?>>
							<label for='has_perms'><?php print __('Has Permissions', 'weathermap'); ?></label>
						</span>
					</td>
					<td>
						<span>
							<button type='submit' class='ui-button ui-corner-all ui-widget' id='refresh3'><?php print __esc_x('Button: use filter settings', 'Go', 'weathermap'); ?></button>
							<button type='button' class='ui-button ui-corner-all ui-widget' id='clear3'><?php print __esc_x('Button: reset filter settings', 'Clear', 'weathermap'); ?></button>
							<input type='hidden' value='<?php print $id; ?>' id='mapid'>
						</span>
					</td>
				</tr>
			</table>
			</form>
			<script type='text/javascript' <?php print plugin_weathermap_csp_nonce(); ?>>

			function applyFilter() {
				strURL  = 'weathermap-cacti-plugin-mgmt.php?';
				strURL += '&action=perms_edit';
				strURL += '&header=false';
				strURL += '&filter='+$('#filter').val();
				strURL += '&type='+$('#type').val();
				strURL += '&has_perms='+$('#has_perms').is(':checked');
				strURL += '&id='+$('#mapid').val();
				strURL += '&rows='+$('#rows').val();
				loadPageNoHeader(strURL);
			}

			function clearFilter() {
				strURL = 'weathermap-cacti-plugin-mgmt.php?action=perms_edit&header=false&reset=1&id='+$('#mapid').val();
				loadPageNoHeader(strURL);
			}

			$(function() {
				$('#refresh3').on('click', function(event) {
					event.preventDefault();
					applyFilter();
				});

				$('#clear3').on('click', function() {
					clearFilter();
				});

				$('#has_perms').on('change', function() {
					applyFilter();
				});

				$('#type').on('change', function() {
					applyFilter();
				});

				$('#rows').on('change', function() {
					applyFilter();
				});

				$('#form_perms').on('submit', function(event) {
					event.preventDefault();
					applyFilter();
				});
			});

			</script>
		</td>
	</tr>
	<?php

	html_end_box();
}

/**
 * Fetches the paginated/filtered list of users (and/or groups)
 * available for a map's permissions editor, indicating which already
 * have access, matching the current text/type/has-perms filters
 * (excluding the guest and template users). Called from perms_list()
 * to populate the permissions table.
 *
 * @param int  $total_rows   Reference, populated with the total number
 *                          of matching users (ignoring pagination).
 * @param int  $rows         The number of rows per page to return.
 * @param bool $apply_limits Whether to apply pagination (LIMIT); pass
 *                          false to fetch all matching rows.
 *
 * @return array The matching user/group rows for the current page,
 *              annotated with their current permission state.
 */
function perms_get_records(&$total_rows, $rows = 30, $apply_limits = true) {
	$sql_where1 = '';
	$sql_where2 = '';
	$sql_limit  = '';
	$sql_params = [];

	$guest_user    = read_config_option('guest_user');
	$template_user = read_config_option('user_template');

	if (get_request_var('has_perms') == 'true') {
		$join = 'INNER';
	} else {
		$join = 'LEFT';
	}

	if (get_request_var('filter') != '') {
		if (get_request_var('type') == -1 || get_request_var('type') == 0) {
			$sql_params[] = get_request_var('id');
			$sql_params[] = get_request_var('id');

			$sql_where1   = 'AND (username LIKE ? OR full_name LIKE ?)';
			$sql_params[] = '%' . get_nfilter_request_var('filter') . '%';
			$sql_params[] = '%' . get_nfilter_request_var('filter') . '%';

			if ($guest_user > 0) {
				$sql_where1 .= ' AND id != ?';
				$sql_params[] = $guest_user;
			}

			if ($template_user > 0) {
				$sql_where1 .= ' AND id != ?';
				$sql_params[] = $template_user;
			}
		}

		if (get_request_var('type') == -1) {
			$sql_params[] = get_request_var('id');
		} elseif (get_request_var('type') == 1) {
			$sql_params[] = get_request_var('id');
		}

		if (get_request_var('type') == -1 || get_request_var('type') == 1) {
			$sql_where2   = 'AND (name LIKE ? OR description LIKE ?)';

			$sql_params[] = get_request_var('id');
			$sql_params[] = '%' . get_nfilter_request_var('filter') . '%';
			$sql_params[] = '%' . get_nfilter_request_var('filter') . '%';
		}
	} else {
		if (get_request_var('type') == -1 || get_request_var('type') == 0) {
			$sql_params[] = get_request_var('id');
			$sql_params[] = get_request_var('id');

			if ($guest_user > 0) {
				$sql_where1 .= ' AND id != ?';
				$sql_params[] = $guest_user;
			}

			if ($template_user > 0) {
				$sql_where1 .= ' AND id != ?';
				$sql_params[] = $template_user;
			}
		}

		if (get_request_var('type') == -1) {
			$sql_params[] = get_request_var('id');
		} elseif (get_request_var('type') == 1) {
			$sql_params[] = get_request_var('id');
		}

		if (get_request_var('type') == -1 || get_request_var('type') == 1) {
			$sql_params[] = get_request_var('id');
		}
	}

	if ($apply_limits) {
		$sql_limit = ' LIMIT ' . ($rows * (get_request_var('page') - 1)) . ',' . $rows;
	}

	if (get_request_var('type') == -1) {
		// All Users or Groups
		$records = db_fetch_assoc_prepared("SELECT *
			FROM (
				SELECT '0' AS id, 'Everyone' AS name, 'All Users in System' AS description, 'special' AS type, '-1' AS allowed, 'N/A' AS realm
				UNION ALL
				SELECT id, username AS name, full_name AS description, 'user' AS type, wa.mapid AS allowed, realm
				FROM user_auth AS ua
				$join JOIN (SELECT * FROM weathermap_auth WHERE mapid = ?) AS wa
				ON ua.id = wa.userid
				AND ua.enabled = 'on'
				WHERE (wa.mapid = ? OR (wa.mapid IS NULL AND ua.enabled = 'on'))
				$sql_where1
				UNION ALL
				SELECT id, name, description, 'group' AS type, wa.mapid AS allowed, 'N/A' AS realm
				FROM user_auth_group AS uag
				$join JOIN (SELECT * FROM weathermap_auth WHERE mapid = ?) AS wa
				ON wa.userid < 0
				AND uag.id = ABS(wa.userid)
				AND uag.enabled = 'on'
				WHERE (wa.mapid = ? OR (wa.mapid IS NULL AND uag.enabled = 'on'))
				$sql_where2
			) AS rs
			$sql_limit",
			$sql_params);

		$total_rows = db_fetch_cell_prepared("SELECT SUM(`rows`) + 1
			FROM (
				SELECT COUNT(*) AS `rows`
				FROM user_auth AS ua
				$join JOIN (SELECT * FROM weathermap_auth WHERE mapid = ?) AS wa
				ON ua.id = wa.userid
				AND ua.enabled = 'on'
				WHERE (wa.mapid = ? OR (wa.mapid IS NULL AND ua.enabled = 'on'))
				$sql_where1
				UNION ALL
				SELECT COUNT(*) AS `rows`
				FROM user_auth_group AS uag
				$join JOIN (SELECT * FROM weathermap_auth WHERE mapid = ?)  AS wa
				ON uag.id = -wa.userid
				AND uag.enabled = 'on'
				WHERE (wa.mapid = ? OR (wa.mapid IS NULL AND uag.enabled = 'on'))
				$sql_where2
			) AS rs",
			$sql_params);
	} elseif (get_request_var('type') == 0) {
		// All Users
		$records = db_fetch_assoc_prepared("SELECT *
			FROM (
				SELECT '0' AS id, 'Everyone' AS name, 'All Users in System' AS description, 'special' AS type, '-1' AS allowed, 'N/A' AS realm
				UNION ALL
				SELECT id, username AS name, full_name AS description, 'user' AS type, wa.mapid AS allowed, realm
				FROM user_auth AS ua
				$join JOIN (SELECT * FROM weathermap_auth WHERE mapid = ?) AS wa
				ON ua.id = wa.userid
				AND ua.enabled = 'on'
				WHERE (wa.mapid = ? OR (wa.mapid IS NULL AND ua.enabled = 'on'))
				$sql_where1
			) AS rs
			$sql_limit",
			$sql_params);

		$total_rows = db_fetch_cell_prepared("SELECT COUNT(*) + 1
			FROM user_auth AS ua
			$join JOIN (SELECT * FROM weathermap_auth WHERE mapid = ?) AS wa
			ON ua.id = wa.userid
			AND ua.enabled = 'on'
			WHERE (wa.mapid = ? OR (wa.mapid IS NULL AND ua.enabled = 'on'))
			$sql_where1",
			$sql_params);
	} else {
		// All Graoup
		$records = db_fetch_assoc_prepared("SELECT *
			FROM (
				SELECT '0' AS id, 'Everyone' AS name, 'All Users in System' AS description, 'special' AS type, '-1' AS allowed, 'N/A' AS realm
				UNION ALL
				SELECT id, name, description, 'group' AS type, wa.mapid AS allowed, 'N/A' AS realm
				FROM user_auth_group AS uag
				$join JOIN (SELECT * FROM weathermap_auth WHERE mapid = ?) AS wa
				ON uag.id = -wa.userid
				AND uag.enabled = 'on'
				WHERE (wa.mapid = ? OR (wa.mapid IS NULL AND uag.enabled = 'on'))
				$sql_where2
			) AS rs
			$sql_limit",
			$sql_params);

		$total_rows = db_fetch_cell_prepared("SELECT COUNT(*) + 1
			FROM user_auth_group AS uag
			$join JOIN (SELECT * FROM weathermap_auth WHERE mapid = ?) AS wa
			ON uag.id = -wa.userid
			AND uag.enabled = 'on'
			WHERE (wa.mapid = ? OR (wa.mapid IS NULL AND uag.enabled = 'on'))
			$sql_where2",
			$sql_params);
	}

	return $records;
}

/**
 * Renders the map permissions editor page: validates/stores the
 * filter request variables, renders the filter box, then displays a
 * paginated table of users/groups with checkboxes for granting/
 * revoking access to the given map. Called from this script's main
 * request-dispatch switch when action=perms_edit.
 *
 * @param int $id The weathermap_maps id whose permissions are being
 *                edited.
 *
 * @return void
 *
 * @global array $perm_actions The permission-action map (grant/revoke),
 *                             used to render the bulk-actions dropdown
 *                             via draw_actions_dropdown().
 */
function perms_list($id) {
	global $perm_actions;

	perms_request_validation();

	perms_filter($id);

	$total_rows   = 0;
	$perm_records = [];

	if (get_request_var('rows') == '-1') {
		$rows = read_config_option('num_rows_table');
	} else {
		$rows = get_request_var('rows');
	}

	$perm_records = perms_get_records($total_rows, $rows);

	$nav = html_nav_bar('weathermap-cacti-plugin-mgmt.php?action=perms_edit&filter=' . get_request_var('filter'), MAX_DISPLAY_PAGES, (int) get_request_var('page'), (int) $rows, (int) $total_rows, 5, __('Users or Groups', 'weathermap'), 'page', 'main');

	form_start('weathermap-cacti-plugin-mgmt.php?action=perms_edit', 'chk');

	print $nav;

	html_start_box('', '100%', false, 3, 'center', '');

	$display_text = [
		[
			'display' => __('Account Type', 'weathermap'),
		],
		[
			'display' => __('User/Group', 'weathermap'),
		],
		[
			'display' => __('Login Realm', 'weathermap'),
		],
		[
			'display'  => __('UID/GID', 'weathermap'),
			'align'    => 'center'
		],
		[
			'display' => __('Full Name/Description', 'weathermap'),
		],
		[
			'display' => __('Allowed', 'weathermap'),
		]
	];

	html_header_checkbox($display_text, false);

	if (cacti_sizeof($perm_records)) {
		foreach ($perm_records as $perm) {
			$rid = $perm['id'] . ':' . $perm['type'];

			if ($perm['allowed'] < 0) {
				$perm['allowed'] = db_fetch_cell_prepared('SELECT mapid
					FROM weathermap_auth
					WHERE userid = 0
					AND mapid = ?',
					[$id]);
			}

			form_alternate_row('line' . $rid);

			if ($perm['type'] == 'user') {
				form_selectable_cell(__('User', 'weathermap'), $rid);
			} elseif ($perm['type'] == 'group') {
				form_selectable_cell(__('User Group', 'weathermap'), $rid);
			} else {
				form_selectable_cell(__('All Users', 'weathermap'), $rid);
			}

			form_selectable_cell(filter_value($perm['name'], get_request_var('filter')), $rid);

			$realm = '';

			if ($perm['realm'] == 'N/A') {
				$realm = __('N/A', 'weathermap');
			} elseif ($perm['realm'] == 0) {
				$realm = __('Local', 'weathermap');
			} elseif ($perm['realm'] == 2) {
				$realm = __('Web Basic', 'weathermap');
			} elseif ($perm['realm'] >= 3) {
				$realm = __('LDAP/AD', 'weathermap');
			}

			form_selectable_cell($realm, $rid);

			form_selectable_cell($perm['id'], $rid, '', 'center');

			form_selectable_cell(filter_value($perm['description'], get_request_var('filter')), $rid);

			if ($perm['allowed'] == '') {
				form_selectable_cell(__('Not Permitted', 'weathermap'), $rid, '', 'deviceDown');
			} else {
				form_selectable_cell(__('Permitted', 'weathermap'), $rid, '', 'deviceUp');
			}

			form_checkbox_cell($perm['name'], $rid);

			form_end_row();
		}
	} else {
		print '<tr><td><em><b>' . __('No Users have Access to this Map', 'weathermap') . '</em></td></tr>';
	}

	html_end_box();

	if (cacti_sizeof($perm_records)) {
		print $nav;
	}

	draw_actions_dropdown($perm_actions);

	form_hidden_box('associate_perms', '1', '');
	form_hidden_box('mapid', $id, '');

	form_end();

	weathermap_back_to();
}

/**
 * Renders the Settings ('SET' override) list for a global/group/map
 * scope (determined by the sign/value of $id), showing any inherited
 * higher-scope settings read-only above the editable list for this
 * scope. Called from this script's main request-dispatch switch when
 * action=map_settings.
 *
 * @param int $id 0 for global settings, a negative group id for group
 *               settings, or a positive map id for map-specific
 *               settings.
 *
 * @return void
 *
 * @global array $config Reserved/declared for parity with other
 *                       functions in this file; not used directly
 *                       here.
 */
function weathermap_map_settings($id) {
	global $config;

	if ($id == 0) {
		$title = __('Global Settings [ All Maps ]', 'weathermap');

		$nonemsg = __('There are no Settings for All Maps yet. You can add some by pressing the plus sign \'+\' in the top-right, or choose a single Map from the management screen to add Settings for that Map.', 'weathermap');

		$type = 'global';

		$settingrows = db_fetch_assoc('SELECT *
			FROM weathermap_settings
			WHERE mapid = 0
			AND groupid = 0');
	} elseif ($id < 0) {
		$group_id = -$id;

		$groupname = db_fetch_cell_prepared('SELECT name
			FROM weathermap_groups
			WHERE id = ?',
			[$group_id]);

		$title = __esc('Edit Group Settings [ Group: %s ]', $groupname, 'weathermap');

		$nonemsg = __('There are no per Group Settings for this Group yet. You can add some by pressing the plus sign \'+\' in the top-right.', 'weathermap');

		$type = 'group';

		$settingrows = db_fetch_assoc_prepared('SELECT *
			FROM weathermap_settings
			WHERE groupid = ?',
			[$group_id]);
	} else {
		$map = db_fetch_row_prepared('SELECT *
			FROM weathermap_maps
			WHERE id = ?',
			[$id]);

		$groupname = db_fetch_cell_prepared('SELECT name
			FROM weathermap_groups
			WHERE id = ?',
			[$map['group_id']]);

		$title = __esc('Edit Map Settings [ Weathermap: %s ]', $map['titlecache'], 'weathermap');

		$nonemsg = __('There are no per Map settings for this Map yet. You can add some by pressing the plus sign \'+\' in the top-right.', 'weathermap');

		$type = 'map';

		$settingrows = db_fetch_assoc_prepared('SELECT *
			FROM weathermap_settings
			WHERE mapid = ?',
			[$id]);
	}

	$do_grp_settings = false;
	$do_map_settings = false;

	if ($type == 'group' || $type == 'map') {
		html_start_box(__('Usage Notes', 'weathermap'), '100%', false, 3, 'center', '');

		print '<tr class="even"><td>';

		if ($type == 'group') {
			$do_grp_settings = true;

			print __('All Maps in this Group are also affected by the following Global Settings (Group overrides Global, Map overrides Group, but BOTH override SET commands within the Map Config File)', 'weathermap');
		}

		if ($type == 'map') {
			$do_grp_settings = true;
			$do_map_settings = true;

			print __('This Map is also affected by the following Global and Group Settings (Group overrides Global, Map overrides Group, but BOTH override SET commands within the Map Config File)', 'weathermap');
		}

		print '</td></tr>';

		html_end_box();

		if ($do_grp_settings) {
			weathermap_readonly_settings(0, __('Global Settings [ All Maps ]', 'weathermap'));
		}

		if ($do_map_settings) {
			weathermap_readonly_settings($map['group_id'], __esc('Group Settings [ Group: %s ]', ($groupname != '' ? $groupname : __('No Group', 'weathermap')), 'weathermap'));
		}
	}

	html_start_box($title, '100%', false, 3, 'center', 'weathermap-cacti-plugin-mgmt.php?action=map_settings_form&mapid=' . intval($id));

	if (cacti_sizeof($settingrows)) {
		html_header([__('Action', 'weathermap'), __('Name', 'weathermap'), __('Value', 'weathermap')], 2);

		$n = 0;

		foreach ($settingrows as $setting) {
			form_alternate_row();

			$tip    = __esc('Edit this definition', 'weathermap');
			$url    = html_escape('weathermap-cacti-plugin-mgmt.php?action=map_settings_form&mapid=' . $id . '&id=' . $setting['id']);
			$value  = '<i class="fas fa-wrench"></i>';
			$action = "<a class='pic linkEditMain' href='$url' title='$tip'>$value</a>";

			form_selectable_cell($action, $n);

			form_selectable_cell(html_escape($setting['optname']), $n);
			form_selectable_cell(html_escape($setting['optvalue']), $n);

			$tip    = __esc('Remove this definition from this Map', 'weathermap');
			$url    = html_escape('weathermap-cacti-plugin-mgmt.php?action=map_settings_delete&mapid=' . $id . '&id=' . $setting['id']);
			$value  = '<i class="delete deleteMarker fa fa-times"></i>';
			$action = "<a class='pic wmPostAction' href='$url' title='$tip'>$value</a>";

			form_selectable_cell($action, $n, '', 'right');

			form_end_row();

			$n++;
		}
	} else {
		print '<tr class="even tableRow">';
		print '<td colspan="4"><em>' . html_escape($nonemsg) . '</em></td>';
		print '</tr>';
	}

	html_end_box();

	weathermap_back_to($type);
}

/**
 * Renders a 'back to' navigation link appropriate to the current
 * settings scope (group admin or map admin). Called from
 * weathermap_map_settings() at the bottom of the settings list.
 *
 * @param string $type The current scope: 'global', 'group', or 'map'.
 *
 * @return void
 */
function weathermap_back_to($type = 'global') {
	print '<div align=center>';

	if ($type == 'group') {
		print '<a class="pic linkEditMain" href="weathermap-cacti-plugin-mgmt.php?action=groupadmin">' . __('Back to Group Admin', 'weathermap') . '</a>';
	}

	if ($type == 'global' || $type == 'map') {
		print '<a class="pic linkEditMain" href="weathermap-cacti-plugin-mgmt.php?action=">' . __('Back to Map Admin', 'weathermap') . '</a>';
	}

	print '</div>';
}

/**
 * Renders a read-only settings table for a higher scope (global or
 * group) so the user can see which inherited settings affect the
 * current group/map they're editing. Called from
 * weathermap_map_settings() to display inherited global/group settings
 * above the editable list.
 *
 * @param int    $id    0 for global settings, or a group id for group
 *                      settings.
 * @param string $title The box title to display.
 *
 * @return void
 *
 * @global array $config Reserved/declared for parity with other
 *                       functions in this file; not used directly
 *                       here.
 */
function weathermap_readonly_settings($id, $title = 'Settings') {
	global $config;

	if ($id == 0) {
		$settings = db_fetch_assoc('SELECT *
			FROM weathermap_settings
			WHERE mapid = 0
			AND groupid = 0');
	} else {
		$settings = db_fetch_assoc_prepared('SELECT *
			FROM weathermap_settings
			WHERE mapid = 0
			AND groupid = ?',
			[$id]);
	}

	html_start_box($title, '100%', false, 3, 'center', '');

	html_header([__('Name', 'weathermap'), __('Value', 'weathermap')]);

	$n = 0;

	if (cacti_sizeof($settings) > 0) {
		foreach ($settings as $setting) {
			form_alternate_row();

			form_selectable_cell(html_escape($setting['optname']), $n);
			form_selectable_cell(html_escape($setting['optvalue']), $n);

			form_end_row();

			$n++;
		}
	} else {
		form_alternate_row();

		print '<td colspan=4><em>' . __('No Settings Found', 'weathermap') . '</em></td>';

		form_end_row();
	}

	html_end_box();
}

/**
 * Renders the add/edit form for a single global/group/map setting (a
 * name/value 'SET' override pair), pre-populated when editing an
 * existing setting. Called from this script's main request-dispatch
 * switch when action=map_settings_form.
 *
 * @param int $mapid     0 for a global setting, a negative group id for
 *                       a group setting, or a positive map id for a
 *                       map-specific setting.
 * @param int $settingid The weathermap_settings id being edited, or 0
 *                       for a new setting.
 *
 * @return void
 *
 * @global array $config Reserved/declared for parity with other
 *                       functions in this file; not used directly
 *                       here.
 */
function weathermap_map_settings_form($mapid = 0, $settingid = 0) {
	global $config;

	if ($mapid > 0) {
		$name = db_fetch_cell_prepared('SELECT titlecache
			FROM weathermap_maps
			WHERE id = ?',
			[$mapid]);
	} else {
		$name = db_fetch_cell_prepared('SELECT name
			FROM weathermap_groups
			WHERE id = ?',
			[-$mapid]);
	}

	$value = '';

	if ($settingid != 0) {
		$result = db_fetch_assoc_prepared('SELECT *
			FROM weathermap_settings
			WHERE id = ?',
			[$settingid]);

		if (is_array($result) && sizeof($result) > 0) {
			$name  = $result[0]['optname'];
			$value = $result[0]['optvalue'];
		}
	}

	$values_ar = [];

	$field_ar = [
		'mapid' => [
			'friendly_name' => __('Map ID', 'weathermap'),
			'method'        => 'hidden_zero',
			'value'         => $mapid
		],
		'id' => [
			'friendly_name' => __('Setting ID', 'weathermap'),
			'method'        => 'hidden_zero',
			'value'         => $settingid
		],
		'name' => [
			'friendly_name' => __('Name', 'weathermap'),
			'method'        => 'textbox',
			'max_length'    => 128,
			'description'   => __('The name of the map-global SET variable', 'weathermap'),
			'value'         => $name
		],
		'value' => [
			'friendly_name' => __('Value', 'weathermap'),
			'method'        => 'textbox',
			'max_length'    => 128,
			'description'   => __('What to set it to', 'weathermap'),
			'value'         => $value
		]
	];

	$action = __('Edit', 'weathermap');

	if ($settingid == 0) {
		$action = __('Create', 'weathermap');
	}

	if ($mapid == 0) {
		$title = __('Global Setting for all Maps', 'weathermap');
	} elseif ($mapid < 0) {
		$title = __esc('Group Settings [ Group: %s ]', $name, 'weathermap');
	} else {
		$title = __esc('Map Setting [ Weathermap: %s ]', $name, 'weathermap');
	}

	form_start('weathermap-cacti-plugin-mgmt.php');

	html_start_box("$action $title", '100%', false, 3, 'center', '');

	draw_edit_form(['config' => $values_ar, 'fields' => $field_ar]);

	html_end_box();

	form_save_button('weathermap-cacti-plugin-mgmt.php?action=map_settings&id=' . $mapid);
}

/**
 * Creates (or replaces, on a duplicate key) a global/group/map setting
 * row. Called when saving a newly created setting.
 *
 * @param int    $mapid 0 for a global setting, a negative group id for
 *                      a group setting, or a positive map id for a
 *                      map-specific setting.
 * @param string $name  The setting's option name.
 * @param int|string $value The setting's option value.
 *
 * @return void
 */
function weathermap_setting_save($mapid, $name, $value) {
	if ($mapid > 0) {
		db_execute_prepared('REPLACE INTO weathermap_settings
			(mapid, groupid, optname, optvalue)
			VALUES (?, ?, ?, ?)',
			[$mapid, 0, $name, $value]);
	} elseif ($mapid < 0) {
		db_execute_prepared('REPLACE INTO weathermap_settings
			(mapid, groupid, optname, optvalue)
			VALUES (?, ?, ?, ?)',
			[0, -$mapid, $name, $value]);
	} else {
		db_execute_prepared('REPLACE INTO weathermap_settings
			(mapid, groupid, optname, optvalue)
			VALUES (?, ?, ?, ?)',
			[0, 0, $name, $value]);
	}
}

/**
 * Updates an existing global/group/map setting's name/value if it
 * still exists, otherwise inserts it as new. Called when saving an
 * edited setting via weathermap_map_settings_form().
 *
 * @param int    $mapid     0 for a global setting, a negative group id
 *                          for a group setting, or a positive map id
 *                          for a map-specific setting.
 * @param int    $settingid The weathermap_settings id to update.
 * @param string $name      The setting's option name.
 * @param string $value     The setting's option value.
 *
 * @return void
 */
function weathermap_setting_update($mapid, $settingid, $name, $value) {
	if ($mapid > 0) {
		$exists = db_fetch_cell_prepared('SELECT id
			FROM weathermap_settings
			WHERE mapid = ?
			AND id = ?',
			[$mapid, $settingid]);
	} else {
		$exists = db_fetch_cell_prepared('SELECT id
			FROM weathermap_settings
			WHERE groupid = ?
			AND id = ?',
			[-$mapid, $settingid]);
	}

	if ($exists) {
		db_execute_prepared('UPDATE weathermap_settings
			SET optname = ?, optvalue = ?
			WHERE id = ?',
			[$name, $value, $settingid]);
	} else {
		if ($mapid > 0) {
			db_execute_prepared('INSERT INTO weathermap_settings
				(mapid, optname, optvalue)
				VALUES (?, ?, ?)',
				[$mapid, $name, $value]);
		} else {
			db_execute_prepared('INSERT INTO weathermap_settings
				(groupid, optname, optvalue)
				VALUES (?, ?, ?)',
				[-$mapid, $name, $value]);
		}
	}
}

/**
 * Deletes a global/group/map setting row. Called from the settings
 * list's delete action.
 *
 * @param int $mapid     0 for a global setting, a negative group id for
 *                       a group setting, or a positive map id for a
 *                       map-specific setting.
 * @param int $settingid The weathermap_settings id to delete.
 *
 * @return void
 */
function weathermap_setting_delete($mapid, $settingid) {
	if ($mapid > 0) {
		db_execute_prepared('DELETE FROM weathermap_settings
			WHERE id = ?
			AND mapid = ?',
			[$settingid, $mapid]);
	} else {
		db_execute_prepared('DELETE FROM weathermap_settings
			WHERE id = ?
			AND groupid = ?',
			[$settingid, -$mapid]);
	}
}

/**
 * Renders the 'change group' form for a map: a dropdown of existing
 * groups (pre-selecting the map's current group) plus a link to the
 * group management page. Called from this script's main
 * request-dispatch switch when action=chgroup.
 *
 * @param int $id The weathermap_maps id whose group is being changed.
 *
 * @return void
 */
function weathermap_chgroup($id) {
	$title = db_fetch_cell_prepared('SELECT titlecache
		FROM weathermap_maps
		WHERE id = ?',
		[$id]);

	$curgroup = db_fetch_cell_prepared('SELECT group_id
		FROM weathermap_maps
		WHERE id = ?',
		[$id]);

	$n = 0;

	form_start('weathermap-cacti-plugin-mgmt.php');

	print "<input type=hidden name='map_id' value='" . $id . "'>";
	print "<input type=hidden name='action' value='chgroup_update'>";

	html_start_box(__esc('Edit Map Group for Weathermap [ %s ]', $title, 'weathermap'), '100%', false, 3, 'center', '');

	// html_header(["Group Name", ""]);
	form_alternate_row();

	print '<td><b>' . __('Choose an existing Group', 'weathermap') . '</b>&nbsp;&nbsp;<select name="new_group">';

	$results = db_fetch_assoc('SELECT *
		FROM weathermap_groups
		ORDER BY sortorder');

	foreach ($results as $grp) {
		print '<option ';

		if ($grp['id'] == $curgroup) {
			print ' selected ';
		}

		print 'value=' . $grp['id'] . '>' . html_escape($grp['name']) . '</option>';
	}

	print '</select>';
	print '<button type="submit">' . __esc('Change Group', 'weathermap') . '</button>';
	print '</td>';
	print '</tr>';
	print '<tr><td></td></tr>';

	print '<tr><td><p>' . __('Or Create a New Group using the %s Group Management interface %s', '<a class="pic linkEditMain" href="weathermap-cacti-plugin-mgmt.php?action=groupadmin">' , '</a>', 'weathermap') . '</p></td></tr>';

	html_end_box();

	weathermap_back_to();

	form_end();
}

/**
 * Renders the add/edit form for a single map group (just a name
 * field). Called from this script's main request-dispatch switch when
 * action=group_form.
 *
 * @param int $id The weathermap_groups id to edit, or 0 to add a new
 *                group.
 *
 * @return void
 *
 * @global array $config Reserved/declared for parity with other
 *                       functions in this file; not used directly
 *                       here.
 */
function weathermap_group_form($id = 0) {
	global $config;

	$grouptext = '';

	// if id==0, it's an Add, otherwise it's an editor.
	if ($id == 0) {
		$header = __('Adding a Group', 'weathermap');
	} else {
		$grouptext = db_fetch_cell_prepared('SELECT name
			FROM weathermap_groups
			WHERE id = ?',
			[$id]);

		$header = __esc('Editing Group: %s', $grouptext, 'weathermap');
	}

	html_start_box($header, '100%', false, 3, 'center', '');

	print '<tr><td>';

	form_start('weathermap-cacti-plugin-mgmt.php');

	print '<input type="hidden" name="action" value="group_update">';

	print __('Group Name:', 'weathermap') . '<input class="ui-state-default ui-corner-all" size="40" name="gname" value="' . html_escape($grouptext) . '"/>';

	if ($id > 0) {
		print '<input type="hidden" name="id" value="' . $id . '" />';
		print __('Group Name:', 'weathermap') . '<button type="submit">' . __esc('Update', 'weathermap') . '</button>';
	} else {
		print '<button type="submit">' . __esc('Add', 'weathermap') . '</button>';
	}

	form_end();

	print '</td></tr>';

	html_end_box();
}

/**
 * Renders the map group management list page: a table of groups with
 * reorder/edit/delete actions. Called from this script's main
 * request-dispatch switch when action=groupadmin.
 *
 * @return void
 *
 * @global array $config Reserved/declared for parity with other
 *                       functions in this file; not used directly
 *                       here.
 */
function weathermap_group_editor() {
	global $config;

	html_start_box(__('Edit Map Groups', 'weathermap'), '100%', false, 3, 'center', 'weathermap-cacti-plugin-mgmt.php?action=group_form&id=0');

	html_header([__('Actions', 'weathermap'), __('Group Name', 'weathermap'), __('Settings', 'weathermap'), __('Sort Order', 'weathermap')], 2);

	$groups = db_fetch_assoc('SELECT * FROM weathermap_groups ORDER BY sortorder');

	$n = 0;

	if (cacti_sizeof($groups)) {
		foreach ($groups as $group) {
			form_alternate_row();

			$tip    = __esc('Rename this Group', 'weathermap');
			$url    = html_escape('weathermap-cacti-plugin-mgmt.php?action=group_form&id=' . $group['id']);
			$value  = '<i class="fas fa-wrench"></i>';
			$action = "<a class='pic' href='#' data-id='{$group['id']}' data-href='$url' title='$tip' data-name='" . html_escape($group['name']) . "'>$value</a>";

			form_selectable_cell($action, $n);

			form_selectable_cell(html_escape($group['name']), $group['id']);

			$tip    = __('Edit Group Settings', 'weathermap');
			$url    = html_escape('weathermap-cacti-plugin-mgmt.php?action=map_settings&id=-' . $group['id']);

			$setting_count = db_fetch_cell_prepared('SELECT COUNT(*)
				FROM weathermap_settings
				WHERE mapid = 0
				AND groupid = ?',
				[$group['id']]);

			if ($setting_count > 0) {
				$value = __('%d Specials', $setting_count, 'weathermap');
			} else {
				$value = __('Standard', 'weathermap');
			}

			$action = "<a class='pic linkEditMain' href='$url' title='$tip'>$value</a>";

			form_selectable_cell($action, $n);

			$tip     = __esc('Move Group Up', 'weathermap');
			$url     = html_escape('weathermap-cacti-plugin-mgmt.php?action=move_group_up&id=' . $group['id']);
			$value   = '<i class="fa fa-caret-up moveArrow"></i>';

			$action  = "<a class='pic wmPostAction' href='$url' title='$tip'>$value</a>";

			$tip     = __esc('Move Group Down', 'weathermap');
			$url     = html_escape('weathermap-cacti-plugin-mgmt.php?action=move_group_down&id=' . $group['id']);
			$value   = '<i class="fa fa-caret-down moveArrow"></i>';

			$action .= "<a class='pic wmPostAction' href='$url' title='$tip'>$value</a>";

			form_selectable_cell($action, $n);

			$tip    = __esc('Remove this definition from this Map', 'weathermap');
			$url    = html_escape('weathermap-cacti-plugin-mgmt.php?action=groupadmin_delete&id=' . $group['id']);
			$value  = '';

			$action = "<a class='pic delete deleteMarker fa fa-times wmPostAction' href='$url' title='$tip'>$value</a>";

			form_selectable_cell($action, $n, '', 'right');

			form_end_row();

			$n++;
		}
	} else {
		print '<tr>';
		print '<td colspan="2">' . __('No Groups are defined', 'weathermap') . '</td>';
		print '</tr>';
	}

	html_end_box();

	weathermap_back_to();

	print "<div id='rename_dialog' title='" . __esc('Rename Weathermap Group', 'weathermap') . "' style='display:none;'>
		<p class='validateTips'>" . __('Enter a new name for the Weathermap Group.', 'weathermap') . "</p>
		<form id='renameform'>
			<fieldset>
				<label for='name'>" . __('New Group Name', 'weathermap') . "</label><br><br>
				<input type='text' name='rname' id='rname' value='' size='30' class='text ui-widget-content ui-corner-all'>
				<br><br>
				<div class='right'>
      				<input type='hidden' name='rid' id='rid' value=''>
					<button type='button' id='cancel'>" . __esc('Cancel', 'weathermap') . "</button>
					<button type='submit' id='rename'>" . __esc('Rename', 'weathermap') . "</button>
				</div>
			</fieldset>
		</form>
	</div>";

	?>
	<script type='text/javascript' <?php print plugin_weathermap_csp_nonce(); ?>>
	$(function() {
		$('.fa-wrench').on('click', function(event) {
			event.preventDefault();
			event.stopPropagation();

			var id    = $(this).closest('a').attr('data-id');
			var title = $(this).closest('a').attr('data-name');

			$('#renameform').on('submit', function(event) {
				event.preventDefault();
				event.stopPropagation();

				if ($('#rname').val() != '') {
					$('#rename_dialog').dialog('close');

					$.post('weathermap-cacti-plugin-mgmt.php', {
						action: 'group_update',
						id: $('#rid').val(),
						gname: $('#rname').val(),
						__csrf_magic: csrfMagicToken
					}, function() {
						loadPageNoHeader('weathermap-cacti-plugin-mgmt.php?action=groupadmin&header=false');
					});
				} else {
					loadPageNoHeader('weathermap-cacti-plugin-mgmt.php?action=groupadmin&header=false');
				}
			});

			$('#rname').val(title);
			$('#rid').val(id);

			$('#rename_dialog').dialog({
				autoOpen: true,
				width: 350,
				height: 'auto',
				resizeable: false,
				open: function(event, ui) {
					$('#rename').focus();
				}
			});
		});
	});
	</script>
	<?php
}

/**
 * Creates a new map group, appended to the end of the sort order.
 * Called from the group editor's 'add' form submission.
 *
 * @param string $newname The new group's name.
 *
 * @return void
 */
function weathermap_group_create($newname) {
	$sortorder = db_fetch_cell_prepared('SELECT MAX(sortorder)+1
		FROM weathermap_groups');

	db_execute_prepared('INSERT INTO weathermap_groups
		(name, sortorder)
		VALUES (?, ?)',
		[$newname, $sortorder]);
}

/**
 * Renames an existing map group. Called from the group editor's 'edit'
 * form submission.
 *
 * @param int    $id      The weathermap_groups id to rename.
 * @param string $newname The group's new name.
 *
 * @return void
 */
function weathermap_group_update($id, $newname) {
	db_execute_prepared('UPDATE weathermap_groups
		SET name = ?
		WHERE id = ?',
		[$newname, $id]);
}

/**
 * Deletes a map group, first reassigning any maps still in it to
 * another existing group so no maps are left orphaned. Refuses to
 * delete the last remaining group, since there would be no valid
 * fallback group to reassign its maps to. Called from the group
 * editor's 'delete' action.
 *
 * @param int $id The weathermap_groups id to delete.
 *
 * @return void
 */
function weathermap_group_delete($id) {
	$newid = db_fetch_cell_prepared('SELECT MIN(id)
		FROM weathermap_groups
		WHERE id != ?',
		[$id]);

	if (empty($newid)) {
		raise_message('group_delete', __('Unable to delete the last remaining Map Group.', 'weathermap'), MESSAGE_LEVEL_ERROR);

		return;
	}

	// move any maps out of this group into a still-existing one
	db_execute_prepared('UPDATE weathermap_maps
		SET group_id = ?
		WHERE group_id= ?',
		[$newid, $id]);

	// then delete the group
	db_execute_prepared('DELETE FROM weathermap_groups
		WHERE id = ?',
		[$id]);
}

/**
 * Send links marked wmPostAction as a POST with the CSRF token. The actions
 * they trigger change state, so the dispatcher refuses them over GET. The
 * listener runs in the capture phase so it takes the click before Cacti's
 * own link handler turns it into a GET page load.
 * @return void
 */
function wm_mgmt_post_script() {
	?>
	<script type='text/javascript' <?php print plugin_weathermap_csp_nonce(); ?>>
	if (!window.wmPostActionBound) {
		window.wmPostActionBound = true;

		document.addEventListener('click', function(event) {
			var link = event.target.closest ? event.target.closest('a.wmPostAction') : null;

			if (!link) {
				return;
			}

			event.preventDefault();
			event.stopPropagation();

			var url  = new URL(link.getAttribute('href'), window.location.href);
			var form = $('<form>', {method: 'post', action: url.pathname});

			url.searchParams.forEach(function(value, name) {
				form.append($('<input>', {type: 'hidden', name: name, value: value}));
			});

			form.append($('<input>', {type: 'hidden', name: '__csrf_magic', value: csrfMagicToken}));
			form.appendTo(document.body)[0].submit();
		}, true);
	}
	</script>
	<?php
}

/**
 * Creates a new blank (or copied-from-source) map config file on disk
 * using the WeatherMap engine's own config writer, guarding against
 * overwriting an existing file. Called from the map editor's 'new map'
 * action.
 *
 * @param string $mapfile       The new map's config filename (bare or
 *                             full path) to create.
 * @param string $sourcemapfile Optional existing config file to copy
 *                             settings from instead of creating a blank
 *                             map.
 * @param string $title         Optional display title for the new map.
 *
 * @return void
 *
 * @global string $weathermap_confdir The configured path to the
 *                                    weathermap configs directory.
 */
function newMap($mapfile, $sourcemapfile = '', $title = '') {
	global $weathermap_confdir;

	require_once __DIR__ . '/lib/editor.inc.php';

	$title = is_string($title) ? wm_editor_sanitize_string(trim(preg_replace('/[\x00-\x1f\x7f]/', ' ', $title))) : '';

	// fgets(..., 4096) must read the complete TITLE line, including its newline.
	if (strlen($title) > 4088) {
		raise_message('map_message', __esc('Map title is too long. Use at most 4088 bytes after escaping.', 'weathermap'), MESSAGE_LEVEL_ERROR);
		return;
	}

	// New maps and their sources always live in the config directory.
	$name = clean_up_name(basename((string) $mapfile, '.conf'));

	// A name with no usable characters would otherwise create the hidden file .conf.
	if ($name === '') {
		raise_message('map_message', __('You must include a Map File name to Create', 'weathermap'), MESSAGE_LEVEL_ERROR);
		return;
	}

	$mapfile = $weathermap_confdir . '/' . $name . '.conf';

	if ($sourcemapfile != '') {
		$sourcemapfile = $weathermap_confdir . '/' . basename($sourcemapfile);
	}

	if (file_exists($mapfile)) {
		raise_message('map_message', __('The New Map File name %s already exists!', basename($mapfile), 'weathermap'), MESSAGE_LEVEL_ERROR);
	} else {
		$map = new WeatherMap;

		$map->context = 'editor';

		if ($sourcemapfile == '') {
			require_once __DIR__ . '/lib/editor.new-map-preset.php';
			wm_new_map_preset($map);
		}

		if ($sourcemapfile != '') {
			if (file_exists($sourcemapfile) && is_readable($sourcemapfile)) {
				if (!$map->ReadConfig($sourcemapfile) || !is_string($map->config_revision)) {
					raise_message('map_message', __('The Source Map File name is not readable or does not exist!', 'weathermap'), MESSAGE_LEVEL_ERROR);
					return;
				}
				if ($title !== '') {
					$map->title = $title;
				}
				if (!$map->WriteConfig($mapfile, true)) {
					raise_message('map_message', __('Could not save the map configuration.', 'weathermap'), MESSAGE_LEVEL_ERROR);
					return;
				}
				raise_message('map_message', __('New Map file %s created from %s', basename($mapfile), basename($sourcemapfile), 'weathermap'), MESSAGE_LEVEL_INFO);
			} else {
				raise_message('map_message', __('The Source Map File name is not readable or does not exist!', 'weathermap'), MESSAGE_LEVEL_ERROR);
			}
		} else {
			if ($title !== '') {
				$map->title = $title;
			}
			if (!$map->WriteConfig($mapfile, true)) {
				raise_message('map_message', __('Could not save the map configuration.', 'weathermap'), MESSAGE_LEVEL_ERROR);
				return;
			}
			raise_message('map_message', __('New Map file %s created.', basename($mapfile), 'weathermap'), MESSAGE_LEVEL_INFO);
		}
	}
}
