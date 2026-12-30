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

/** cacti-integrate.php
 *
 * Auto-fill a basic map file with as much information as possible from the
 * Cacti database, using interface names and node ip/names as clues.
 *
 * See http://forums.cacti.net/about26544.html for more info
 *
 */

chdir(dirname(__DIR__, 3));

include('./include/cli_check.php');

global $config;
include_once('./plugins/weathermap/lib/WeatherMap.class.php');

$cacti_root = $config['base_path'];
$cacti_base = $cacti_root;
$cacti_url  = $config['url_path'];

// adjust width of link based on bandwidth.
// NOTE: These are bands - the value has to be up to or including the value in the list to match
$width_map =  [
	'1000000'     => '1', // up to 1meg
	'9999999'     => '1', // 1-10meg
	'10000000'    => '2', // 10meg
	'99999999'    => '2', // 10-100meg
	'100000000'   => '4', // 100meg
	'999999999'   => '4', // 100meg-1gig
	'1000000000'  => '6', // 1gig
	'9999999999'  => '6', // 1gig-10gig
	'10000000000' => '8', // 10gig
	'99999999999' => '8'  // 10gig-100gig
];

// the following are defaults. You can change those from the command-line
// options now.

// set this to true to adjust the width of links according to speed
$map_widths        = false;
$use_dsstats       = false;
$overwrite_targets = false;
$outputmapfile     = '';
$inputmapfile      = '';

$shortopts = 'VvHh';
$longopts  =  [
	'input:',
	'output:',
	'target-dsstats',
	'target-rrdtool',
	'overwrite-targets',
	'speed-width-map',
	'debug',
	'help',
	'version'
];

$options = getopt($shortopts, $longopts);

