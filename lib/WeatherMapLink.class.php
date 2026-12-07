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

require_once('HTML_ImageMap.class.php');

class WeatherMapLink extends WeatherMapItem {
	/** Render-only arrow coordinates; never written to the map configuration. */
	var $traffic_glow_points = [];
	/** @var mixed */
	var $owner;
	/** @var mixed */
	var $name;
	/** @var mixed */
	var $id;
	/** @var mixed */
	var $maphtml;

	/** @var mixed */
	var $a; // the ends - references to nodes
	/** @var mixed */
	var $b;

	/** @var mixed */
	var $width;
	/** @var mixed */
	var $arrowstyle;
	/** @var mixed */
	var $linkstyle;
	/** @var mixed */
	var $bwfont;
	/** @var mixed */
	var $labelstyle;
	/** @var mixed */
	var $labelboxstyle;
	/** @var mixed */
	var $zorder;
	/** @var array */
	var $overliburl = [];
	/** @var array */
	var $infourl    = [];
	/** @var array */
	var $notes;
	/** @var array */
	var $overlibcaption = [];

	/** @var mixed */
	var $overlibwidth;
	/** @var mixed */
	var $overlibheight;

	/** @var mixed */
	var $bandwidth_in;
	/** @var mixed */
	var $bandwidth_out;

	/** @var mixed */
	var $max_bandwidth_in;
	/** @var mixed */
	var $max_bandwidth_out;

	/** @var mixed */
	var $max_bandwidth_in_cfg;
	/** @var mixed */
	var $max_bandwidth_out_cfg;

	/** @var array */
	var $targets = [];

	/** @var mixed */
	var $a_offset;
	/** @var mixed */
	var $b_offset;

	/** @var mixed */
	var $in_ds;
	/** @var mixed */
	var $out_ds;

	/** @var array */
	var $colours = [];
	/** @var mixed */
	var $selected;

	/** @var mixed */
	var $inpercent;
	/** @var mixed */
	var $outpercent;

	/** @var mixed */
	var $inherit_fieldlist;
	/** @var array */
	var $vialist = [];
	/** @var mixed */
	var $viastyle;
	/** @var mixed */
	var $usescale;
	/** @var mixed */
	var $duplex;
	/** @var mixed */
	var $scaletype;
	/** @var mixed */
	var $outlinecolour;
	/** @var mixed */
	var $bwoutlinecolour;
	/** @var mixed */
	var $bwboxcolour;
	/** @var mixed */
	var $splitpos;
	/** @var mixed */
	var $commentfont;
	/** @var array */
	var $notestext = [];

	/** @var mixed */
	var $inscalekey;
	/** @var mixed */
	var $outscalekey;

	/** @var mixed */
	var $inscaletag;
	/** @var mixed */
	var $outscaletag;

	// var $incolour,$outcolour;

	/** @var mixed */
	var $commentfontcolour;
	/** @var mixed */
	var $commentstyle;
	var $commentcurve;
	/** @var mixed */
	var $bwfontcolour;

	// var $incomment, $outcomment;

	/** @var array */
	var $comments       = [];
	/** @var array */
	var $bwlabelformats = [];
	/** @var array */
	var $curvepoints    = [];

	/** @var mixed */
	var $labeloffset_in;
	/** @var mixed */
	var $labeloffset_out;

	/** @var mixed */
	var $commentoffset_in;
	/** @var mixed */
	var $commentoffset_out;

	/** @var mixed */
	var $template;

	function __construct() {
		$this->inherit_fieldlist =  [
			'my_default'            => null,
			'width'                 => 7,
			'commentfont'           => 1,
			'bwfont'                => 2,
			'template'              => ':: DEFAULT ::',
			'splitpos'              => 50,
			'labeloffset_out'       => 25,
			'labeloffset_in'        => 75,
			'commentoffset_out'     => 5,
			'commentoffset_in'      => 95,
			'commentstyle'          => 'edge',
			'commentcurve'          => 1,
			'arrowstyle'            => 'classic',
			'viastyle'              => 'curved',
			'usescale'              => 'DEFAULT',
			'scaletype'             => 'percent',
			'targets'               => [],
			'duplex'                => 'full',
			'infourl'               => ['', ''],
			'notes'                 => [],
			'hints'                 => [],
			'comments'              => ['', ''],
			'bwlabelformats'        => [FMT_PERC_IN, FMT_PERC_OUT],
			'overliburl'            => [[], []],
			'notestext'             => [IN => '', OUT => ''],
			'labelstyle'            => 'percent',
			'labelboxstyle'         => 'classic',
			'linkstyle'             => 'twoway',
			'overlibwidth'          => 0,
			'overlibheight'         => 0,
			'outlinecolour'         => [0, 0, 0],
			'bwoutlinecolour'       => [0, 0, 0],
			'bwfontcolour'          => [0, 0, 0],
			'bwboxcolour'           => [255, 255, 255],
			'commentfontcolour'     => [192, 192, 192],
			'inpercent'             => 0,
			'outpercent'            => 0,
			'inscalekey'            => '',
			'outscalekey'           => '',
			// 'incolour'            => -1,
			// 'outcolour'           => -1,
			'a_offset'              => 'C',
			'b_offset'              => 'C',
			// 'incomment'           => '',
			// 'outcomment'          => '',
			'zorder'                => 300,
			'overlibcaption'        => ['', ''],
			'max_bandwidth_in'      => 1000000000,
			'max_bandwidth_out'     => 1000000000,
			'max_bandwidth_in_cfg'  => '1000M',
			'max_bandwidth_out_cfg' => '1000M'
		];

		// $this->a_offset = 'C';
		// $this->b_offset = 'C';
		//  $this->targets = [];
	}

