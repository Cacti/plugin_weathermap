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

chdir(dirname(__DIR__, 3));
include('./include/cli_check.php');

global $config;
include_once('./plugins/weathermap/lib/WeatherMap.class.php');

$cacti_base = $config['base_path'];

$reverse      = false;
$inputfile    = '';
$outputfile   = '';
$converted    = 0;
$candidates   = 0;
$totaltargets = 0;

$shortopts = 'VvHh';
$longopts  = [
	'input:',
	'output:',
	'reverse',
	'debug',
	'help',
	'version',
];

$options = getopt($shortopts, $longopts);

if (cacti_sizeof($options)) {
	foreach ($options as $arg => $value) {
		switch ($arg) {
			case 'debug':
				$weathermap_debugging = true;

				break;
			case 'input':
				$inputfile = (string) (is_array($value) ? end($value) : $value);

				break;
			case 'output':
				$outputfile = (string) (is_array($value) ? end($value) : $value);

				break;
			case 'reverse':
				$reverse = true;

				break;
			case 'help':
			case 'H':
			case 'h':
				display_help();

				exit();
			case 'version':
			case 'V':
			case 'v':
				display_version();

				exit();
			default:
				print 'ERROR: Invalid Parameter ' . $arg . PHP_EOL . PHP_EOL;

				display_help();

				exit(1);
		}
	}
}

if ($inputfile == '' || $outputfile == '') {
	print 'FATAL: You must specify an input and output file.' . PHP_EOL;
	display_help();
	exit(1);
}

$map = new WeatherMap;

$map->context  = 'cacti';
$map->rrdtool  = read_config_option('path_rrdtool');

print "Reading config from $inputfile" . PHP_EOL;

if (!weathermap_read_input_map($map, $inputfile)) {
	exit(1);
}

$map->DatasourceInit();
$map->ProcessTargets();

$allitems = $map->buildAllItemsList();

foreach ($allitems as $myobj) {
	$type = $myobj->my_type();

	$name = $myobj->name;
	wm_debug("ReadData for $type $name:");

	if (($type == 'LINK' && isset($myobj->a)) || ($type == 'NODE' && !is_null($myobj->x))) {
		if (count($myobj->targets) > 0) {
			$totaltargets++;
			$tindex = 0;

			foreach ($myobj->targets as $target) {
				wm_debug('ReadData: New Target: ' . $target[4]);

				$targetstring = $target[0];
				$multiply     = $target[1];
				$rrdfile      = '';
				$new_target   = '';

				// Element 5 is missing when no data source could take the target.
				$datasource = $target[5] ?? '';

				if ($reverse && $datasource == 'WeatherMapDataSource_dsstats') {
					$candidates++;

					$new_target = convert_dsstats_target($targetstring, $multiply, (string) $map->get_hint('dsstats_default_type'));
				} elseif (!$reverse && $datasource == 'WeatherMapDataSource_rrd') {
					$candidates++;

					// list($in,$out,$datatime) =  $map->plugins['data'][ $target[5] ]->ReadData($targetstring, $map, $myobj);
					wm_debug("ConvertDS: $targetstring is a candidate for conversion.");

					$rrdfile      = $targetstring;
					$multiplier   = 8;
					$dsnames[IN]  = 'traffic_in';
					$dsnames[OUT] = 'traffic_out';

					if (preg_match('/^(.*\.rrd):([\-a-zA-Z0-9_]+):([\-a-zA-Z0-9_]+)$/', $targetstring, $matches)) {
						$rrdfile = $matches[1];

						$dsnames[IN]  = $matches[2];
						$dsnames[OUT] = $matches[3];

						wm_debug('ConvertDS: Special DS names seen (' . $dsnames[IN] . ' and ' . $dsnames[OUT] . ')');
					}

					if (preg_match('/^rrd:(.*)/', $rrdfile, $matches)) {
						$rrdfile = $matches[1];
					}

					if (preg_match('/^gauge:(.*)/', $rrdfile, $matches)) {
						$rrdfile    = $matches[1];
						$multiplier = 1;
					}

					if (preg_match('/^scale:([+-]?\d*\.?\d*):(.*)/', $rrdfile, $matches)) {
						$rrdfile    = $matches[2];
						$multiplier = $matches[1];
					}

					$path_rra   = $config['rra_path'];
					$db_rrdname = (string) $rrdfile;
					$db_rrdname = str_replace($path_rra, '<path_rra>', $db_rrdname);

					// special case for relative paths
					$db_rrdname = str_replace('../../rra', '<path_rra>', $db_rrdname);

					if ($db_rrdname != $rrdfile) {
						wm_debug("ConvertDS: Looking for $db_rrdname in the database.");

						$results = db_fetch_row_prepared('SELECT DISTINCT dtd.local_data_id
							FROM data_template_data AS dtd
							INNER JOIN data_template_rrd AS dtr
							ON dtd.local_data_id = dtr.local_data_id
							AND dtd.data_source_path = ?',
							[$db_rrdname]);

						if (cacti_sizeof($results)) {
							// Name the type when the map reads averages or peaks from a target without one.
							$new_target = sprintf('dsstats:%s%d:%s:%s', reads_current_value($map->get_hint('dsstats_default_type')) ? '' : 'last:', $results['local_data_id'], $dsnames[IN], $dsnames[OUT]);

							$m = $multiply * $multiplier;

							if ($m == -1) {
								$new_target = '-' . $new_target;
							} elseif ($m != 1) {
								$new_target = format_multiplier($m) . '*' . $new_target;
							}
						} else {
							wm_warn("ConvertDS: Failed to find a match for $db_rrdname - can't convert to DSStats.");
						}
					} else {
						wm_warn("ConvertDS: $rrdfile doesn't match with $path_rra - not bothering to look in the database.");
					}
				}

				if ($new_target != '') {
					wm_debug("ConvertDS: Converting to $new_target");
					$converted++;

					if ($type == 'NODE') {
						$map->nodes[$name]->targets[$tindex][4] = $new_target;
					}

					if ($type == 'LINK') {
						$map->links[$name]->targets[$tindex][4] = $new_target;
					}
				}

				$tindex++;
			}

			wm_debug("ReadData complete for $type $name");
		} else {
			wm_debug("ReadData: No targets for $type $name");
		}
	} else {
		wm_debug("ReadData: Skipping $type $name that looks like a template.");
	}
}