if (cacti_sizeof($options)) {
	foreach ($options as $arg => $value) {
		switch ($arg) {
			case 'debug':
				$weathermap_debugging = true;

				break;
			case 'overwrite-targets':
				$overwrite_targets = true;

				break;
			case 'speed-width-map':
				$map_widths = true;

				break;
			case 'target-dsstats':
				$use_dsstats = true;

				break;
			case 'target-rrdtool':
				$use_dsstats = false;

				break;
			case 'output':
				$outputmapfile = (string) (is_array($value) ? end($value) : $value);

				break;
			case 'input':
				$inputmapfile = (string) (is_array($value) ? end($value) : $value);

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

if ($inputmapfile == '' || $outputmapfile == '') {
	print 'FATAL: You MUST specify an input and output file.' . PHP_EOL;

	display_help();

	exit(1);
}

// figure out which template has interface traffic. This might be wrong for you.
$data_template_hash = 'fd841e8bb822927289b7acbc031f3d7e';

$data_template_id = db_fetch_cell_prepared('SELECT id
	FROM data_template
	WHERE hash = ?',
	[$data_template_hash]);

$map = new WeatherMap;

if (!weathermap_read_input_map($map, $inputmapfile)) {
	exit(1);
}

$fmt_cacti_graph     = $cacti_url . 'graph_image.php?local_graph_id=%d&rra_id=0&graph_nolegend=true&graph_height=100&graph_width=300';
$fmt_cacti_graphpage = $cacti_url . 'graph.php?rra_id=all&local_graph_id=%d';

//
// Try and populate all three SET vars for each NODE
// cacti_id (host.id)
// hostname (host.description)
// address (host.hostname) (sorry about that)
//

foreach ($map->nodes as $node) {
	$name = $node->name;

	print 'NODE ' . $name . PHP_EOL;

	$host_id  = $node->get_hint('cacti_id');
	$hostname = $node->get_hint('hostname');
	$address  = $node->get_hint('address');

	if ($host_id != '') {
		$res1 = db_fetch_row_prepared('SELECT hostname, description FROM host WHERE id = ?', [intval($host_id)]);

		if ($res1) {
			if ($hostname == '') {
				$hostname = $res1['description'];
				$map->nodes[$node->name]->add_hint('hostname', $hostname);
			}

			if ($address == '') {
				$address = $res1['hostname'];
				$map->nodes[$node->name]->add_hint('address', $address);
			}
		}
	} else {
		// by now, if there was a host_id, all 3 are populated. If not, then we should try one of the others to get a host_id

		if ($address != '') {
			$res2 = db_fetch_row_prepared('SELECT id, description FROM host WHERE hostname = ?', [$address]);

			if ($res2) {
				$host_id = $res2['id'];
				$map->nodes[$node->name]->add_hint('cacti_id', $host_id);

				if ($hostname == '') {
					$hostname = $res2['description'];
					$map->nodes[$node->name]->add_hint('hostname', $hostname);
				}
			}
		} elseif ($hostname != '') {
			$res3 = db_fetch_row_prepared('SELECT id, description, hostname FROM host WHERE description = ?', [$hostname]);

			if ($res3) {
				$host_id = $res3['id'];
				$map->nodes[$node->name]->add_hint('cacti_id', $host_id);

				if ($address == '') {
					$address = $res3['hostname'];
					$map->nodes[$node->name]->add_hint('address', $address);
				}
			}
		}
	}

	if ($host_id != '') {
		$info = $config['url_path'] . 'host.php?id=' . $host_id;
		$tgt  = 'cactimonitor:' . $host_id;

		$map->nodes[$node->name]->targets = [
			[
				$tgt,
				'',
				'',
				0,
				$tgt
			]
		];

		$map->nodes[$node->name]->infourl[IN] = $info;
	}

	print "  $host_id $hostname $address" . PHP_EOL;
}

// Now lets go through the links
//  we want links where at least one of the nodes has a cacti_id, and where either interface_in or interface_out is set
foreach ($map->links as $link) {
	if (isset($link->a)) {
		$name = $link->name;

		$a       = $link->a->name;
		$b       = $link->b->name;
		$int_in  = $link->get_hint('in_interface');
		$int_out = $link->get_hint('out_interface');
		$a_id    = intval($map->nodes[$a]->get_hint('cacti_id'));
		$b_id    = intval($map->nodes[$b]->get_hint('cacti_id'));

		print 'LINK ' . $name . PHP_EOL;

		if (count($link->targets) == 0 || $overwrite_targets) {
			if ((($a_id + $b_id) > 0) && ($int_out . $int_in == '')) {
				print '  (could do if there were interfaces)' . PHP_EOL;
			}

			if ((($a_id + $b_id) == 0) && ($int_out . $int_in != '')) {
				print '  (could do if there were host_ids)' . PHP_EOL;
			}

			$tgt_interface = '';
			$tgt_host      = '';

			if ($a_id > 0 && $int_out != '') {
				print '  We\'ll use the A end.' . PHP_EOL;

				$tgt_interface = $int_out;
				$tgt_host      = $a_id;
				$ds_names      = ':traffic_in:traffic_out';
			} elseif ($b_id > 0 && $int_in != '') {
				print '  We\'ll use the B end and reverse it.' . PHP_EOL;

				$tgt_interface = $int_in;
				$tgt_host      = $b_id;
				$ds_names      = ':traffic_out:traffic_in';
			} else {
				print "  No useful ends on this link - fill in more detail (host id, IP) on either NODE $a or $b" . PHP_EOL;
			}

			if ($tgt_host != '') {
				$int_list     = explode(':::', $tgt_interface);
				$speeds       = [];
				$graphs       = [];
				$total_target =  [];
				$new_targets  = [];

				foreach ($int_list as $interface) {
					print '  Interface: ' . $interface . PHP_EOL;

					$res4 = db_fetch_row_prepared('SELECT dl.id, data_source_path, dl.snmp_index
						FROM data_template_data AS dtd
						INNER JOIN data_local AS dl
						ON dl.id = dtd.local_data_id
						INNER JOIN snmp_query AS sq
						ON dl.snmp_query_id = sq.id
						INNER JOIN host_snmp_cache AS hsc
						ON dl.snmp_query_id = hsc.snmp_query_id
						AND dl.host_id = hsc.host_id
						AND dl.snmp_index = hsc.snmp_index
						WHERE dl.host_id = ?
						AND hsc.field_name IN (?, ?, ?)
						AND hsc.field_value = ?
						AND dl.data_template_id = ?
						ORDER BY dtd.id DESC
						LIMIT 1',
						[$tgt_host, 'ifName', 'ifDescr', 'ifAlias', $interface, $data_template_id]);

					// if we found one, add the interface to the targets for this link
					if ($res4) {
						$target        = $res4['data_source_path'];
						$local_data_id = $res4['id'];
						$snmp_index    = $res4['snmp_index'];
						$tgt           = str_replace('<path_rra>', $config['rra_path'], $target);
						$tgt           = $tgt . $ds_names;

						if ($use_dsstats) {
							$tgt = "8*dsstats:$local_data_id" . $ds_names;
						}

						$new_targets[] = [
							$tgt,
							'',
							'',
							0,
							$tgt
						];

						$speed = db_fetch_cell_prepared('SELECT field_value
							FROM host_snmp_cache
							WHERE field_name = "ifSpeed"
							AND host_id = ?
							AND snmp_index = ?',
							[$tgt_host, $snmp_index]);

						$hspeed = db_fetch_cell_prepared('SELECT field_value
							FROM host_snmp_cache
							WHERE field_name = "ifHighSpeed"
							AND host_id = ?
							AND snmp_index = ?',
							[$tgt_host, $snmp_index]);

						if ($hspeed && intval($hspeed) > 20) {
							$speeds[] = $hspeed * 1000000;
						} elseif ($speed) {
							$speeds[] = intval($speed);
						}

						$graph_id = db_fetch_cell_prepared('SELECT gti.local_graph_id
							FROM graph_templates_item AS gti
							INNER JOIN data_template_rrd AS dtr
							ON gti.task_item_id = dtr.id
							WHERE local_data_id = ?
							LIMIT 1',
							[$local_data_id]);

						if ($graph_id) {
							$overlib = sprintf($fmt_cacti_graph, $graph_id);
							$infourl = sprintf($fmt_cacti_graphpage, $graph_id);

							print '    INFO ' . $infourl . PHP_EOL;
							print '    OVER ' . $overlib . PHP_EOL;

							$graphs[$overlib] = $infourl;
						} else {
							print ' Couldn\'t find a graph that uses this rrd?' . PHP_EOL;
						}
					} else {
						print "  Failed to find RRD file for $tgt_host/$interface" . PHP_EOL;
					}
				}

				// A link that has targets changes only when every interface was found.
				if (count($link->targets) && count($new_targets) < count($int_list)) {
					print '  Kept this link as it is' . PHP_EOL;

					continue;
				}

				$map->links[$name]->targets = $new_targets;

				foreach ($graphs as $overlib => $infourl) {
					foreach ([IN, OUT] as $dir) {
						// The graph is there already when the map was filled in before.
						if (!in_array($overlib, $map->links[$name]->overliburl[$dir], true)) {
							$map->links[$name]->overliburl[$dir][] = $overlib;
						}

						$map->links[$name]->infourl[$dir] = $infourl;
					}
				}

				$total_speed = array_sum($speeds);

				// The bandwidth and the width stay when the speed of an interface is not known.
				if ($total_speed == 0 || count($speeds) < count($new_targets)) {
					print '    SPEED unknown' . PHP_EOL;

					continue;
				}

				print '    SPEED ' . $total_speed . PHP_EOL;

				$map->links[$name]->max_bandwidth_in      = $total_speed;
				$map->links[$name]->max_bandwidth_out     = $total_speed;
				$map->links[$name]->max_bandwidth_in_cfg  = nice_bandwidth($total_speed);
				$map->links[$name]->max_bandwidth_out_cfg = nice_bandwidth($total_speed);

				if ($map_widths) {
					foreach ($width_map as $map_speed => $map_width) {
						if ($total_speed <= $map_speed) {
							$map->links[$name]->width = $width_map[$map_speed];

							print '    WIDTH ' . $width_map[$map_speed] . PHP_EOL;

							continue 2;
						}
					}
				}
			}
		} else {
			print 'Skipping link with targets' . PHP_EOL;
		}
	}
}

if (!$map->WriteConfig($outputmapfile)) {
	fwrite(STDERR, "Could not write configuration to " . $outputmapfile . PHP_EOL);
	exit(1);
}

print 'Wrote config to ' . $outputmapfile . PHP_EOL;

/**
 * Prints this script's version and copyright banner, loading the
 * plugin's version info from setup.php if not already available.
 * Called from display_help() and when invoked with '--version'.
 *
 * @return void
 *
 * @global array $config Cacti global configuration array; used to
 *                       locate and include setup.php.
 */
function display_version() {
	global $config;

	if (!function_exists('plugin_weathermap_version')) {
		include_once($config['base_path'] . '/plugins/weathermap/setup.php');
	}

	$info = plugin_weathermap_version();

	print 'Weathermap Cacti Integrate Tool, Copyright Howard Jones, Version ' . $info['version'] . ', ' . WM_COPYRIGHT_YEARS . PHP_EOL;
}

/**
 * Prints the version banner followed by this script's command-line
 * usage summary. Called when invoked with '--help' or with invalid/
 * missing arguments.
 *
 * @return void
 */
function display_help() {
	display_version();

	print PHP_EOL;

	print 'usage: cacti-integrate.php --input=S --output=S [--target-rrdtool] [--target-dsstats] [--overwrite-targets]' . PHP_EOL . PHP_EOL;
	print ' --output {filename}     -  write new config to this file' . PHP_EOL;
	print ' --target-rrdtool        -  generate rrd file targets (default)' . PHP_EOL;
	print ' --target-dsstats        -  generate DSStats targets' . PHP_EOL;
	print ' --overwrite-targets     -  replace the targets of links that have some already' . PHP_EOL;
	print ' --debug                 -  enable debugging' . PHP_EOL;
}