	/**
	 * @param mixed $newowner
	 * @return void
	 */
	function Reset(&$newowner) {
		$this->owner = $newowner;

		$template = $this->template;

		if ($template == '') {
			$template = 'DEFAULT';
		}

		wm_debug("Resetting $this->name with $template\n");

		// the internal default-default gets it's values from inherit_fieldlist
		// everything else comes from a link object - the template.
		if ($this->name == ':: DEFAULT ::') {
			foreach (array_keys($this->inherit_fieldlist) as $fld) {
				$this->$fld = $this->inherit_fieldlist[$fld];
			}
		} else {
			$this->CopyFrom($this->owner->links[$template]);
		}

		$this->template = $template;

		// to stop the editor tanking, now that colours are decided earlier in ReadData
		$this->colours[IN]  = new Colour(192,192,192);
		$this->colours[OUT] = new Colour(192,192,192);

		$this->id = $newowner->next_id++;
	}

	/**
	 * @return mixed
	 */
	function my_type() {
		return 'LINK';
	}

	/**
	 * @param mixed $source
	 * @return void
	 */
	function CopyFrom(&$source) {
		wm_debug("Initialising LINK $this->name from $source->name");

		// assert('is_object($source)');

		foreach (array_keys($this->inherit_fieldlist) as $fld) {
			if ($fld != 'template') {
				$this->$fld = $source->$fld;
			}
		}
		// These describe this link's explicit editor choices, not inherited settings.
		unset($this->hints['editor_commentstyle_override'], $this->hints['editor_labelpos_override']);
	}

