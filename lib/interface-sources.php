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

if (!defined('WM_SNMP_INTERFACE_QUERY_HASH')) {
	define('WM_SNMP_INTERFACE_QUERY_HASH', 'd75e406fdeca4fcef45b8be3a9a63cbc');
}

/**
 * Interface data queries whose graphs can feed a weathermap link, keyed by
 * data query hash. 'in' and 'out' are the RRD data source names that carry
 * byte counters. 'name_field' is the data query field holding the interface
 * name, used to borrow ifSpeed/ifHighSpeed from the device's SNMP interface
 * data query when the query has no speed of its own.
 *
 * @return array<string, array{in: string, out: string, name_field: string}>
 */
function wm_interface_sources() {
	return [
		// SNMP - Interface Statistics (Cacti core)
		WM_SNMP_INTERFACE_QUERY_HASH => ['in' => 'traffic_in', 'out' => 'traffic_out', 'name_field' => ''],
		// Get Mikrotik Interfaces (plugin_mikrotik)
		'25e2a46f8b3e160aed7e1d4ef3504cc3' => ['in' => 'RxBytes', 'out' => 'TxBytes', 'name_field' => 'intName'],
	];
}

/**
 * Build a SQL condition that restricts rows to the traffic data sources of
 * the known interface data queries, appending its bound values to $params.
 *
 * @param string $hash_column Column holding the data query hash.
 * @param string $ds_column   Column holding the RRD data source name.
 * @param array  $params      Bound values, appended to in placeholder order.
 *
 * @return string SQL condition.
 */
function wm_interface_source_sql($hash_column, $ds_column, &$params) {
	$parts = [];

	foreach (wm_interface_sources() as $hash => $source) {
		$parts[] = "($hash_column = ? AND $ds_column IN (?, ?))";

		array_push($params, $hash, $source['in'], $source['out']);
	}

	return '(' . implode(' OR ', $parts) . ')';
}

/**
 * Build the link TARGET for an RRD file belonging to an interface data query,
 * naming the data sources whenever they differ from the traffic_in and
 * traffic_out defaults so both the RRD and DSStats readers use them.
 *
 * @param string $path RRD path, relative to the RRA directory.
 * @param string $hash Data query hash.
 *
 * @return string TARGET string.
 */
function wm_interface_target($path, $hash) {
	$source = wm_interface_sources()[$hash] ?? null;

	if ($source === null || ($source['in'] === 'traffic_in' && $source['out'] === 'traffic_out')) {
		return $path;
	}

	return $path . ':' . $source['in'] . ':' . $source['out'];
}

/**
 * Borrow ifSpeed and ifHighSpeed for an interface whose data query does not
 * report a speed, by matching its name against ifName or ifDescr in the same
 * device's SNMP interface data query.
 *
 * @param int   $host_id Device id.
 * @param array $to_set  Notes already gathered, keyed 'cacti_<field>'.
 *
 * @return array Speed notes found, keyed 'cacti_ifSpeed'/'cacti_ifHighSpeed'.
 */
function wm_interface_speed_lookup($host_id, $to_set) {
	$name = null;

	foreach (wm_interface_sources() as $source) {
		if ($source['name_field'] !== '' && isset($to_set['cacti_' . $source['name_field']])) {
			$name = $to_set['cacti_' . $source['name_field']];

			break;
		}
	}

	if ($name === null || $name === '' || $host_id <= 0) {
		return [];
	}

	$rows = db_fetch_assoc_prepared('SELECT nm.snmp_index, sp.field_name, sp.field_value
		FROM host_snmp_cache AS nm
		INNER JOIN snmp_query AS sq
		ON sq.id = nm.snmp_query_id
		AND sq.hash = ?
		INNER JOIN host_snmp_cache AS sp
		ON sp.host_id = nm.host_id
		AND sp.snmp_query_id = nm.snmp_query_id
		AND sp.snmp_index = nm.snmp_index
		AND sp.field_name IN (?, ?)
		WHERE nm.host_id = ?
		AND nm.field_name IN (?, ?)
		AND nm.field_value = ?
		ORDER BY CASE WHEN nm.field_name = ? THEN 0 ELSE 1 END, nm.snmp_index',
		[WM_SNMP_INTERFACE_QUERY_HASH, 'ifSpeed', 'ifHighSpeed', $host_id, 'ifName', 'ifDescr', $name, 'ifName']);

	$found = [];
	$index = null;

	foreach ($rows ?: [] as $row) {
		$index ??= $row['snmp_index'];

		// Only use the best match, ifName first, should several interfaces share the name.
		if ($row['snmp_index'] === $index) {
			$found['cacti_' . $row['field_name']] = $row['field_value'];
		}
	}

	return $found;
}
