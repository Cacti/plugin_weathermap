<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

require_once __DIR__ . '/../Helpers/DataSourceHarness.php';
require_once dirname(__DIR__, 2) . '/lib/ds-common.php';
require_once dirname(__DIR__, 2) . '/lib/datasources/WeatherMapDataSource_dsstats.php';

/**
 * Build a link whose owning map records the bandwidth UpdateCactiData sets.
 *
 * @param bool $use_ifspeed Whether the cacti_use_ifspeed hint is on.
 *
 * @return object Link double.
 */
function wm_interface_test_link(bool $use_ifspeed) {
	$map = new class {
		public $dsinfocache = [];
		public $links       = [];

		public function get_hint($name) {
			return '';
		}
	};

	$map->links = ['uplink' => (object) ['max_bandwidth_in' => 0, 'max_bandwidth_out' => 0]];

	return new class($map, $use_ifspeed) {
		public $name  = 'uplink';
		public $notes = [];

		public function __construct(public $owner, private bool $use_ifspeed) {}

		public function get_hint($name) {
			return $name === 'cacti_use_ifspeed' && $this->use_ifspeed ? '1' : '';
		}

		public function my_type() {
			return 'LINK';
		}

		public function add_note($name, $value) {
			$this->notes[$name] = $value;
		}
	};
}

afterEach(function (): void {
	unset($GLOBALS['__test_db_fetch_assoc_prepared']);
});

it('names non-default data sources in the link target', function (): void {
	expect(wm_interface_target('router_rxbytes_5.rrd', '25e2a46f8b3e160aed7e1d4ef3504cc3'))->toBe('router_rxbytes_5.rrd:RxBytes:TxBytes')
		->and(wm_interface_target('router_traffic_in_5.rrd', WM_SNMP_INTERFACE_QUERY_HASH))->toBe('router_traffic_in_5.rrd')
		->and(wm_interface_target('other_5.rrd', 'unknown'))->toBe('other_5.rrd');
});

it('restricts picker rows to each data query traffic data sources', function (): void {
	$params = ['term'];
	$sql    = wm_interface_source_sql('sq.hash', 'dtr.data_source_name', $params);

	expect($sql)->toBe('((sq.hash = ? AND dtr.data_source_name IN (?, ?)) OR (sq.hash = ? AND dtr.data_source_name IN (?, ?)))')
		->and($params)->toBe(['term', WM_SNMP_INTERFACE_QUERY_HASH, 'traffic_in', 'traffic_out', '25e2a46f8b3e160aed7e1d4ef3504cc3', 'RxBytes', 'TxBytes']);
});

it('borrows the SNMP interface speed for a MikroTik interface by name', function (): void {
	$lookups = [];

	$GLOBALS['__test_db_fetch_assoc_prepared'] = function ($sql, $params) use (&$lookups) {
		if (str_contains($sql, 'nm.snmp_index')) {
			$lookups[] = $params;

			return [
				['snmp_index' => '3', 'field_name' => 'ifSpeed', 'field_value' => '4294967295'],
				['snmp_index' => '3', 'field_name' => 'ifHighSpeed', 'field_value' => '10000'],
				['snmp_index' => '9', 'field_name' => 'ifSpeed', 'field_value' => '5'],
			];
		}

		return [['host_id' => '7', 'field_name' => 'intName', 'field_value' => 'ether1']];
	};

	$link = wm_interface_test_link(true);
	UpdateCactiData($link, 42);

	expect($lookups)->toHaveCount(1)
		->and($lookups[0][3])->toBe(7)
		->and($lookups[0][6])->toBe('ether1')
		->and($link->notes['cacti_ifSpeed'])->toBe('4294967295')
		->and($link->notes['cacti_ifHighSpeed'])->toBe('10000')
		->and($link->owner->links['uplink']->max_bandwidth_in)->toBe(10000000000)
		->and($link->owner->links['uplink']->max_bandwidth_out)->toBe(10000000000);
});

it('skips the speed lookup when the interface already reports a speed or has no name', function (array $rows): void {
	$lookups = 0;

	$GLOBALS['__test_db_fetch_assoc_prepared'] = function ($sql) use (&$lookups, $rows) {
		if (str_contains($sql, 'nm.snmp_index')) {
			$lookups++;
		}

		return $rows;
	};

	$link = wm_interface_test_link(false);
	UpdateCactiData($link, 42);

	expect($lookups)->toBe(0);
})->with([
	'core interface' => [[['host_id' => '7', 'field_name' => 'ifSpeed', 'field_value' => '1000']]],
	'no name field'  => [[['host_id' => '7', 'field_name' => 'ifAlias', 'field_value' => 'uplink']]],
	'empty name'     => [[['host_id' => '7', 'field_name' => 'intName', 'field_value' => '']]],
	'no host'        => [[['host_id' => '0', 'field_name' => 'intName', 'field_value' => 'ether1']]],
]);

it('reads MikroTik byte counters and the borrowed speed through dsstats', function (): void {
	$GLOBALS['__test_db_fetch_assoc_prepared'] = function ($sql, $params) {
		if (str_contains($sql, 'data_source_stats_hourly_last')) {
			expect($params)->toBe(['42', 'RxBytes', 'TxBytes']);

			return [['name' => 'RxBytes', 'result' => '125000'], ['name' => 'TxBytes', 'result' => '250000']];
		}

		if (str_contains($sql, 'nm.snmp_index')) {
			return [['snmp_index' => '3', 'field_name' => 'ifHighSpeed', 'field_value' => '1000']];
		}

		return [['host_id' => '7', 'field_name' => 'intName', 'field_value' => 'ether1']];
	};

	$link    = wm_interface_test_link(true);
	$options = $GLOBALS['__test_config_options'] ?? [];
	$GLOBALS['__test_config_options']['dsstats_enable'] = 'on';

	try {
		$result = (new WeatherMapDataSource_dsstats())->ReadData('dsstats:42:RxBytes:TxBytes', $link->owner, $link);
	} finally {
		$GLOBALS['__test_config_options'] = $options;
	}

	expect($result)->toBe(['125000', '250000', 0])
		->and($link->owner->links['uplink']->max_bandwidth_in)->toBe(1000000000);
});