	/**
	 * Draw a comment along the sampled link spine. Return false before drawing
	 * anything when the font or geometry requires the ordinary straight label.
	 */
	function DrawCurvedComment($image, $comment, $colour, $width, $percent) {
		$font = $this->owner->fonts[$this->commentfont] ?? null;
		if (!$font || $font->type !== 'truetype' || strpbrk($comment, "\r\n") !== false) {
			return false;
		}
		$glyphs = [];
		if (!preg_match_all('/\X/u', $comment, $matches) || count($matches[0]) > 512) {
			return false;
		}
		// Rebuild distances, discarding repeated VIA points to avoid zero tangents.
		$points = [];
		$total = 0.0;
		foreach ($this->curvepoints as $point) {
			if ($points) {
				$last = $points[count($points) - 1];
				$step = hypot($point[0] - $last[0], $point[1] - $last[1]);
				if ($step < 0.001) {
					continue;
				}
				$total += $step;
			}
			$points[] = [$point[0], $point[1], $total];
		}
		if (count($points) < 2 || $total < 1) {
			return false;
		}
		$at = static function ($distance) use (&$points, &$total) {
			$distance = max(0, min($total, $distance));
			$low = 1;
			$high = count($points) - 1;
			while ($low < $high) {
				$middle = intdiv($low + $high, 2);
				if ($distance <= $points[$middle][2]) $high = $middle;
				else $low = $middle + 1;
			}
			$a = $points[$low - 1];
			$b = $points[$low];
			$t = ($distance - $a[2]) / ($b[2] - $a[2]);
			return [$a[0] + $t * ($b[0] - $a[0]), $a[1] + $t * ($b[1] - $a[1])];
		};
		$file = wm_font_file($font->file, $this->owner->configfile);
		// A trailing marker includes space advances, which a glyph's ink box omits.
		$marker = imagettfbbox($font->size, 0, $file, '|');
		if ($marker === false) {
			return false;
		}
		$prefix = '';
		$length = 0.0;
		foreach ($matches[0] as $glyph) {
			$prefix .= $glyph;
			$box = imagettfbbox($font->size, 0, $file, $prefix . '|');
			if ($box === false) {
				return false;
			}
			$next = $box[2] - $marker[2];
			$single = imagettfbbox($font->size, 0, $file, $glyph . '|');
			if ($single === false) return false;
			$advance = $single[2] - $marker[2];
			if ($advance <= 0) {
				return false;
			}
			$glyphs[] = [$glyph, $next - $advance, $advance];
			$length = $next;
		}
		if ($length > $total || $length < 1) {
			return false;
		}
		$anchor = max(0, min($total, $total * $percent / 100));
		$a = $at($anchor - 1);
		$b = $at($anchor + 1);
		$reverse = $b[0] < $a[0];
		$sign = $reverse ? -1 : 1;
		[, $height] = $this->owner->myimagestringsize($this->commentfont, $comment);
		$offset = (int)$this->get_hint('comment_nudgeout');
		$offset += $this->commentstyle === 'center' ? -$height / 2 : $width + 4;
		// Measure text on its offset baseline. Measuring on the arrow spine
		// compresses letters on inward bends and stretches them on outward bends.
		$baseline = [];
		$baselineLength = 0.0;
		$baselineAnchor = 0.0;
		$invalidIntervals = [];
		// Bound undefined tangents locally even when an angled route has very
		// long segments. Do not mark the entire approach to a U-turn invalid.
		$extraDistances = [];
		foreach ($points as $point) {
			$a = $at($point[2] - 1);
			$b = $at($point[2] + 1);
			if (hypot($b[0] - $a[0], $b[1] - $a[1]) < 0.001) {
				$extraDistances[] = max(0, $point[2] - 1);
				$extraDistances[] = min($total, $point[2] + 1);
			}
		}
		if ($extraDistances) {
			$distances = array_unique(array_merge(array_column($points, 2), $extraDistances));
			sort($distances, SORT_NUMERIC);
			$sampled = [];
			foreach ($distances as $distance) {
				[$x, $y] = $at($distance);
				$sampled[] = [$x, $y, $distance];
			}
			$points = $sampled;
		}
		$previousUndefined = false;
		foreach ($points as $i => $point) {
			$a = $at($point[2] - 1);
			$b = $at($point[2] + 1);
			$dx = $b[0] - $a[0];
			$dy = $b[1] - $a[1];
			$norm = hypot($dx, $dy);
			$undefined = $norm < 0.001;
			if ($undefined) {
				// Use a one-sided normal for construction, never for rendering a
				// label across this point. Both neighbouring intervals are unsafe.
				$a = $points[max(0, $i - 1)];
				$b = $points[$i > 0 ? $i : 1];
				$dx = $b[0] - $a[0];
				$dy = $b[1] - $a[1];
				$norm = hypot($dx, $dy);
			}
			$x = $point[0] + $sign * $dy / $norm * $offset;
			$y = $point[1] - $sign * $dx / $norm * $offset;
			if ($i > 0) {
				$last = $baseline[$i - 1];
				// An offset beyond the local bend radius creates a cusp or reversal.
				$step = hypot($x - $last[0], $y - $last[1]);
				if ($undefined || $previousUndefined ||
					($x - $last[0]) * ($point[0] - $points[$i - 1][0]) +
					($y - $last[1]) * ($point[1] - $points[$i - 1][1]) <= 0) {
					$invalidIntervals[] = [$baselineLength, $baselineLength + $step];
				}
				if ($anchor >= $points[$i - 1][2] && $anchor <= $point[2]) {
					$baselineAnchor = $baselineLength + $step * ($anchor - $points[$i - 1][2]) / ($point[2] - $points[$i - 1][2]);
				}
				$baselineLength += $step;
			}
			$baseline[] = [$x, $y, $baselineLength];
			$previousUndefined = $undefined;
		}
		// Preserve A-to-B nudge direction and endpoint alignment on the text path.
		$points = $baseline;
		$total = $baselineLength;
		$anchor = $baselineAnchor;
		if (!$reverse && $anchor + $length > $total) $anchor -= $length;
		if ($reverse && $anchor - $length < 0) $anchor += $length;
		$anchor += (int)$this->get_hint('comment_nudgealong');
		$end = $anchor + $sign * $length;
		if (min($anchor, $end) < 0 || max($anchor, $end) > $total) return false;
		// A remote tight bend is harmless; reject only after final alignment
		// and nudging put the label across a reversed or collapsed interval.
		foreach ($invalidIntervals as [$from, $to]) {
			if ($from <= max($anchor, $end) && $to >= min($anchor, $end)) return false;
		}
		$layout = [];
		$previous = null;
		foreach ($glyphs as [$glyph, $start, $advance]) {
			$distance = $anchor + $sign * ($start + $advance / 2);
			$p = $at($distance);
			$a = $at($distance - max(1, $advance / 2));
			$b = $at($distance + max(1, $advance / 2));
			$dx = ($b[0] - $a[0]) * $sign;
			$dy = ($b[1] - $a[1]) * $sign;
			$norm = hypot($dx, $dy);
			if ($norm < 0.001) {
				return false;
			}
			$dx /= $norm;
			$dy /= $norm;
			// Keep the whole word upright; reject abrupt bends between letters.
			if ($dx < -0.05 || ($previous && $dx * $previous[0] + $dy * $previous[1] < cos(deg2rad(30)))) {
				return false;
			}
			$x = $p[0];
			$y = $p[1];
			if ($previous && (
				($x - $previous[2]) * ($dx + $previous[0]) + ($y - $previous[3]) * ($dy + $previous[1]) <= 0
			)) {
				return false;
			}
			$layout[] = [$x - $dx * $advance / 2, $y - $dy * $advance / 2, $glyph, rad2deg(atan2(-$dy, $dx))];
			$previous = [$dx, $dy, $x, $y, $advance, $distance];
		}
		foreach ($layout as [$x, $y, $glyph, $angle]) {
			$this->owner->myimagestring($image, $this->commentfont, $x, $y, $glyph, $colour, $angle);
		}
		return true;
	}

