<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group, Howard Jones                   |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/**
 * Return the font families bundled with the plugin.
 *
 * @return array<string, string>
 */
function wm_comment_font_names() {
	return [
		'Vera.ttf'     => 'Vera Sans', 'VeraBd.ttf' => 'Vera Sans Bold',
		'VeraIt.ttf'   => 'Vera Sans Italic', 'VeraBI.ttf' => 'Vera Sans Bold Italic',
		'VeraMono.ttf' => 'Vera Sans Mono', 'VeraMoBd.ttf' => 'Vera Sans Mono Bold',
		'VeraMoIt.ttf' => 'Vera Sans Mono Italic', 'VeraMoBI.ttf' => 'Vera Sans Mono Bold Italic',
		'VeraSe.ttf'   => 'Vera Serif', 'VeraSeBd.ttf' => 'Vera Serif Bold',
	];
}
/**
 * Describe a registered font for the editor.
 *
 * @param int    $number
 * @param WMFont $font
 *
 * @return string
 */
function wm_editor_font_label($number, $font) {
	if ($font->type === 'truetype') {
		$names = wm_comment_font_names();
		$file  = basename($font->file);

		return __('%s — %s pt (font %s)', $names[$file] ?? $file, $font->size, $number, 'weathermap');
	}

	return $number . ' (' . $font->type . ')';
}
/**
 * Return the predefined link comment colours.
 *
 * @return array<string, string>
 */
function wm_comment_colour_choices() {
	return [
		'0 0 255'  => __('Blue (#0000FF)', 'weathermap'), '0 51 102' => __('Dark blue (#003366)', 'weathermap'),
		'0 64 192' => __('Royal blue (#0040C0)', 'weathermap'), '0 112 112' => __('Teal (#007070)', 'weathermap'),
		'0 128 0'  => __('Green (#008000)', 'weathermap'), '128 0 192' => __('Purple (#8000C0)', 'weathermap'),
		'192 0 0'  => __('Red (#C00000)', 'weathermap'), '51 51 51' => __('Charcoal (#333333)', 'weathermap'),
		'0 0 0'    => __('Black (#000000)', 'weathermap'), '255 255 255' => __('White (#FFFFFF)', 'weathermap'),
		'contrast' => __('Automatic contrast with link colour', 'weathermap'),
	];
}
/**
 * Render registered and bundled font choices without duplicates.
 *
 * @param WeatherMap $map
 * @param int        $current
 *
 * @return string
 */
function wm_style_font_options($map, $current) {
	$out     = '';
	$bundled = [];
	$matches = [];

	if (function_exists('imagettfbbox')) {
		foreach (wm_comment_font_names() as $file => $name) {
			$path = __DIR__ . '/../docs/example/' . $file;

			if (!is_readable($path)) {
				continue;
			}
			$hash = sha1_file($path);

			foreach ([9, 11, 13] as $size) {
				$key           = $hash . ':' . $size;
				$bundled[$key] = ['value' => 'bundled:' . $file . ':' . $size, 'label' => __('%s — %s pt', $name, $size, 'weathermap')];
			}
		}
	}

	foreach ($map->fonts as $number => $font) {
		$key = $font->type === 'truetype' && is_readable(wm_font_file($font->file, $map->configfile)) ? sha1_file(wm_font_file($font->file, $map->configfile)) . ':' . $font->size : '';

		if (isset($bundled[$key])) {
			if (!isset($matches[$key]) || $current == $number) {
				$matches[$key] = $number;
			}

			continue;
		}
		$out .= '<option value="' . (int)$number . '"' . ($current == $number ? ' selected' : '') . '>' . html_escape(wm_editor_font_label($number, $font)) . '</option>';
	}

	if ($bundled) {
		$out .= '<optgroup label="' . html_escape(__('Bundled fonts', 'weathermap')) . '">';

		foreach ($bundled as $key => $choice) {
			$value    = $matches[$key] ?? $choice['value'];
			$selected = isset($matches[$key]) && $current == $matches[$key];
			$out .= '<option value="' . html_escape((string)$value) . '"' . ($selected ? ' selected' : '') . ($choice['value'] === 'bundled:Vera.ttf:9' ? ' data-wm-note-default="1"' : '') . '>' . html_escape($choice['label']) . '</option>';
		}
		$out .= '</optgroup>';
	}

	return $out;
}
/**
 * Render a font selector for map style defaults.
 *
 * @param WeatherMap $map
 * @param string     $name
 * @param int        $current
 *
 * @return string
 */
