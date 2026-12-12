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
 * Sample Pluggable datasource for PHP Weathermap 0.9
 * - read a pair of values from a database, and return it
 *
 * TARGET dbplug:databasename:username:pass:hostkey
 */
class WeatherMapDataSource_mrtg extends WeatherMapDataSource {
	/**
	 * @param string $targetstring
	 * @return bool
	 */
	function Recognise($targetstring) {
		if (preg_match("/\.(htm|html)$/",$targetstring,$matches)) {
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

		$matchvalue  = $item->get_hint('mrtg_value');
		$matchperiod = $item->get_hint('mrtg_period');

		$swap   = intval($item->get_hint('mrtg_swap'));
		$negate = intval($item->get_hint('mrtg_negate'));

		if ($matchvalue == '') {
			$matchvalue = 'cu';
		}

		if ($matchperiod == '') {
			$matchperiod = 'd';
		}

		$fd = false;

		if (wm_is_local_target_path($targetstring)) {
			$fd = fopen($targetstring, 'r');
		} else {
			wm_warn("MRTG ReadData: Target ($targetstring) must be a local file path. [WMMRTG01]");
		}

		if ($fd) {
			$quotedvalue  = preg_quote($matchvalue, '/');
			$quotedperiod = preg_quote($matchperiod, '/');

			while (!feof($fd)) {
				$buffer = (string) fgets($fd, 4096);
				wm_debug("MRTG ReadData: Matching on '{$matchvalue}in $matchperiod' and '{$matchvalue}out $matchperiod'");

				if (preg_match("/<\!-- {$quotedvalue}in $quotedperiod ([-+]?\d+\.?\d*) -->/", $buffer, $matches)) {
					$data[IN] = (float) $matches[1] * 8;
				}

				if (preg_match("/<\!-- {$quotedvalue}out $quotedperiod ([-+]?\d+\.?\d*) -->/", $buffer, $matches)) {
					$data[OUT] = (float) $matches[1] * 8;
				}
			}

			fclose($fd);

			// don't bother with the modified time if the target is a URL
			if (! preg_match('/^[a-z]+:\/\//',$targetstring)) {
				$data_time = filemtime($targetstring);
			}
		} else {
			// some error code to go in here
			wm_debug("MRTG ReadData: Couldn't open ($targetstring)");
		}

		if ($swap == 1) {
			wm_debug('MRTG ReadData: Swapping IN and OUT');

			$t = $data[OUT];

			$data[OUT] = $data[IN];
			$data[IN]  = $t;
		}

		if ($negate) {
			wm_debug('MRTG ReadData: Negating values');

			$data[OUT] = -$data[OUT];
			$data[IN]  = -$data[IN];
		}

		wm_debug('MRTG ReadData: Returning (' . ($data[IN] === null ? 'NULL' : $data[IN]) . ',' . ($data[OUT] === null ? 'NULL' : $data[OUT]) . ",$data_time)");

		return ([$data[IN], $data[OUT], $data_time]);
	}
}