	/**
	 * image = GD image references
	 * col = array of Colour objects
	 * widths = array of link widths
	 * @param mixed $image
	 * @param mixed $col
	 * @param mixed $widths
	 * @return void
	 */
	function DrawComments($image, $col, $widths) {
		$curvepoints = $this->curvepoints;

		if (cacti_sizeof($curvepoints) === 0) {
			return;
		}

		$last = cacti_count($curvepoints) - 1;

		$totaldistance = $curvepoints[$last][2];

		$start[OUT]      = 0;
		$commentpos[OUT] = $this->commentoffset_out;
		$commentpos[IN]  = $this->commentoffset_in;
		$start[IN]       = $last;

		if ($this->linkstyle == 'oneway') {
			$dirs = [OUT];
		} else {
			$dirs = [OUT, IN];
		}

		foreach ($dirs as $dir) {
			// Time to deal with Link Comments, if any
			$comment = $this->owner->ProcessString($this->comments[$dir], $this);

			// print "COMMENT: $comment";

			if ($this->owner->get_hint('screenshot_mode') == 1) {
				$comment = screenshotify($comment);
			}

			if ($comment != '') {
				// print "\n\n----------------------------------------------------------------\nComment $dir for ".$this->name."\n";

				if ($this->commentcurve && $this->DrawCurvedComment($image, $comment, $col[$dir], $widths[$dir], $commentpos[$dir])) {
					continue;
				}

				[$textlength, $textheight] = $this->owner->myimagestringsize($this->commentfont, $comment);

				$extra_percent = $commentpos[$dir];

				// $font = $this->commentfont;
				// nudge pushes the comment out along the link arrow a little bit
				// (otherwise there are more problems with text disappearing underneath links)
				// $nudgealong = 0; $nudgeout=0;

				$nudgealong = intval($this->get_hint('comment_nudgealong'));
				$nudgeout   = intval($this->get_hint('comment_nudgeout'));

				$extra = ($totaldistance * ($extra_percent / 100));
				// $comment_index = find_distance($curvepoints,$extra);

				[$x, $y, $comment_index, $angle] = find_distance_coords_angle($curvepoints,$extra);

				//  print "$extra_percent => $extra ($totaldistance)\n";
				// printf("  Point A is %f,%f\n",$curvepoints[$comment_index][0], $curvepoints[$comment_index][1]);
				// printf("  Point B is %f,%f\n",$curvepoints[$comment_index+1][0], $curvepoints[$comment_index+1][1]);
				// printf("  Point X is %f,%f\n",$x, $y);

				// if ( ($comment_index != 0)) print "I ";
				// if (($x != $curvepoints[$comment_index][0]) ) print "X ";
				// if (($y != $curvepoints[$comment_index][1]) ) print "Y ";
				// print "\n";

				if ($comment_index != 0 && ($x != $curvepoints[$comment_index][0] || $y != $curvepoints[$comment_index][1])) {
					//	print "  -> Path 1\n";
					$dx = $x - $curvepoints[$comment_index][0];
					$dy = $y - $curvepoints[$comment_index][1];
				} else {
				//	print "  -> Path 2\n";
					$dx = $curvepoints[$comment_index + 1][0] - $x;
					$dy = $curvepoints[$comment_index + 1][1] - $y;
				}

				$centre_distance = $widths[$dir] + 4 + $nudgeout;

				if ($this->commentstyle == 'center') {
					$centre_distance = $nudgeout - ($textheight / 2);
				}

				// find the normal to our link, so we can get outside the arrow

				$l = sqrt(($dx * $dx) + ($dy * $dy));

				// print "$extra => $comment_index/$last => $x,$y => $dx,$dy => $l\n";

				$dx = $dx / $l;
				$dy = $dy / $l;
				$nx = $dy;
				$ny = -$dx;

				$flipped = false;

				// if the text will be upside-down, rotate it, flip it, and right-justify it
				// not quite as catchy as Missy's version
				if (abs($angle) > 90) {
					// $col = $map->selected;
					$angle -= 180;

					if ($angle < -180) {
						$angle += 360;
					}

					$edge_x = $x + ($nudgealong * $dx) - ($nx * $centre_distance);
					$edge_y = $y + ($nudgealong * $dy) - ($ny * $centre_distance);

					$flipped = true;
				} else {
					$edge_x = $x + ($nudgealong * $dx) + ($nx * $centre_distance);
					$edge_y = $y + ($nudgealong * $dy) + ($ny * $centre_distance);
				}

				if (!$flipped && ($extra + $textlength) > $totaldistance) {
					$edge_x -= $dx * $textlength;
					$edge_y -= $dy * $textlength;
					// $comment .= "#";
				}

				if ($flipped && ($extra - $textlength) < 0) {
					$edge_x += $dx * $textlength;
					$edge_y += $dy * $textlength;
					// $comment .= "%";
				}

				// FINALLY, draw the text!
				// imagefttext($image, $fontsize, $angle, $edge_x, $edge_y, $col, $font,$comment);

				$this->owner->myimagestring($image, $this->commentfont, $edge_x, $edge_y, $comment, $col[$dir], $angle);

				// imagearc($image,$x,$y,10,10,0, 360,$this->owner->selected);
				// imagearc($image,$edge_x,$edge_y,10,10,0, 360,$this->owner->selected);
			}
		}
	}