function wm_style_font_select($map, $name, $current) {
	return '<select class="fontcombo" name="' . html_escape($name) . '" id="' . html_escape($name) . '">' . wm_style_font_options($map, $current) . '</select>';
}
/**
 * Render the link comment font, placement and curve controls.
 *
 * @param WeatherMap $map
 *
 * @return string
 */
function wm_comment_style_fields($map) {
	$current = $map->links['DEFAULT']->commentfont;
	$out     = '<tr><td><label for="mapstyle_commentfont">' . html_escape(__('Link Comment Font', 'weathermap')) . '</label></td><td><select class="fontcombo" name="mapstyle_commentfont" id="mapstyle_commentfont">';
	$out .= wm_style_font_options($map, $current);
	$out .= '</select></td></tr>';
	$out .= '<tr><td><label for="mapstyle_commentstyle">' . html_escape(__('Link Comment Style', 'weathermap')) . '</label></td><td><select name="mapstyle_commentstyle" id="mapstyle_commentstyle">';
	foreach (['edge' => __('Edge', 'weathermap'), 'center' => __('Centre', 'weathermap')] as $value => $label) {
		$out .= '<option value="' . $value . '"' . ($map->links['DEFAULT']->commentstyle === $value ? ' selected' : '') . '>' . html_escape($label) . '</option>';
	}
	$out .= '</select><br><small>' . html_escape(__('Edge places comments beside the link; Centre places them over the arrow.', 'weathermap')) . '</small></td></tr>';

	$out .= '<tr><td><label for="mapstyle_commentcurve">' . html_escape(__('Link Comments', 'weathermap')) . '</label></td><td><label><input type="checkbox" name="mapstyle_commentcurve" id="mapstyle_commentcurve" value="1"' . (!empty($map->links['DEFAULT']->commentcurve) ? ' checked' : '') . '> ' . html_escape(__('Follow link curve', 'weathermap')) . '</label><br><small>' . html_escape(__('Uses a TrueType font. Tight bends or text longer than the link use straight text.', 'weathermap')) . '</small></td></tr>';


	return $out;
}
/**
 * Validate a font selection and register a bundled font when needed.
 *
 * @param WeatherMap $map
 * @param mixed      $value
 *
 * @return int|null
 */
function wm_comment_resolve_font($map, $value) {
	if (!is_string($value)) {
		return null;
	}

	if (ctype_digit($value) && isset($map->fonts[(int)$value])) {
		return (int)$value;
	}

	if (!preg_match('/^bundled:([A-Za-z0-9]+\.ttf):(9|11|13)$/D', $value, $m) || !isset(wm_comment_font_names()[$m[1]]) || !function_exists('imagettfbbox')) {
		return null;
	}
	$file = realpath(__DIR__ . '/../docs/example/' . $m[1]);

	if ($file === false || !is_readable($file)) {
		return null;
	}
	$bounds = imagettfbbox((int)$m[2], 0, $file, '1G');

	if (!is_array($bounds)) {
		return null;
	}

	foreach ($map->fonts as $number => $font) {
		if ($font->type === 'truetype' && realpath(wm_font_file($font->file, $map->configfile)) === $file && (int)$font->size === (int)$m[2]) {
			return (int)$number;
		}
	}
	$number = 100;

	while (isset($map->fonts[$number])) {
		$number++;
	}
	$font                = new WMFont();
	$font->type          = 'truetype';
	$font->file          = 'docs/example/' . $m[1];
	$font->size          = (int)$m[2];
	$map->fonts[$number] = $font;

	return $number;
}
/**
 * Validate an RGB colour or the contrast sentinel.
 *
 * @param mixed $value
 *
 * @return array<int, int>|null
 */
