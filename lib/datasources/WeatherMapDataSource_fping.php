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

/**
 * Pluggable datasource for PHP Weathermap 0.9
 * - return a live ping result
 *
 * TARGET fping:ipaddress
 * TARGET fping:hostname
 */
include_once(__DIR__ . '/../WeatherMapFpingCommand.class.php');

class WeatherMapDataSource_fping extends WeatherMapDataSource {
	/** @var array */
	var $addresscache = [];
	/** @var bool */
	var $donepings    = false;
	/** @var array */
	var $results      = [];
	/** @var mixed */
	var $fping_cmd;
	/** @var WeatherMapFpingCommand|null */
	var $command_runner = null;

	/**
	 * @param WeatherMap $map
	 * @return bool
	 */
	function Init(&$map) {
		//
		// You may need to change the line below to have something like "/usr/local/bin/fping" or "/usr/bin/fping" instead.
		//
		$this->fping_cmd = '/usr/local/sbin/fping';

		return (true);
	}

	// this function will get called for every datasource, even if we replied false to Init.
	// (so that we can warn the user that it *would* have worked, if only the plugin could run)
	// SO... don't do anything in here that relies on the things that Init looked for, because they might not exist!
	/**
	 * @param string $targetstring
	 * @return bool
	 */
	function Recognise($targetstring) {
		if (preg_match("/^fping:(\S+)$/",$targetstring,$matches)) {
			// save the address. This way, we can do ONE fping call for all the pings in the map.
			// fping does it all in parallel, so 10 hosts takes the same time as 1
			$this->addresscache[] = $matches[1];

			return true;
		} else {
			return false;
		}
	}

	/**
	 * @param string $targetstring
	 * @param WeatherMap $map
	 * @param WeatherMapItem $item
	 * @return mixed
	 */
	function ReadData($targetstring, &$map, &$item) {
		$data[IN]  = null;
		$data[OUT] = null;
		$data_time = 0;

		$ping_count = intval($map->get_hint('fping_ping_count'));

		if ($ping_count == 0) {
			$ping_count = 5;
		}

		if (preg_match('/^fping:(\S+)$/', $targetstring, $matches)) {
			$target = $matches[1];

			if (is_executable($this->fping_cmd)) {
				/* Validate before exec: allow IPv4/IPv6 addresses (including zone IDs with %),
				 * hostnames (underscore-containing per RFC 2181), and bracketed IPv6 literals.
				 * Shell metacharacters in $target would otherwise reach popen() directly. */
				if (!WeatherMapFpingCommand::isValidTarget($target)) {
					wm_warn('FPing ReadData: rejected target with illegal characters (' . json_encode($target) . ') [WMFPING04]');

					return ([-1, -1, 0]);
				}

				$runner  = $this->command_runner ?? new WeatherMapFpingCommand();
				$command = $runner->buildCommand((string) $this->fping_cmd, (int) $ping_count, $target);

				wm_debug("Running $command");
				$pipe = $runner->open($command);

				if ($pipe !== false) {
					$count   = 0;
					$summary = null;

					while (($line = fgets($pipe)) !== false) {
						$count++;
						wm_debug("Output: $line");

						$summary = $this->parseSummary($line, $target, $ping_count) ?? $summary;
					}

					pclose($pipe);

					if ($count === 0) {
						wm_warn("FPing ReadData: No lines read. Bad hostname? ($target) [WMFPING03]");
					} elseif ($summary === null) {
						wm_warn("FPing ReadData: $count lines read. But nothing returned for target??? ($target) Try running with DEBUG to see output.  [WMFPING02]");
					} else {
						[$data[IN], $data[OUT], $min, $max] = $summary;
						$item->add_note('fping_min', $min);
						$item->add_note('fping_max', $max);
					}
				}
			} else {
				wm_warn("FPing ReadData: Can't find fping executable. Check path at line 19 of WeatherMapDataSource_fping.php [WMFPING01]");
			}
		}

		wm_debug('FPing ReadData: Returning (' . ($data[IN] === null ? 'NULL' : $data[IN]) . ',' . ($data[OUT] === null ? 'NULL' : $data[OUT]) . ",$data_time)");

		return ([$data[IN], $data[OUT], $data_time]);
	}

	/**
	 * Read one fping -C line. Keep the printed precision for map label notes.
	 *
	 * @return array{int|float, int|float, string|int, string|int}|null Average, loss percentage, minimum and maximum.
	 */
	private function parseSummary(string $line, string $target, int $pingCount): ?array {
		if (!preg_match('/^(\S+)\h+:\h+(.+)$/D', rtrim($line), $record) || $record[1] !== $target) {
			return null;
		}

		$samples = preg_split('/\h+/', $record[2]);
		if ($samples === false || count($samples) !== $pingCount) {
			return null;
		}

		$received = 0;
		$total    = 0;
		$min      = null;
		$max      = null;

		foreach ($samples as $sample) {
			if ($sample === '-') {
				continue;
			}
			if (!preg_match('/^\d+(?:\.\d+)?$/D', $sample)) {
				return null;
			}

			$received++;
			$total += (float) $sample;
			$min = min($sample, $min ?? $sample);
			$max = max($sample, $max ?? $sample);
		}

		$average = $received > 0 ? $total / $received : 0;
		$loss    = 100 * ($pingCount - $received) / $pingCount;

		// Map labels historically use these note values when every probe times out.
		return [$average, $loss, $min ?? 999999, $max ?? 0];
	}
}