	/**
	 * @param mixed $image
	 * @param WeatherMap $map
	 * @return void
	 */
	function Draw($image, &$map) {
		$this->traffic_glow_points = [];
		// Get the positions of the end-points
		$x1 = $map->nodes[$this->a->name]->x;
		$y1 = $map->nodes[$this->a->name]->y;

		$x2 = $map->nodes[$this->b->name]->x;
		$y2 = $map->nodes[$this->b->name]->y;

		if (is_null($x1)) {
			wm_warn('LINK ' . $this->name . ' uses a NODE with no POSITION! [WMWARN35]');

			return;
		}

		if (is_null($y1)) {
			wm_warn('LINK ' . $this->name . ' uses a NODE with no POSITION! [WMWARN35]');

			return;
		}

		if (is_null($x2)) {
			wm_warn('LINK ' . $this->name . ' uses a NODE with no POSITION! [WMWARN35]');

			return;
		}

		if (is_null($y2)) {
			wm_warn('LINK ' . $this->name . ' uses a NODE with no POSITION! [WMWARN35]');

			return;
		}

		if ($this->linkstyle == 'twoway' && $this->labeloffset_in < $this->labeloffset_out && intval($map->get_hint('nowarn_bwlabelpos')) == 0) {
			wm_warn('LINK ' . $this->name . ' probably has it\'s BWLABELPOSs the wrong way around [WMWARN50]');
		}

		[$dx, $dy] = calc_offset($this->a_offset, $map->nodes[$this->a->name]->width, $map->nodes[$this->a->name]->height);

		$x1 += $dx;
		$y1 += $dy;

		[$dx, $dy] = calc_offset($this->b_offset, $map->nodes[$this->b->name]->width, $map->nodes[$this->b->name]->height);

		$x2 += $dx;
		$y2 += $dy;

		if (($x1 == $x2) && ($y1 == $y2) && cacti_sizeof($this->vialist) == 0) {
			wm_warn('Zero-length link ' . $this->name . ' skipped. [WMWARN45]');

			return;
		}

		$outlinecol = new Colour($this->outlinecolour);
		$commentcol = new Colour($this->commentfontcolour);

		$outline_colour = $outlinecol->gdallocate($image);

		$xpoints = [];
		$ypoints = [];

		$xpoints[] = $x1;
		$ypoints[] = $y1;

		// warn("There are VIAs.\n");
		foreach ($this->vialist as $via) {
			// imagearc($image, $via[0],$via[1],20,20,0,360,$map->selected);
			if (isset($via[2])) {
				$xpoints[] = $map->nodes[$via[2]]->x + $via[0];
				$ypoints[] = $map->nodes[$via[2]]->y + $via[1];
			} else {
				$xpoints[] = $via[0];
				$ypoints[] = $via[1];
			}
		}

		$xpoints[] = $x2;
		$ypoints[] = $y2;

		// list($link_in_colour,$link_in_scalekey, $link_in_scaletag) = $map->NewColourFromPercent($this->inpercent,$this->usescale,$this->name);
		// list($link_out_colour,$link_out_scalekey, $link_out_scaletag) = $map->NewColourFromPercent($this->outpercent,$this->usescale,$this->name);

		$link_in_colour  = $this->colours[IN];
		$link_out_colour = $this->colours[OUT];

		$gd_in_colour  = $link_in_colour->gdallocate($image);
		$gd_out_colour = $link_out_colour->gdallocate($image);

	//	$map->links[$this->name]->inscalekey = $link_in_scalekey;
	//	$map->links[$this->name]->outscalekey = $link_out_scalekey;

		$link_width = $this->width;

		// these will replace the one above, ultimately.
		$link_in_width  = $this->width;
		$link_out_width = $this->width;

		// for bulging animations
		if (($map->widthmod) || ($map->get_hint('link_bulge') == 1)) {
			// a few 0.1s and +1s to fix div-by-zero, and invisible links
			$link_width = (($link_width * $this->inpercent * 1.5 + 0.1) / 100) + 1;

			// these too
			$link_in_width  = (($link_in_width * $this->inpercent * 1.5 + 0.1) / 100) + 1;
			$link_out_width = (($link_out_width * $this->outpercent * 1.5 + 0.1) / 100) + 1;
		}

		// If there are no vias, treat this as a 2-point angled link, not curved
		if (cacti_sizeof($this->vialist) == 0 || $this->viastyle == 'angled') {
			// Calculate the spine points - the actual not a curve really, but we
			// need to create the array, and calculate the distance bits, otherwise
			// things like bwlabels won't know where to go.

			$this->curvepoints = calc_straight($xpoints, $ypoints);

			// then draw the "curve" itself
			draw_straight($image, $this->curvepoints,
				[$link_in_width, $link_out_width], $outline_colour, [$gd_in_colour, $gd_out_colour],
				$this->name, $map, $this->splitpos, ($this->linkstyle == 'oneway' ? true : false)
			);
		} elseif ($this->viastyle == 'curved') {
			// Calculate the spine points - the actual curve
			$this->curvepoints = calc_curve($xpoints, $ypoints);

			// then draw the curve itself
			draw_curve($image, $this->curvepoints,
				[$link_in_width, $link_out_width], $outline_colour, [$gd_in_colour, $gd_out_colour],
				$this->name, $map, $this->splitpos, ($this->linkstyle == 'oneway' ? true : false)
			);
		}

		if (!$commentcol->is_none()) {
			if ($commentcol->is_contrast()) {
				$commentcol_in  = $link_in_colour->contrast();
				$commentcol_out = $link_out_colour->contrast();
			} else {
				$commentcol_in  = $commentcol;
				$commentcol_out = $commentcol;
			}

			$comment_colour_in  = $commentcol_in->gdallocate($image);
			$comment_colour_out = $commentcol_out->gdallocate($image);

			$this->DrawComments($image,[$comment_colour_in, $comment_colour_out],[$link_in_width * 1.1, $link_out_width * 1.1]);
		}

		if (cacti_sizeof($this->curvepoints) === 0) {
			return;
		}

		$curvelength = $this->curvepoints[cacti_count($this->curvepoints) - 1][2];

		// figure out where the labels should be, and what the angle of the curve is at that point
		[$q1_x, $q1_y, $junk, $q1_angle] = find_distance_coords_angle($this->curvepoints, ($this->labeloffset_out / 100) * $curvelength);
		[$q3_x, $q3_y, $junk, $q3_angle] = find_distance_coords_angle($this->curvepoints, ($this->labeloffset_in / 100) * $curvelength);

		// imageline($image, $q1_x+20*cos(deg2rad($q1_angle)),$q1_y-20*sin(deg2rad($q1_angle)), $q1_x-20*cos(deg2rad($q1_angle)), $q1_y+20*sin(deg2rad($q1_angle)), $this->owner->selected );
		// imageline($image, $q3_x+20*cos(deg2rad($q3_angle)),$q3_y-20*sin(deg2rad($q3_angle)), $q3_x-20*cos(deg2rad($q3_angle)), $q3_y+20*sin(deg2rad($q3_angle)), $this->owner->selected );

		// warn("$q1_angle $q3_angle\n");

		if (!is_null($q1_x)) {
			$outbound =  [
				$q1_x,
				$q1_y,
				0,
				0,
				$this->outpercent,
				$this->bandwidth_out,
				$q1_angle,
				OUT
			];

			$inbound =  [
				$q3_x,
				$q3_y,
				0,
				0,
				$this->inpercent,
				$this->bandwidth_in,
				$q3_angle,
				IN
			];

			if ($map->sizedebug) {
				$outbound[5] = $this->max_bandwidth_out;
				$inbound[5]  = $this->max_bandwidth_in;
			}

			if ($this->linkstyle == 'oneway') {
				$tasks = [$outbound];
			} else {
				$tasks = [$inbound, $outbound];
			}

			foreach ($tasks as $task) {
				$thelabel = '';

				$thelabel = $map->ProcessString($this->bwlabelformats[$task[7]], $this);

				if ($thelabel != '') {
					wm_debug('Bandwidth for label is ' . $task[5]);

					$padding = $this->get_hint('bwlabel_padding');

					// if screenshot_mode is enabled, wipe any letters to X and wipe any IP address to 127.0.0.1
					// hopefully that will preserve enough information to show cool stuff without leaking info
					if ($map->get_hint('screenshot_mode') == 1) {
						$thelabel = screenshotify($thelabel);
					}

					if ($this->labelboxstyle == 'angled') {
						$angle = $task[6];
					} else {
						$angle = 0;
					}

					$map->DrawLabelRotated($image, $task[0], $task[1], $angle, $thelabel, $this->bwfont, $padding,
						$this->name, $this->bwfontcolour, $this->bwboxcolour, $this->bwoutlinecolour, $map, $task[7]
					);

					// imagearc($image, $task[0], $task[1], 10,10,0,360,$map->selected);
				}
			}
		}
	}