function wm_comment_resolve_colour($value) {
	if ($value === 'contrast') {
		return [-3, -3, -3];
	}

	if (!is_string($value) || !preg_match('/^(\d{1,3}) (\d{1,3}) (\d{1,3})$/D', $value, $m)) {
		return null;
	}
	$rgb = [(int)$m[1], (int)$m[2], (int)$m[3]];

	return max($rgb) <= 255 ? $rgb : null;
}
/**
 * Update links matching the previous default while preserving different styles.
 *
 * @param WeatherMap $map
 * @param string     $field
 * @param mixed      $new
 *
 * @return void
 */
function wm_comment_update_default($map, $field, $new) {
	if ($new === null) {
		return;
	}
	// New layout controls follow templates; retain established font/colour behaviour.
	if (in_array($field, ['commentstyle', 'width'], true)) {
		$marker = $field === 'commentstyle' ? 'editor_commentstyle_override' : null;
		wm_link_propagate_defaults($map, [$field => $new], $marker);
		return;
	}
	$old = $map->links['DEFAULT']->$field;

	if ($new == $old) {
		return;
	}

	foreach ($map->links as $name => $link) {
		if ($name === ':: DEFAULT ::' || ($name !== 'DEFAULT' && $link->defined_in !== $map->configfile)) {
			continue;
		}

		if ($old == $link->$field) {
			$link->$field = $new;
		}
	}
}
/**
 * Follow changed template relationships, comparing values before any mutation.
 * Included templates and explicit overrides stop propagation down their branch.
 */
function wm_link_propagate_defaults($map, $values, $marker = null) {
	$previous = [];
	$children = [];
	foreach ($map->links as $name => $link) {
		$children[$link->template ?? 'DEFAULT'][] = $name;
		foreach ($values as $field => $value) {
			$previous[$name][$field] = $link->$field;
		}
	}
	if ($previous['DEFAULT'] == $values) return;

	$pending = ['DEFAULT'];
	$changed = ['DEFAULT' => true];
	for ($i = 0; $i < count($pending); $i++) {
		$parent = $pending[$i];
		foreach ($values as $field => $value) {
			$map->links[$parent]->$field = $value;
		}
		foreach ($children[$parent] ?? [] as $name) {
			$link = $map->links[$name];
			$inherits = $previous[$name] == $previous[$parent] && ($marker === null || empty($link->hints[$marker]));
			if (isset($changed[$name]) || $name === ':: DEFAULT ::' || $link->defined_in !== $map->configfile || !$inherits) continue;
			$changed[$name] = true;
			$pending[] = $name;
		}
	}
}

/**
 * Apply validated link comment style defaults.
 *
 * @param WeatherMap $map
 * @param mixed      $font
 * @param mixed      $colour
 * @param mixed      $curve
 * @param mixed      $style
 *
 * @return void
 */
function wm_comment_apply_style($map, $font, $colour, $curve = null, $style = null) {
	if (in_array($style, ['edge', 'center'], true)) {
		wm_comment_update_default($map, 'commentstyle', $style);
	}
	if ($curve === '0' || $curve === '1') {
		wm_comment_update_default($map, 'commentcurve', (int)$curve);
	}
	wm_comment_update_default($map, 'commentfont', wm_comment_resolve_font($map, $font));
	wm_comment_update_default($map, 'commentfontcolour', wm_comment_resolve_colour($colour));
}

/** Render the map-wide traffic-label positions. */
function wm_link_position_fields($map) {
	$link = $map->links['DEFAULT'];
	return '<tr><td>' . html_escape(__('Traffic Label Positions', 'weathermap')) . '</td><td>' . wm_link_position_inputs('mapstyle', $link->labeloffset_in, $link->labeloffset_out) . '<br><small>' . html_escape(__('Positions along the link: 0% is the first node and 100% is the second. These move the traffic labels, not the comments.', 'weathermap')) . '</small></td></tr>';
}

