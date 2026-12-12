<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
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

/* ICON and BACKGROUND images and GD FONTDEFINE fonts are read only from local
 * paths. A local listener stands in for a remote server: the renderer must not
 * connect to it, and local files must still load. */

/**
 * Open a listening socket on a free local port.
 *
 * @return array{0: resource, 1: int} The listener and its port.
 */
function wm_imgpath_listen(): array {
	$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
	expect($server)->not->toBeFalse();

	return [$server, (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1)];
}

/**
 * Report whether anything connected to the listener, without waiting.
 *
 * @param resource $server The listener from wm_imgpath_listen().
 *
 * @return bool True when a connection is waiting to be accepted.
 */
function wm_imgpath_contacted($server): bool {
	$read   = [$server];
	$write  = null;
	$except = null;

	return stream_select($read, $write, $except, 0) > 0;
}

/**
 * Read and render a map config in a fresh temporary directory.
 *
 * @param string $dir    The temporary directory.
 * @param string $config The map configuration text.
 *
 * @return WeatherMap The rendered map.
 */
function wm_imgpath_render(string $dir, string $config): WeatherMap {
	file_put_contents($dir . '/map.conf', $config);

	$map = new WeatherMap();
	expect($map->ReadConfig($dir . '/map.conf'))->toBeTrue();
	$map->DrawMap($dir . '/map.png');

	return $map;
}

beforeAll(function (): void {
	require_once dirname(__DIR__, 2) . '/setup.php';
	require_once dirname(__DIR__, 2) . '/lib/WeatherMap.class.php';
});

describe('image and font paths in a map config', function (): void {
	beforeEach(function (): void {
		$this->cwd = getcwd();
		chdir(dirname(__DIR__, 2));
		ini_set('default_socket_timeout', '1');
		$this->dir = sys_get_temp_dir() . '/wm-imgpath-' . bin2hex(random_bytes(6));
		mkdir($this->dir);
	});

	afterEach(function (): void {
		array_map('unlink', glob($this->dir . '/*') ?: []);
		rmdir($this->dir);
		ini_restore('default_socket_timeout');
		chdir($this->cwd);
	});

	it('does not open a remote ICON or BACKGROUND', function (): void {
		[$server, $port] = wm_imgpath_listen();

		$map = wm_imgpath_render($this->dir, "WIDTH 100\nHEIGHT 100\n"
			. "BACKGROUND ftp://127.0.0.1:$port/background.png\n"
			. "NODE core\n\tPOSITION 50 50\n\tICON ftp://127.0.0.1:$port/icon.png\n");
		$contacted = wm_imgpath_contacted($server);
		fclose($server);

		expect($contacted)->toBeFalse()
			->and($this->dir . '/map.png')->toBeFile()
			->and($map->nodes)->toHaveKey('core');
	});

	it('does not open a remote GD font', function (): void {
		[$server, $port] = wm_imgpath_listen();

		$map = wm_imgpath_render($this->dir, "WIDTH 100\nHEIGHT 100\nFONTDEFINE 9 http://127.0.0.1:$port/font.gdf\n");
		$contacted = wm_imgpath_contacted($server);
		fclose($server);

		expect($contacted)->toBeFalse()
			->and($map->fonts)->not->toHaveKey(9);
	});

	it('refuses a URL in the image loader', function (): void {
		[$server, $port] = wm_imgpath_listen();

		$image     = imagecreatefromfile("ftp://127.0.0.1:$port/icon.png");
		$contacted = wm_imgpath_contacted($server);
		fclose($server);

		expect($image)->toBeNull()->and($contacted)->toBeFalse();
	});

	it('still loads a local ICON and BACKGROUND', function (): void {
		foreach (['icon.png' => [17, 11], 'background.png' => [100, 100]] as $name => [$width, $height]) {
			imagepng(imagecreatetruecolor($width, $height), $this->dir . '/' . $name);
		}

		$map = wm_imgpath_render($this->dir, "WIDTH 100\nHEIGHT 100\nBACKGROUND {$this->dir}/background.png\n"
			. "NODE core\n\tPOSITION 50 50\n\tICON {$this->dir}/icon.png\n");

		$rendered = imagecreatefrompng($this->dir . '/map.png');

		// The black background replaces the default white canvas.
		expect(imagecolorat($rendered, 5, 60) & 0xFFFFFF)->toBe(0)
			->and($map->nodes['core']->width)->toBe(17)
			->and($map->nodes['core']->height)->toBe(11)
			->and(imagecreatefromfile($this->dir . '/icon.png'))->toBeInstanceOf(GdImage::class);
	});

	it('still loads a bundled ICON by its relative path', function (): void {
		[$width, $height] = getimagesize('images/objects/AP.png');

		$map = wm_imgpath_render($this->dir, "WIDTH 100\nHEIGHT 100\nNODE ap\n\tPOSITION 50 50\n\tICON images/objects/AP.png\n");

		expect($map->nodes['ap']->width)->toBe($width)
			->and($map->nodes['ap']->height)->toBe($height);
	});
});
