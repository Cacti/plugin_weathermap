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

// common code used by the poller, the manual-run from the Cacti UI, and from the command-line manual-run.
// this is the easiest way to keep it all consistent!

/**
 * The map list's warning that the last poller run did not finish.
 *
 * Shown when the last run took longer than the poller interval and stopped on
 * a different map from the one it last finished. The map name comes from a
 * setting written by the poller, so it is encoded.
 *
 * @param string $last_started     Config file of the last map started.
 * @param string $last_finished    Config file of the last map finished.
 * @param int    $last_start_time  When the last run started (Unix time).
 * @param int    $last_finish_time When the last run finished (Unix time).
 * @param int    $poller_interval  Cacti's poller interval in seconds.
 *
 * @return string The warning HTML, or an empty string when there is nothing to report.
 */
function weathermap_poller_warning_html($last_started, $last_finished, $last_start_time, $last_finish_time, $poller_interval) {
	if (($last_finish_time - $last_start_time) <= $poller_interval || $last_started == $last_finished || $last_started == '') {
		return '';
	}

	return '<div align="center" class="wm_warning"><p>'
		. __esc('Last time it ran, Weathermap did NOT complete it\'s run. It failed during processing for \'%s\'', $last_started, 'weathermap')
		. __('This <strong>may</strong> have affected other plugins that run during the poller process.', 'weathermap') . '</p><p>'
		. __('You should either disable this Map, or fault-find. Possible causes include memory_limit issues. The log may have more information.', 'weathermap')
		. '</p></div>';
}

/**
 * Confines a user-configured output path to the plugin's own output directory.
 *
 * The OUTPUTFILE / HTMLOUTPUTFILE / IMAGEOUTPUTFILE / DATAOUTPUTFILE map
 * directives name a file the poller then writes.  A map config can be authored
 * by anyone holding the "Manage Weathermap" or "Edit Weathermaps" permission,
 * so those values are not trusted: without this check an absolute path or one
 * containing "../" lets the poller (or the "rebuild now" web request) write or
 * overwrite an arbitrary file as its own user.
 *
 * Accepted values:
 *   - a file name, such as "network.prod.png" or "Core Links.HTML", written
 *     into $outdir;
 *   - a path whose directory resolves to $outdir itself, such as
 *     "output/map.png" (relative to the plugin directory, which is where the
 *     poller runs) or an absolute path into the output directory, so existing
 *     configs that already pointed there keep working.
 *
 * The file name must start with a letter or digit, may contain letters,
 * digits, spaces, dots, underscores and hyphens, and must end in one of the
 * extensions in $allowed_exts (any case).  A name with a script-handler
 * segment such as "map.php.png" is refused, because some web server
 * configurations run a file by any of its extensions.
 *
 * Each directive passes only the extensions it legitimately produces, so a
 * directive cannot write a file of another kind.  DATAOUTPUTFILE in particular
 * is held to data-only extensions: the poller renders output/weathermap_<id>.html
 * through include(), and a data file holds node and link names verbatim, which
 * the config parser lets carry PHP, so an includable .html data file would run
 * as code when that map is shown in the graph tree.
 *
 * An existing destination is refused when it is a symbolic link or has more
 * than one hard link, since writing it would change a file outside $outdir.
 *
 * @param string        $path         The raw path from the map directive.
 * @param string        $outdir       The plugin's output directory (absolute).
 * @param array<string> $allowed_exts Lower-case extensions (no dot) this
 *                                    directive may produce; defaults to every
 *                                    output extension the directives support.
 * @return string|false  The absolute path to write, or false if it is unsafe
 *                       or the output directory cannot be resolved.
 */