	/**
	 * @return mixed
	 */
	function WriteConfig() {
		$output = '';

		if (!defined('TAB')) {
			define('TAB', "\t");
		}

		if (!defined('EOL')) {
			define('EOL', PHP_EOL);
		}

		if ($this->config_override != '') {
			$output = $this->config_override . EOL;
		} else {
			// $defdef = $this->owner->defaultlink;
			$dd = $this->owner->links[$this->template];

			wm_debug("Writing config for LINK {$this->name} against {$this->template}");

			$basic_params = [
				['width',             'WIDTH',            CONFIG_TYPE_LITERAL],
				['zorder',            'ZORDER',           CONFIG_TYPE_LITERAL],
				['overlibwidth',      'OVERLIBWIDTH',     CONFIG_TYPE_LITERAL],
				['overlibheight',     'OVERLIBHEIGHT',    CONFIG_TYPE_LITERAL],
				['arrowstyle',        'ARROWSTYLE',       CONFIG_TYPE_LITERAL],
				['viastyle',          'VIASTYLE',         CONFIG_TYPE_LITERAL],
				['linkstyle',         'LINKSTYLE',        CONFIG_TYPE_LITERAL],
				['splitpos',          'SPLITPOS',         CONFIG_TYPE_LITERAL],
				['duplex',            'DUPLEX',           CONFIG_TYPE_LITERAL],
				['commentstyle',      'COMMENTSTYLE',     CONFIG_TYPE_LITERAL],
				['commentcurve',      'COMMENTCURVE',     CONFIG_TYPE_LITERAL],
				['labelboxstyle',     'BWSTYLE',          CONFIG_TYPE_LITERAL],
			//	['usescale',        'USESCALE',       CONFIG_TYPE_LITERAL],

				['bwfont',            'BWFONT',           CONFIG_TYPE_LITERAL],
				['commentfont',       'COMMENTFONT',      CONFIG_TYPE_LITERAL],

				['bwoutlinecolour',   'BWOUTLINECOLOR',   CONFIG_TYPE_COLOR],
				['bwboxcolour',       'BWBOXCOLOR',       CONFIG_TYPE_COLOR],
				['outlinecolour',     'OUTLINECOLOR',     CONFIG_TYPE_COLOR],
				['commentfontcolour', 'COMMENTFONTCOLOR', CONFIG_TYPE_COLOR],
				['bwfontcolour',      'BWFONTCOLOR',      CONFIG_TYPE_COLOR]
			];

			// TEMPLATE must come first. DEFAULT
			if ($this->template != 'DEFAULT' && $this->template != ':: DEFAULT ::') {
				$output .= TAB . 'TEMPLATE ' . $this->template . EOL;
			}

			foreach ($basic_params as $param) {
				$field   = $param[0];
				$keyword = $param[1];

				// $output .= "# For $keyword: ".$this->$field." vs ".$dd->$field."\n";
				if ($this->$field != $dd->$field || ($field === 'commentstyle' && !empty($this->hints['editor_commentstyle_override']))) {
					if ($param[2] == CONFIG_TYPE_COLOR) {
						$output .= TAB . "$keyword " . render_colour($this->$field) . EOL;
					} elseif ($param[2] == CONFIG_TYPE_LITERAL) {
						$output .= TAB . "$keyword " . $this->$field . EOL;
					}
				}
			}

			$val        = $this->usescale . ' ' . $this->scaletype;
			$comparison = $dd->usescale . ' ' . $dd->scaletype;

			if (($val != $comparison)) {
				$output .= TAB . 'USESCALE ' . $val . EOL;
			}

			if ($this->infourl[IN] == $this->infourl[OUT]) {
				$dirs = [IN => '']; // only use the IN value, since they're both the same, but don't prefix the output keyword
			} else {
				$dirs = [IN => 'IN', OUT => 'OUT']; // the full monty two-keyword version
			}

			foreach ($dirs as $dir => $tdir) {
				if ($this->infourl[$dir] != $dd->infourl[$dir]) {
					$output .= TAB . $tdir . 'INFOURL ' . $this->infourl[$dir] . EOL;
				}
			}

			if ($this->overlibcaption[IN] == $this->overlibcaption[OUT]) {
				$dirs = [IN => '']; // only use the IN value, since they're both the same, but don't prefix the output keyword
			} else {
				$dirs = [IN => 'IN', OUT => 'OUT']; // the full monty two-keyword version
			}

			foreach ($dirs as $dir => $tdir) {
				if ($this->overlibcaption[$dir] != $dd->overlibcaption[$dir]) {
					$output .= TAB . $tdir . 'OVERLIBCAPTION ' . $this->overlibcaption[$dir] . EOL;
				}
			}

			if ($this->notestext[IN] == $this->notestext[OUT]) {
				$dirs = [IN => '']; // only use the IN value, since they're both the same, but don't prefix the output keyword
			} else {
				$dirs = [IN => 'IN', OUT => 'OUT']; // the full monty two-keyword version
			}

			foreach ($dirs as $dir => $tdir) {
				if ($this->notestext[$dir] != $dd->notestext[$dir]) {
					$output .= TAB . $tdir . 'NOTES ' . $this->notestext[$dir] . EOL;
				}
			}

			if ($this->overliburl[IN] == $this->overliburl[OUT]) {
				$dirs = [IN => '']; // only use the IN value, since they're both the same, but don't prefix the output keyword
			} else {
				$dirs = [IN => 'IN', OUT => 'OUT']; // the full monty two-keyword version
			}

			foreach ($dirs as $dir => $tdir) {
				if ($this->overliburl[$dir] != $dd->overliburl[$dir]) {
					$output .= TAB . $tdir . 'OVERLIBGRAPH ' . join(' ', $this->overliburl[$dir]) . EOL;
				}
			}

			// if formats have been set, but they're just the longform of the built-in styles, set them back to the built-in styles
			if ($this->labelstyle == '--' && $this->bwlabelformats[IN] == FMT_PERC_IN && $this->bwlabelformats[OUT] == FMT_PERC_OUT) {
				$this->labelstyle = 'percent';
			} elseif ($this->labelstyle == '--' && $this->bwlabelformats[IN] == FMT_BITS_IN && $this->bwlabelformats[OUT] == FMT_BITS_OUT) {
				$this->labelstyle = 'bits';
			} elseif ($this->labelstyle == '--' && $this->bwlabelformats[IN] == FMT_UNFORM_IN && $this->bwlabelformats[OUT] == FMT_UNFORM_OUT) {
				$this->labelstyle = 'unformatted';
			}

			// if specific formats have been set, then the style will be '--'
			// if it isn't then use the named style
			if ($this->labelstyle != $dd->labelstyle && $this->labelstyle != '--') {
				$output .= TAB . 'BWLABEL ' . $this->labelstyle . EOL;
			}

			// if either IN or OUT field changes, then both must be written because a regular BWLABEL can't do it
			// XXX this looks wrong
			$comparison  = $dd->bwlabelformats[IN];
			$comparison2 = $dd->bwlabelformats[OUT];

			if ($this->labelstyle == '--' && ($this->bwlabelformats[IN] != $comparison || $this->bwlabelformats[OUT] != '--')) {
				$output .= TAB . 'INBWFORMAT ' . $this->bwlabelformats[IN] . EOL;
				$output .= TAB . 'OUTBWFORMAT ' . $this->bwlabelformats[OUT] . EOL;
			}

			$comparison  = $dd->labeloffset_in;
			$comparison2 = $dd->labeloffset_out;

			if ($this->labeloffset_in != $comparison || $this->labeloffset_out != $comparison2 || !empty($this->hints['editor_labelpos_override'])) {
				$output .= TAB . 'BWLABELPOS ' . $this->labeloffset_in . ' ' . $this->labeloffset_out . EOL;
			}

			$comparison = $dd->commentoffset_in . ':' . $dd->commentoffset_out;
			$mine       = $this->commentoffset_in . ':' . $this->commentoffset_out;

			if ($mine != $comparison) {
				$output .= TAB . 'COMMENTPOS ' . $this->commentoffset_in . ' ' . $this->commentoffset_out . EOL;
			}

			$comparison = $dd->targets;

			if ($this->targets != $comparison) {
				$output .= TAB . 'TARGET';

				foreach ($this->targets as $target) {
					if (strpos($target[4], ' ') === false) {
						$output .= ' ' . $target[4];
					} else {
						$output .= ' "' . $target[4] . '"';
					}
				}

				$output .= EOL;
			}

			foreach ([IN, OUT] as $dir) {
				if ($dir == IN) {
					$tdir = 'IN';
				}

				if ($dir == OUT) {
					$tdir = 'OUT';
				}

				$comparison = $dd->comments[$dir];

				if ($this->comments[$dir] != $comparison) {
					$output .= TAB . $tdir . 'COMMENT ' . $this->comments[$dir] . EOL;
				}
			}

			if (isset($this->a) && isset($this->b)) {
				$output .= TAB . 'NODES ' . $this->a->name;

				if ($this->a_offset != 'C') {
					$output .= ':' . $this->a_offset;
				}

				$output .= ' ' . $this->b->name;

				if ($this->b_offset != 'C') {
					$output .= ':' . $this->b_offset;
				}

				$output .= EOL;
			}

			if (cacti_count($this->vialist) > 0) {
				foreach ($this->vialist as $via) {
					if (isset($via[2])) {
						$output .= sprintf(TAB . 'VIA %s %d %d' . EOL, $via[2],$via[0], $via[1]);
					} else {
						$output .= sprintf(TAB . 'VIA %d %d' . EOL, $via[0], $via[1]);
					}
				}
			}

			if ($this->max_bandwidth_in != $dd->max_bandwidth_in || $this->max_bandwidth_out != $dd->max_bandwidth_out || $this->name == 'DEFAULT') {
				if ($this->max_bandwidth_in == $this->max_bandwidth_out) {
					$output .= TAB . 'BANDWIDTH ' . $this->max_bandwidth_in_cfg . EOL;
				} else {
					$output .= TAB . 'BANDWIDTH ' . $this->max_bandwidth_in_cfg . ' ' . $this->max_bandwidth_out_cfg . EOL;
				}
			}

			foreach ($this->hints as $hintname=>$hint) {
				// all hints for DEFAULT node are for writing
				// only changed ones, or unique ones, otherwise
				if (in_array($hintname, ['editor_commentstyle_override', 'editor_labelpos_override'], true) || ($this->name == 'DEFAULT') || (isset($dd->hints[$hintname]) && $dd->hints[$hintname] != $hint) || (!isset($dd->hints[$hintname]))) {
					$output .= TAB . "SET $hintname $hint" . EOL;
				}
			}

			if ($output != '') {
				$output = 'LINK ' . $this->name . EOL . $output . EOL;
			}
		}

		return ($output);
	}