/** Render labelled IN/OUT percentage inputs without rounding custom values. */
function wm_link_position_inputs($prefix, $in, $out) {
	$html = '';
	foreach (['in' => $in, 'out' => $out] as $direction => $value) {
		$id = $prefix . '_labelpos' . $direction;
		$label = $direction === 'in' ? __('IN', 'weathermap') : __('OUT', 'weathermap');
		$html .= '<label for="' . $id . '">' . html_escape($label) . '</label> <input class="ui-state-default ui-corner-all" type="number" min="0" max="100" step="1" name="' . $id . '" id="' . $id . '" value="' . (int)$value . '" style="width: 5em;">% ';
	}
	return $html;
}

/** Render per-link controls; the editor moves the position row into Advanced. */
function wm_link_override_fields() {
	$html = '<tr><td><label for="link_commentstyle">' . html_escape(__('Comment Style', 'weathermap')) . '</label></td><td><select id="link_commentstyle" name="link_commentstyle">';
	foreach (['default' => __('Use map default', 'weathermap'), 'edge' => __('Edge', 'weathermap'), 'center' => __('Centre', 'weathermap')] as $value => $label) {
		$html .= '<option value="' . $value . '">' . html_escape($label) . '</option>';
	}
	$html .= '</select><br><small>' . html_escape(__('Edge places comments beside the link; Centre places them over the arrow.', 'weathermap')) . '</small></td></tr>';
	$html .= '<tr><td><label for="link_labelposmode">' . html_escape(__('Traffic Label Positions', 'weathermap')) . '</label></td><td><select id="link_labelposmode" name="link_labelposmode"><option value="default">' . html_escape(__('Use map default', 'weathermap')) . '</option><option value="custom">' . html_escape(__('Custom positions', 'weathermap')) . '</option></select><br>' . wm_link_position_inputs('link', 75, 25) . '<br><small>' . html_escape(__('Positions along the link: 0% is the first node and 100% is the second. These move the traffic labels, not the comments.', 'weathermap')) . '</small></td></tr>';
	return $html;
}

/** Only whole percentages accepted by BWLABELPOS are valid. */
function wm_link_valid_position($value) {
	return (is_int($value) || is_string($value)) && preg_match('/^\d{1,3}$/D', (string)$value) && (int)$value <= 100;
}

/** Update matching root defaults as a pair, preserving custom or included links. */
function wm_link_apply_default_positions($map, $in, $out) {
	if (!wm_link_valid_position($in) || !wm_link_valid_position($out)) return;
	wm_link_propagate_defaults($map, ['labeloffset_in' => (int)$in, 'labeloffset_out' => (int)$out], 'editor_labelpos_override');
}

/** Apply validated per-link overrides, or restore the inherited template values. */
function wm_link_apply_overrides($map, $link, $style, $mode, $in, $out) {
	// Named templates retain their inheritance when restoring defaults.
	$base = $map->links[$link->template];
	if ($style === 'default') {
		$link->commentstyle = $base->commentstyle;
		unset($link->hints['editor_commentstyle_override']);
	} elseif (in_array($style, ['edge', 'center'], true)) {
		$link->commentstyle = $style;
		$link->add_hint('editor_commentstyle_override', '1');
	}
	if ($mode === 'default') {
		$link->labeloffset_in = $base->labeloffset_in;
		$link->labeloffset_out = $base->labeloffset_out;
		unset($link->hints['editor_labelpos_override']);
	} elseif ($mode === 'custom' && wm_link_valid_position($in) && wm_link_valid_position($out)) {
		$link->labeloffset_in = (int)$in;
		$link->labeloffset_out = (int)$out;
		$link->add_hint('editor_labelpos_override', '1');
	}
}