function weathermap_confine_output_path($path, $outdir, $allowed_exts = ['html', 'htm', 'png', 'jpg', 'jpeg', 'gif', 'txt', 'dat', 'tsv']) {
	if (!is_string($path) || $path === '' || strpos($path, "\0") !== false) {
		return false;
	}

	$base = realpath($outdir);

	if ($base === false) {
		return false;
	}

	$separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
	$cut        = max(strrpos($path, '/'), DIRECTORY_SEPARATOR === '\\' ? strrpos($path, '\\') : false);

	if ($cut === false) {
		$name = $path;
	} else {
		$name = substr($path, $cut + 1);
		$dir  = substr($path, 0, $cut);

		// a relative directory is taken from the plugin directory, the
		// poller's working directory and the parent of $outdir
		$absolute = $dir !== '' && (strpos($separators, $dir[0]) !== false || preg_match('/^[A-Za-z]:/', $dir) === 1);
		$resolved = realpath($absolute ? $dir : ($dir === '' ? DIRECTORY_SEPARATOR : dirname(rtrim($outdir, $separators)) . DIRECTORY_SEPARATOR . $dir));

		if ($resolved !== $base) {
			return false;
		}
	}

	// The first character must be a letter or digit, so '.', '..' and
	// dotfiles such as .htaccess are rejected without a separate check.
	if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]*\.([A-Za-z0-9]+)$/', $name, $ext)) {
		return false;
	}

	// Each directive only accepts the extensions it legitimately produces.
	if (!in_array(strtolower($ext[1]), $allowed_exts, true)) {
		return false;
	}

	// The poller writes <filehash>.* for every map, and the graph tree reads
	// weathermap_<id>.html, so a directive cannot take over those names.
	if (preg_match('/^(weathermap_\d+\.html?|[0-9a-f]{20}(\..*)?)$/i', $name)) {
		return false;
	}

	foreach (array_slice(explode('.', $name), 1, -1) as $segment) {
		if (preg_match('/^(php\d*|pht|phtml|phar|phps|cgi|pl|py|sh|shtml|asp|aspx|jsp)$/i', $segment)) {
			return false;
		}
	}

	$target = $base . DIRECTORY_SEPARATOR . $name;

	clearstatcache(true, $target);

	if (is_link($target)) {
		return false;
	}

	if (file_exists($target)) {
		$stat = @stat($target);

		if ($stat === false || !is_file($target) || $stat['nlink'] > 1) {
			return false;
		}
	}

	return $target;
}

/**
 * @param string $note
 * @return void
 */
function weathermap_memory_check($note = 'MEM') {
	if (function_exists('memory_get_usage')) {
		$mem_used    = nice_bandwidth(memory_get_usage());
		$mem_allowed = ini_get('memory_limit');

		wm_debug("$note: memory_get_usage() says " . $mem_used . 'Bytes used. Limit is ' . $mem_allowed);
	}
}

/**
 * Check one crontab field against a time value.
 *
 * @param int|string $value       The current value of the field.
 * @param mixed      $checkstring The crontab field, such as *, 5, 1-5 or *\/15.
 * @param int        $min         The lowest value of the field; a * step counts from it.
 *
 * @return bool True when the field matches the value.
 */
function weathermap_cron_part($value, $checkstring, $min = 0) {
	$value = (int) $value;

	// Each comma-separated item is *, N or N-M, optionally followed by /step.
	foreach (explode(',', (string) $checkstring) as $item) {
		if (!preg_match('/^(\*|(\d+)(?:-(\d+))?)(?:\/(\d+))?$/', trim($item), $matches)) {
			continue;
		}

		$step = isset($matches[4]) && $matches[4] !== '' ? (int) $matches[4] : 1;

		if ($step < 1) {
			continue;
		}

		if ($matches[1] == '*') {
			// */2 in the day or month field means 1, 3, 5 ..., as in crontab.
			if (($value - $min) % $step == 0) {
				return true;
			}

			continue;
		}

		// N/step runs from N to the end of the field, even when the step is 1.
		$has_step = isset($matches[4]) && $matches[4] !== '';
		$low      = (int) $matches[2];
		$high     = isset($matches[3]) && $matches[3] !== '' ? (int) $matches[3] : ($has_step ? PHP_INT_MAX : $low);

		if ($value >= $low && $value <= $high && ($value - $low) % $step == 0) {
			return true;
		}
	}

	return false;
}

/**
 * Check a map's crontab-style schedule against a time.
 *
 * Fields left off the end count as *. As in crontab, Sunday is 0 or 7, and
 * when both the day of month and the day of week are restricted, a time
 * that matches either one runs the map.
 *
 * @param mixed  $time   The Unix time to check.
 * @param string $string The schedule: minute hour day month weekday.
 *
 * @return bool True when the map is due.
 */
function weathermap_check_cron($time, $string) {
	$string = trim((string) $string);

	if ($string == '' || $string == '*') {
		return (true);
	}

	$lt = localtime($time, true);

	[$minute, $hour, $day, $month, $wday] = array_pad(preg_split('/\s+/', $string) ?: [], 5, '*');

	$matched = weathermap_cron_part($lt['tm_min'], $minute)
		&& weathermap_cron_part($lt['tm_hour'], $hour)
		&& weathermap_cron_part($lt['tm_mon'] + 1, $month, 1);

	$day_matched  = weathermap_cron_part($lt['tm_mday'], $day, 1);
	$wday_matched = weathermap_cron_part($lt['tm_wday'], $wday) || ($lt['tm_wday'] == 0 && weathermap_cron_part(7, $wday));

	// crontab treats a field that starts with * (such as */2) as unrestricted here.
	if (substr(trim($day), 0, 1) != '*' && substr(trim($wday), 0, 1) != '*') {
		return $matched && ($day_matched || $wday_matched);
	}

	return $matched && $day_matched && $wday_matched;
}