	/**
	 * @return mixed
	 */
	function asJS() {
		$js  = "\t\t\t";
		$js .= 'Links[' . js_escape($this->name) . '] = {';
		$js .= '"id":' . $this->id . ', ';

		if (isset($this->a)) {
			$js .= 'a:' . js_escape($this->a->name) . ', ';
			$js .= 'b:' . js_escape($this->b->name) . ', ';
		}

		$js .= 'width:"' . $this->width . '", ';
		$js .= 'target:';

		$tgt = '';

		foreach ($this->targets as $target) {
			if (strpos($target[4], ' ') === false) {
				$tgt .= $target[4] . ' ';
			} else {
				$tgt .= '"' . $target[4] . '" ';
			}
		}

		$js .= js_escape(trim($tgt));
		$js .= ', ';

		$js .= 'bw_in:' . js_escape($this->max_bandwidth_in_cfg) . ', ';
		$js .= 'bw_out:' . js_escape($this->max_bandwidth_out_cfg) . ', ';

		$js .= 'name:' . js_escape($this->name) . ', ';
		$js .= 'overlibwidth:"' . $this->overlibwidth . '", ';
		$js .= 'overlibheight:"' . $this->overlibheight . '", ';
		$js .= 'overlibcaption:' . js_escape($this->overlibcaption[IN]) . ', ';

		$base = $this->owner->links[$this->template];
		$customStyle = !empty($this->hints['editor_commentstyle_override']) || $this->commentstyle !== $base->commentstyle;
		$customPositions = !empty($this->hints['editor_labelpos_override']) || $this->labeloffset_in != $base->labeloffset_in || $this->labeloffset_out != $base->labeloffset_out;
		$js .= 'commentstylechoice:' . js_escape($customStyle ? $this->commentstyle : 'default') . ', ';
		$js .= 'labelposmode:' . js_escape($customPositions ? 'custom' : 'default') . ', ';
		$js .= 'labelposin:' . (float)$this->labeloffset_in . ', labelposout:' . (float)$this->labeloffset_out . ', ';
		$js .= 'commentin:' . js_escape($this->comments[IN]) . ', ';
		$js .= 'commentposin:' . intval($this->commentoffset_in) . ', ';

		$js .= 'commentout:' . js_escape($this->comments[OUT]) . ', ';
		$js .= 'commentposout:' . intval($this->commentoffset_out) . ', ';

		$js .= 'infourl:' . js_escape($this->infourl[IN]) . ', ';
		$js .= 'viastyle:' . js_escape($this->viastyle) . ', ';

		$js .= 'overliburl:' . js_escape(join(' ', $this->overliburl[IN]));

		$js .= "};\n";
		$js .= "\t\t\t" . 'LinkIDs["L' . $this->id . '"] = ' . js_escape($this->name) . ";\n";

		return $js;
	}