if (!$map->WriteConfig($outputfile)) {
	fwrite(STDERR, "Could not write configuration to " . $outputfile . PHP_EOL);
	exit(1);
}

print "Wrote new config to $outputfile" . PHP_EOL;

print "$totaltargets targets, $candidates " . ($reverse ? 'DSStats' : 'rrd') . "-based targets, $converted were actually converted." . PHP_EOL;

/**
 * Tell the DSStats types for the current value from averages and peaks.
 *
 * @param mixed $type The type in a target or the map's dsstats_default_type setting.
 *
 * @return bool
 */
function reads_current_value($type) {
	return in_array((string) $type, ['', 'last', 'wm'], true);
}

/**
 * Build the RRDtool target that reads the same value as a DSStats target.
 *
 * @param string    $target       DSStats target without its multiplier.
 * @param int|float $multiplier   The multiplier of the target.
 * @param string    $default_type The map's dsstats_default_type setting.
 *
 * @return string The new target, or an empty string when there is none.
 */
function convert_dsstats_target($target, $multiplier, $default_type) {
	global $config;

	// The DSStats reader has recognised the target, so it has this form.
	preg_match('/^dsstats:(?:([a-z]+):)?(\d+):([^:]+):([^:]+)$/', $target, $matches);

	$type = $matches[1] != '' ? $matches[1] : $default_type;

	if (!reads_current_value($type)) {
		wm_warn("ConvertDS: $target can't be converted, type $type has no RRDtool target.");

		return '';
	}

	$path = (string) db_fetch_cell_prepared('SELECT data_source_path
		FROM data_template_data
		WHERE local_data_id = ?',
		[$matches[2]]);

	if ($path == '') {
		wm_warn("ConvertDS: Failed to find the RRD file of data source {$matches[2]} - can't convert to RRDtool.");

		return '';
	}

	// An RRDtool target is multiplied by 8 unless it says otherwise.
	$scales = ['8' => '', '1' => 'gauge:'];
	$size   = format_multiplier(abs($multiplier));

	return ($multiplier < 0 ? '-' : '')
		. ($scales[$size] ?? "scale:$size:")
		. str_replace('<path_rra>', $config['rra_path'], $path)
		. ":{$matches[3]}:{$matches[4]}";
}

/**
 * Write a multiplier as a plain decimal number, which is all a TARGET accepts.
 *
 * @param int|float $value The multiplier.
 *
 * @return string The number with up to 15 significant digits.
 */
function format_multiplier($value) {
	$decimals = $value == 0 ? 0 : max(0, 14 - (int) floor(log10(abs($value))));
	$number   = sprintf('%.' . min($decimals, 50) . 'F', $value);

	return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
}

/**
 * @return void
 */
function display_version() {
	global $config;

	if (!function_exists('plugin_weathermap_version')) {
		include_once($config['base_path'] . '/plugins/weathermap/setup.php');
	}

	$info = plugin_weathermap_version();

	print 'Weathermap Cacti DSStats Conversion Tool, Copyright Howard Jones, Version ' . $info['version'] . ', ' . WM_COPYRIGHT_YEARS . PHP_EOL;
}

/**
 * @return void
 */
function display_help() {
	display_version();

	print 'usage: php convert-to-dsstats.php --input=S --output=S [--reverse] [--debug]' . PHP_EOL . PHP_EOL;

	print ' --input={filename}         - File to read from' . PHP_EOL;
	print ' --output={filename}        - File to write to' . PHP_EOL;
	print ' --reverse                  - Convert the last value of DSStats to RRDtool instead' . PHP_EOL;
	print ' --debug                    - Enable debugging output' . PHP_EOL;
}