/**
 * Read a regular managed raster only after successful decoding.
 * @param string $path Asset filename.
 * @return string|false Validated image bytes, or false.
 */
function weathermap_read_raster($path) {
	if (is_link($path) || !is_file($path) || !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'gif'], true)) return false;
	$contents = @file_get_contents($path);
	if ($contents === false) return false;
	$info = @getimagesizefromstring($contents);
	if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF], true)) return false;
	set_error_handler(function () { return true; }, E_WARNING);
	try { $image = imagecreatefromstring($contents); } finally { restore_error_handler(); }
	if ($image === false) return false;
	return $contents;
}

/**
 * Stage a complete legacy asset copy while keeping every old map reference usable.
 *
 * @param string $old Source asset path.
 * @param string $new New asset path.
 * @return bool Whether a complete copy was reserved at the destination.
 */
function weathermap_stage_asset_copy($old, $new) {
	global $config;
	require_once __DIR__ . '/WeatherMap.config.php';
	$root = realpath($config['base_path'] . '/plugins/weathermap');
	$source = realpath($old);
	$destination = realpath(dirname($new));
	if ($root === false || $source === false || $destination === false) return false;
	$root = str_replace('\\', '/', $root); $source = str_replace('\\', '/', $source); $destination = str_replace('\\', '/', $destination);
	if (!str_starts_with($source, $root . '/')
		|| !in_array($destination, [$root . '/images/objects', $root . '/images/backgrounds'], true)
		|| !in_array(strtolower(pathinfo($source, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'gif'], true)) return false;
	$contents = weathermap_read_raster($source);
	if ($contents === false) return false;
	return \WeathermapConfig\atomicWrite($new, $contents, false, null, true);
}

/**
 * @return void
 */
function weathermap_repair_maps() {
	global $config;

	$mydir = $config['base_path'] . '/plugins/weathermap/';

	include_once($mydir . 'lib/WeatherMap.class.php');

	$outdir  = $mydir . 'output';
	$confdir = $mydir . 'configs';

	$mapcount = 0;

	wm_debug('My Dir is: ' . $mydir);

	$maps = db_fetch_assoc('SELECT * FROM weathermap_maps');

	chdir($mydir);

	if (cacti_sizeof($maps)) {
		foreach ($maps as $map) {
			$changes     = 0;
			$outcontents = [];

			$configfile = $confdir . '/' . $map['configfile'];

			wm_debug('---------------------------------------------');
			wm_debug("Processing Map File $configfile");

			if (!is_file($configfile) || !is_writable($configfile)) continue;
			$contents = file($configfile);
			if ($contents === false) continue;
			$revision = hash('sha256', implode('', $contents));
			require_once __DIR__ . '/WeatherMap.config.php';
			$repairLock = \WeathermapConfig\acquire($confdir);
			if (!$repairLock) { wm_warn('Unable to lock repaired configuration: ' . $configfile . ' [WMPOLL13]'); continue; }
			try {
				if (file_exists($configfile) && is_writable($configfile)) {

					foreach ($contents as $line) {
						if (strpos($line, 'BACKGROUND') !== false) {
							$parts   = explode('BACKGROUND', $line);
							$dirgood = false;
							$bgfile  = trim($parts[1]);

							if (strpos($bgfile, 'images/backgrounds/') === false) {
								wm_debug('Found background file reference in old location: ' . $bgfile);

								if (weathermap_read_raster($mydir . 'images/backgrounds/' . basename($bgfile)) !== false) {
									wm_debug('Background file found in new location! Updating path only.');

									$line = 'BACKGROUND images/backgrounds/' . basename($bgfile);

									$changes++;
								} else {
									wm_debug('Background file not found in new location! Attempting to move.');

									if (!is_dir($mydir . 'images/backgrounds')) {
										$dirgood = mkdir($mydir . 'images/backgrounds');
									} else {
										$dirgood = true;
									}

									if ($dirgood && file_exists($mydir . $bgfile)) {
										wm_debug('Found background file on disk: ' . $mydir . $bgfile . ' relocating!');

										$old = $mydir . $bgfile;
										$new = $mydir . 'images/backgrounds/' . basename($bgfile);

										if (is_readable($mydir . $bgfile)) {
											if (is_readable($old) && is_writeable(dirname($new))) {
												if (weathermap_stage_asset_copy($old, $new)) {
													$line = 'BACKGROUND images/backgrounds/' . basename($bgfile);
													$changes++;
												} else {
													wm_warn(sprintf('Unable to move BACKGROUND %s to %s, Permission error [WMPOLL09]', $old, $new));
												}
											} else {
												wm_warn(sprintf('Unable to move BACKGROUND %s to %s, Permission error [WMPOLL09]', $old, $new));
											}
										} else {
											wm_warn(sprintf('Unable to move BACKGROUND %s to %s, Permission error [WMPOLL09]', $old, $new));
										}
									} else {
										wm_warn(sprintf('BACKGROUND file not found on disk: %s skipping! [WMPOLL10]', $mydir . $bgfile));
									}
								}
							} elseif (strpos($bgfile, 'images/backgrounds/') !== false) {
								wm_debug('Found background file reference in correct location: ' . $bgfile);
							}
						} elseif (strpos($line, 'ICON') !== false) {
							/**
							 * We are looking at the ICON parameter.  It can take two forms.  The first form is
							 * a path to a filename, or the pattern as follows
							 *
							 * ICON height width type
							 *
							 * Types include:
							 *
							 * - box - a square cornered box
							 * - rbox - a round cornered box
							 * - round - a circle or an ellipse
							 * - inpie & outpie to produce a pie chart of either the in or out value relative to it's maximum
							 * - nlink - to produce a circular 'yin-yang' style symbox with each half showing the in and out values
							 *
							 */
							$parts   = explode('ICON', $line);
							$dirgood = false;
							$attribs = preg_split('/\s+/', trim($parts[1]));

							if (cacti_sizeof($attribs) == 1 || (cacti_sizeof($attribs) == 3 && ctype_digit($attribs[0]) && ctype_digit($attribs[1]))) {
								$objfile = end($attribs);
								$dimensions = cacti_sizeof($attribs) == 3 ? $attribs[0] . ' ' . $attribs[1] . ' ' : '';
								if (in_array(strtolower($objfile), ['box', 'rbox', 'round', 'inpie', 'outpie', 'gauge', 'nink', 'nlink', 'none'], true)) { $outcontents[] = rtrim($line); continue; }

								if (strpos($objfile, 'images/objects/') === false) {
									wm_debug('Found icon file reference in old location: ' . $objfile);

									if (weathermap_read_raster($mydir . 'images/objects/' . basename($objfile)) !== false) {
										wm_debug('Found file already in new location! Updating path only.');

										$line = "\tICON " . $dimensions . "images/objects/" . basename($objfile);

										$changes++;
									} else {
										if (!is_dir($mydir . 'images/objects')) {
											$dirgood = mkdir($mydir . 'images/objects');
										} else {
											$dirgood = true;
										}

										if ($dirgood && file_exists($mydir . $objfile)) {
											wm_debug('Object file found on disk: ' . $mydir . $objfile . ' relocating!');

											$old = $mydir . $objfile;
											$new = $mydir . 'images/objects/' . basename($objfile);

											if (is_readable($mydir . $objfile)) {
												if (is_readable($old) && is_writeable(dirname($new))) {
													if (weathermap_stage_asset_copy($old, $new)) {
														$line = "\tICON " . $dimensions . "images/objects/" . basename($objfile);
														$changes++;
													} else {
														wm_warn(sprintf('Unable to move ICONFILE %s to %s, Permission error [WMPOLL11]', $old, $new));
													}
												} else {
													wm_warn(sprintf('Unable to move ICONFILE %s to %s, Permission error [WMPOLL11]', $old, $new));
												}
											} else {
												wm_warn(sprintf('Unable to move ICONFILE %s to %s, Permission error [WMPOLL11]', $old, $new));
											}
										} else {
											wm_warn(sprintf('ICONFILE file not found on disk: %s skipping! [WMPOLL12]', $mydir . $objfile));
										}
									}
								} elseif (strpos($objfile, 'images/objects/') !== false) {
									wm_debug('Found object file reference in correct location: ' . $objfile);
								}
							}
						}

						$outcontents[] = rtrim($line);
					}
				}

				if ($changes) {
					wm_debug('Writing updated file to: ' . $configfile);
					require_once __DIR__ . '/WeatherMap.config.php';
					if (!\WeathermapConfig\atomicWrite($configfile, implode("\n", $outcontents), true, $revision, false, $repairLock)) {
						wm_warn('Unable to save repaired configuration: ' . $configfile . ' [WMPOLL13]');
					}
				} else {
					wm_debug('File has correct BACKGROUND and ICON paths: ' . $configfile);
				}
			} finally { \WeathermapConfig\release($repairLock); }
		}
	}
}

/**
 * Replace an output file in one step.
 *
 * The contents go to a temporary file in the same directory, which then
 * replaces the target with rename(), so a reader sees either the old file
 * or the new one, never a partly written one.
 *
 * @param string $file     The output file to replace.
 * @param string $contents The new contents.
 *
 * @return bool True when the file was replaced.
 */
function weathermap_replace_output($file, $contents) {
	$temp = $file . '.tmp' . getmypid();

	if (file_put_contents($temp, $contents) === false || !rename($temp, $file)) {
		if (is_file($temp)) {
			unlink($temp); // nosemgrep: php.lang.security.unlink-use.unlink-use -- temporary file beside a confined output path
		}

		return false;
	}

	return true;
}

/**
 * Write a map's HTML page, logging why when it cannot be written.
 *
 * @param string $file The HTML file to replace.
 * @param string $html The page contents.
 *
 * @return void
 */
function weathermap_write_html($file, $html) {
	if (!(is_dir(dirname($file)) && is_writable(dirname($file))) && !is_writable($file)) {
		wm_warn('Failed to write or create ' . $file . ' - permissions of output directory are wrong? [WMPOLL03]');
	} elseif (weathermap_replace_output($file, $html)) {
		wm_debug("Wrote HTML to $file");
	} elseif (file_exists($file)) {
		wm_warn("Failed to overwrite $file - permissions of existing file are wrong? [WMPOLL02]");
	} else {
		wm_warn("Failed to create $file - permissions of output directory are wrong? [WMPOLL03]");
	}
}

/**
 * Write a map's data values file through a temporary file in the same directory.
 *
 * @param WeatherMap $wmap The rendered map.
 * @param string     $file The data file to replace.
 *
 * @return void
 */
function weathermap_write_data_file($wmap, $file) {
	$temp = $file . '.tmp' . getmypid();

	try {
		$wmap->WriteDataFile($temp);

		if (is_file($temp)) {
			rename($temp, $file);
		}
	} finally {
		// left behind when writing or renaming failed
		if (is_file($temp)) {
			unlink($temp); // nosemgrep: php.lang.security.unlink-use.unlink-use -- temporary file beside a confined output path
		}
	}
}

/**
 * Open the render lock file, which the poller and manual rebuilds share.
 *
 * A file created by another account (for example a rebuild run as root)
 * may not be writable, so it is opened read-only then; flock() works on
 * either.
 *
 * @param string $file The lock file path.
 *
 * @return resource|false The open lock file, or false when it cannot be opened.
 */
function weathermap_open_render_lock($file) {
	return is_file($file) && !is_writable($file) ? fopen($file, 'r') : fopen($file, 'c');
}

/**
 * Take the render lock on an open lock file.
 *
 * A run that cannot open or lock the file (for example on a filesystem
 * without lock support) renders without the lock rather than not at all.
 * Only a non-waiting run that finds the lock held is skipped.
 *
 * @param resource|false $handle The open lock file, or false.
 * @param bool           $wait   Wait for a render that holds the lock.
 *
 * @return resource|false|null The locked file; false to render without the
 *                             lock; null when the run should be skipped.
 */
function weathermap_lock_render($handle, $wait) {
	if ($handle === false) {
		wm_warn('Cannot open the render lock file - renders may overlap. [WMPOLL15]');

		return false;
	}

	if (flock($handle, $wait ? LOCK_EX : LOCK_EX | LOCK_NB, $would_block)) {
		return $handle;
	}

	fclose($handle);

	if (!$wait && $would_block) {
		wm_warn('Another map render is running; this request was skipped. [WMPOLL16]');

		return null;
	}

	wm_warn('Cannot lock the render lock file - renders may overlap. [WMPOLL15]');

	return false;
}

/**
 * Render the active maps that are due, or the given maps.
 *
 * @param mixed $mydir The plugin directory.
 * @param bool  $force Render every selected map whatever its schedule.
 * @param array $maps  Map ids to render; empty for all maps.
 * @param bool  $wait  Wait for another render to finish; when false, return
 *                     false at once if one is running.
 *
 * @return bool False when another render was running and $wait is false.
 */
function weathermap_run_maps($mydir, $force = false, $maps = [], $wait = true) {
	global $config;
	global $weathermap_debugging;
	global $weathermap_map;
	global $weathermap_warncount;
	global $weathermap_poller_start_time;
	global $weathermap_error_suppress;

	include_once($mydir . '/lib/HTML_ImageMap.class.php');
	include_once($mydir . '/lib/WeatherMap.class.php');

	// Check and enable boost support if it's enabled
	weathermap_check_set_boost();

	$total_warnings = 0;
	$warning_notes  = '';

	$start_time = time();

	if ($weathermap_poller_start_time == 0) {
		$weathermap_poller_start_time = $start_time;
	}

	if ($force) {
		cacti_log('NOTE: Weathermap Run is a Force Run', false, 'WEATHERMAP');
	}

	$outdir  = $mydir . '/output';
	$confdir = $mydir . '/configs';

	$mapcount = 0;

	// take our debugging cue from the poller - turn on Poller debugging to get weathermap debugging
	if (read_config_option('log_verbosity') >= POLLER_VERBOSITY_DEBUG || read_config_option('weathermap_debug') == 'on') {
		$weathermap_debugging = true;
		$mode_message         = 'DEBUG mode is on';
	} else {
		$mode_message = 'Normal logging mode. Turn on DEBUG in Cacti for more information';
	}

	$quietlogging = read_config_option('weathermap_quiet_logging');

	$total_start = microtime(true);

	weathermap_memory_check('MEM Initial');

	// move to the weathermap folder so all those relatives paths don't *have* to be absolute
	$orig_cwd = (string) getcwd();

	chdir($mydir);

	if (!$force && !cacti_sizeof($maps)) {
		set_config_option('weathermap_last_start_time', time());
	}

	// first, see if the output directory even exists
	if (is_dir($outdir) && is_writable($outdir)) {
		// The poller and manual rebuilds take this lock in turn, so two runs
		// never write the same output files at once. It is released when the
		// process ends, even if the run does not finish.
		$render_lock = weathermap_lock_render(weathermap_open_render_lock($outdir . '/.weathermap-render.lock'), $wait);

		if ($render_lock === null) {
			chdir($orig_cwd);

			return false;
		}

		if (cacti_sizeof($maps)) {
			$sql_where = 'AND m.id IN (' . implode(', ', $maps) . ')';
		} else {
			$sql_where = '';
		}

		$queryrows = db_fetch_assoc("SELECT m.*, g.name AS groupname
			FROM weathermap_maps m, weathermap_groups g
			WHERE m.group_id = g.id
			AND active = 'on'
			$sql_where
			ORDER BY sortorder, id");

		if (is_array($queryrows)) {
			wm_debug('Iterating all maps.');

			$imageformat  = strtolower(read_config_option('weathermap_output_format'));
			$rrdtool_path = read_config_option('path_rrdtool');

			foreach ($queryrows as $map) {
				$start = microtime(true);

				// reset the warning counter and the previous map's suppressed warnings
				$weathermap_warncount      = 0;
				$weathermap_error_suppress = [];

				if ($map['filehash'] == '') {
					db_execute_prepared('UPDATE weathermap_maps
						SET filehash = LEFT(MD5(CONCAT(id, configfile, rand())), 20)
						WHERE id = ?',
						[$map['id']]);

					$map['filehash'] = db_fetch_cell_prepared('SELECT filehash
						FROM weathermap_maps
						WHERE id = ?',
						[$map['id']]);
				}

				// this is what will prefix log entries for this map
				$weathermap_map = '[Map ' . $map['id'] . '] ' . $map['configfile'];

				wm_debug('FIRST TOUCH');

				if (weathermap_check_cron($weathermap_poller_start_time, $map['schedule']) || $force) {
					$mapfile        = $confdir . '/' . $map['configfile'];
					$htmlfile       = $outdir . '/' . $map['filehash'] . '.html';
					$imagefile      = $outdir . '/' . $map['filehash'] . '.' . $imageformat;
					$thumbimagefile = $outdir . '/' . $map['filehash'] . '.thumb.' . $imageformat;
					$resultsfile    = $outdir . '/' . $map['filehash'] . '.results.txt';
					// DrawMap() picks the encoder from this name, so it carries the configured format.
					$tempfile       = $outdir . '/' . $map['filehash'] . '.tmp.' . (in_array($imageformat, ['jpg', 'gif'], true) ? $imageformat : 'png');
					$thumbtempfile  = $outdir . '/' . $map['filehash'] . '.thumb.tmp.' . (in_array($imageformat, ['jpg', 'gif'], true) ? $imageformat : 'png');

					if (file_exists($mapfile)) {
						// One map that fails is logged and skipped; the rest of the run goes on.
						try {
							wm_debug("Map: $mapfile -> $htmlfile & $imagefile");

							if (!$force && !cacti_sizeof($maps)) {
								set_config_option('weathermap_last_started_file', $weathermap_map);
							}

							$map_start = time();

							weathermap_memory_check("MEM starting $mapcount");

							$wmap          = new WeatherMap;
							$wmap->context = 'cacti';

							// we can grab the rrdtool path from Cacti's config, in this case
							$wmap->rrdtool = $rrdtool_path;

							$wmap->ReadConfig($mapfile);

							$wmap->add_hint('mapgroup', $map['groupname']);
							$wmap->add_hint('mapgroupextra', ($map['group_id'] == 1 ? '' : $map['groupname']));

							// in the order of precedence - global extras, group extras, and finally map extras
							$queries   = [];
							$queries[] = 'SELECT * FROM weathermap_settings WHERE mapid = 0 AND groupid = 0';
							$queries[] = 'SELECT * FROM weathermap_settings WHERE mapid = 0 AND groupid = ' . intval($map['group_id']);
							$queries[] = 'SELECT * FROM weathermap_settings WHERE mapid = ' . intval($map['id']);

							foreach ($queries as $sql) {
								$settingrows = db_fetch_assoc($sql);

								if (cacti_sizeof($settingrows)) {
									foreach ($settingrows as $setting) {
										$set_it = false;

										if ($setting['mapid'] == 0 && $setting['groupid'] == 0) {
											wm_debug('Setting additional (all maps) option: ' . $setting['optname'] . " to '" . $setting['optvalue'] . "'");
											$set_it = true;
										} elseif ($setting['groupid'] != 0) {
											wm_debug('Setting additional (all maps in group) option: ' . $setting['optname'] . " to '" . $setting['optvalue'] . "'");
											$set_it = true;
										} else {
											wm_debug('Setting additional map-global option: ' . $setting['optname'] . " to '" . $setting['optvalue'] . "'");
											$set_it = true;
										}

										if ($set_it) {
											$wmap->add_hint($setting['optname'], $setting['optvalue']);

											if (substr($setting['optname'], 0, 7) == 'nowarn_') {
												$code                        = strtoupper(substr($setting['optname'], 7));
												$weathermap_error_suppress[] = $code;
											}
										}
									}
								}
							}

							weathermap_memory_check("MEM postread $mapcount");
							$wmap->ReadData();
							weathermap_memory_check("MEM postdata $mapcount");

							// why did I change this before? It's useful...
							// $wmap->imageuri = $config['url_path'].'/plugins/weathermap/output/weathermap_'.$map['id'].".".$imageformat;
							$configured_imageuri = $wmap->imageuri;
							$wmap->imageuri      = $config['url_path'] . 'plugins/weathermap/weathermap-cacti-plugin.php?action=viewimage&id=' . $map['filehash'] . '&time=' . time();

							weathermap_memory_check("MEM pre-render $mapcount");

							// Write the image to a temporary file first - it turns out that libpng is not that fast
							// and this way we avoid showing half a map
							$wmap->DrawMap($tempfile, $thumbtempfile, read_config_option('weathermap_thumbsize'));

							// Build the page before the new image goes live, so an error here
							// leaves the previous image and page together.
							$html = $wmap->MakeHTML('weathermap_' . $map['filehash'] . '_imap');

							// Don't move anything if the image saving failed; rename() replaces
							// the previous file in one step, so a viewer never sees it missing.
							foreach ([$tempfile => $imagefile, $thumbtempfile => $thumbimagefile] as $from => $to) {
								if (file_exists($from)) {
									rename($from, $to);
								}
							}

							wm_debug("Wrote map to $imagefile and $thumbimagefile");

							weathermap_write_html($htmlfile, $html);

							weathermap_write_data_file($wmap, $resultsfile);

							// if the user explicitly defined a data file, write it there too
							if ($wmap->dataoutputfile) {
								$safedatafile = weathermap_confine_output_path($wmap->dataoutputfile, $outdir, ['txt', 'dat', 'tsv']);

								if ($safedatafile !== false) {
									weathermap_write_data_file($wmap, $safedatafile);
								} else {
									wm_warn('Ignoring DATAOUTPUTFILE outside the output directory: ' . $wmap->dataoutputfile . ' [WMPOLL08]');
								}
							}

							// put back the configured imageuri
							$wmap->imageuri = $configured_imageuri;

							/**
							 * If an htmloutputfile was configured, output the HTML there too.
							 * We need to make the htmloutputfile standalone and to include
							 * things like onhover events.  So, we will add some additional
							 * libraries once covered by overlib.js prior to 1.4.
							 */
							if ($wmap->htmloutputfile != '') {
								$htmlfile = weathermap_confine_output_path($wmap->htmloutputfile, $outdir, ['html', 'htm']);

								if ($htmlfile === false) {
									wm_warn('Ignoring HTMLOUTPUTFILE outside the output directory: ' . $wmap->htmloutputfile . ' [WMPOLL08]');
								} else {
									weathermap_write_html($htmlfile, $wmap->MakeHTML('weathermap_' . $map['filehash'] . '_imap', true));
								}
							}

							// copy the existing image file to the configured location too
							if ($wmap->imageoutputfile != '' && $wmap->imageoutputfile != 'weathermap.png' && file_exists($imagefile)) {
								$safeimagefile = weathermap_confine_output_path($wmap->imageoutputfile, $outdir, ['png', 'jpg', 'jpeg', 'gif']);

								if ($safeimagefile !== false) {
									weathermap_replace_output($safeimagefile, (string) file_get_contents($imagefile));
								} else {
									wm_warn('Ignoring IMAGEOUTPUTFILE outside the output directory: ' . $wmap->imageoutputfile . ' [WMPOLL08]');
								}
							}

							$processed_title = $wmap->ProcessString($wmap->title, $wmap);

							db_execute_prepared('UPDATE weathermap_maps
								SET titlecache = ?
								WHERE id = ?',
								[$processed_title, intval($map['id'])]);

							if (intval($wmap->thumb_width) > 0) {
								db_execute_prepared('UPDATE weathermap_maps
									SET thumb_width = ?, thumb_height = ?
									WHERE id = ?',
									[intval($wmap->thumb_width), intval($wmap->thumb_height), intval($map['id'])]);
							}

							$wmap->CleanUp();
							unset($wmap);

							$map_duration = time() - $map_start;

							wm_debug("TIME: $mapfile took $map_duration seconds.");

							weathermap_memory_check("MEM after $mapcount");

							$mapcount++;

							if (!$force && !cacti_sizeof($maps)) {
								set_config_option('weathermap_last_finished_file', $weathermap_map);
							}
						} catch (Throwable $e) {
							wm_warn('Map rendering failed: ' . $e->getMessage() . ' [WMPOLL14]');

							// Leave the previous output in place and the plugin directory current.
							foreach ([$tempfile, $thumbtempfile] as $leftover) {
								if (file_exists($leftover)) {
									unlink($leftover); // nosemgrep: php.lang.security.unlink-use.unlink-use -- path derived from plugin output dir, not user input
								}
							}

							if (isset($wmap)) {
								$wmap->CleanUp();
								unset($wmap);
							}

							chdir($mydir);
						}
					} else {
						wm_warn(sprintf("Mapfile %s is not readable or doesn't exist [WMPOLL04]", $mapfile));
					}

					db_execute_prepared('UPDATE weathermap_maps
						SET warncount = ?
						WHERE id = ?',
						[intval($weathermap_warncount), intval($map['id'])]);

					$total_warnings += $weathermap_warncount;
					$weathermap_map = '';

					$end = microtime(true);

					cacti_log(sprintf('MAPSTATS Time:%0.2f MapId:%d MapFile:%s Warnings:%d', $end - $start, $map['id'], basename($mapfile), $weathermap_warncount), false, 'WEATHERMAP', POLLER_VERBOSITY_MEDIUM);

					$weathermap_warncount = 0;

					if (db_column_exists('weathermap_maps', 'last_runtime')) {
						db_execute_prepared('UPDATE weathermap_maps
							SET duration = ?, last_runtime = ?
							WHERE id = ?',
							[$end - $start, time(), $map['id']]);
					}
				} else {
					wm_debug('Skipping ' . $map['id'] . ' (' . $map['configfile'] . ') due to schedule.');
				}
			}

			wm_debug("Iterated all $mapcount maps.");
		} else {
			if ($quietlogging == 0) {
				wm_warn('No activated maps found. [WMPOLL05]');
			}
		}

		if ($render_lock !== false) {
			flock($render_lock, LOCK_UN);
			fclose($render_lock);
		}
	} elseif (!is_writable($outdir)) {
		wm_warn("Output directory ($outdir) isn't writable.  No maps created.  The output directory must be writable by both the Web Server and Data Collector processes. [WMPOLL06]");

		$total_warnings++;
		$warning_notes .= ' (Outdir Perm WMPOLL06)';
	} else {
		wm_warn("Output directory ($outdir) doesn't exist!.  No maps created.  The output directory must exist and be writable by both the Web Server and Data Collector processes. [WMPOLL07]");

		$total_warnings++;
		$warning_notes .= ' (Outdir Missing WMPOLL07)';
	}

	weathermap_memory_check('MEM Final');

	chdir($orig_cwd);

	$duration = microtime(true) - $total_start;

	if ($warning_notes == '') {
		$warning_notes = 'None';
	}

	if (!$force && !cacti_sizeof($maps)) {
		$stats_string = sprintf('Time:%0.2f Maps:%d Warnings:%s Notes:%s', $duration, $mapcount, $total_warnings, $warning_notes);

		cacti_log("WEATHERMAP STATS: $stats_string", true, 'SYSTEM');

		set_config_option('weathermap_last_stats', $stats_string);
		set_config_option('weathermap_last_finish_time', time());
	}

	return true;
}