	/**
	 * @param bool $complete
	 * @return mixed
	 */
	function asJSON($complete = true) {
		$js  = '';
		$js .= '' . js_escape($this->name) . ': {';
		$js .= '"id":' . $this->id . ', ';

		if (isset($this->a)) {
			$js .= '"a":' . js_escape($this->a->name) . ', ';
			$js .= '"b":' . js_escape($this->b->name) . ', ';
		}

		if ($complete) {
			$js .= '"infourl":' . js_escape($this->infourl[IN]) . ', ';
			$js .= '"overliburl":' . js_escape(join(' ', $this->overliburl[IN])) . ', ';
			$js .= '"width":"' . $this->width . '", ';
			$js .= '"target":';

			$tgt = '';

			foreach ($this->targets as $target) {
				$tgt .= $target[4] . ' ';
			}

			$js .= js_escape(trim($tgt));
			$js .= ', ';

			$js .= '"bw_in":' . js_escape($this->max_bandwidth_in_cfg) . ', ';
			$js .= '"bw_out":' . js_escape($this->max_bandwidth_out_cfg) . ', ';

			$js .= '"name":' . js_escape($this->name) . ', ';
			$js .= '"overlibwidth":"' . $this->overlibwidth . '", ';
			$js .= '"overlibheight":"' . $this->overlibheight . '", ';
			$js .= '"overlibcaption":' . js_escape($this->overlibcaption[IN]) . ', ';
		}

		$vias = '"via": [';

		foreach ($this->vialist as $via) {
			$vias .= sprintf('[%d,%d,\'%s\'],', $via[0], $via[1],$via[2]);
		}

		$vias .= '],';
		$vias  = str_replace('],],', ']]', $vias);
		$vias  = str_replace('[],', '[]', $vias);

		$js .= $vias;
		$js .= "},\n";

		return $js;
	}
}
