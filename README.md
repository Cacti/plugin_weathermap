# PHP Network Weathermap

PHP Network Weathermap is a Cacti plugin for creating network maps that show
traffic utilisation and other monitored data. This Cacti-maintained fork builds
on the original PHP Network Weathermap by Howard Jones (howie@thingy.com), based
on his 0.98 series framework.

The editor supports interface assignment, editable notes, curved link comments,
traffic colour presets, icon/background libraries, hover graphs and saved-edit
Undo/Redo. The 2.2 release line confines INCLUDE files to the plugin's `configs`
directory, keeps editor input on its own configuration line, adds MikroTik
interface graphs as traffic sources and fixes fping, PHP 8.5 font and Cacti 1.3
editor compatibility. Plugin extensions that redeclare map item or geometry
properties must use the new native PHP types. The 2.2.1 patch release reads
icons, backgrounds and GD fonts only from local paths and makes the poller more
resilient to failing maps. The 2.2.2 patch release opens the editor's Map
Properties dialog on jQuery 4.

See [the bundled manual](https://github.com/Cacti/plugin_weathermap/blob/develop/docs/index.html) for installation, upgrades, editor workflows,
image libraries, troubleshooting and the configuration/data-source reference.
[The editor workflow guide](docs/editor-workflow.md) links to the detailed manual.

See [CHANGELOG.md](CHANGELOG.md) for updates listed by version, and
[COPYING](COPYING) for the license.

## Screenshots

A rendered map, with link labels showing current traffic and a legend for the
utilisation colour scale:

![A rendered weathermap with nodes, traffic labels on links and a colour legend](docs/example/example.png)

The map editor, with the toolbar along the top and the map below it. Click a
node or link to edit it:

![The weathermap editor showing the toolbar and an example map](docs/images/editor-overview-2.0.png)

The node properties dialog:

![The node properties dialog with display name, icon and position fields](docs/images/editor-node-properties-2.0.png)

The [editor page of the bundled manual](docs/pages/editor.html) has more editor
screenshots.

## Versions and compatibility

This README describes the `develop` source branch.

| Code | Plugin version | Minimum Cacti declared in `INFO` |
| --- | --- | --- |
| [Source branch](https://github.com/Cacti/plugin_weathermap/blob/develop/INFO) | 2.2.2 | 1.2.29 |
| [Published v2.2.2](https://github.com/Cacti/plugin_weathermap/releases/tag/v2.2.2) | 2.2.2 | 1.2.29 |
| [Published v2.2.1](https://github.com/Cacti/plugin_weathermap/releases/tag/v2.2.1) | 2.2.1 | 1.2.29 |
| [Published v2.2](https://github.com/Cacti/plugin_weathermap/releases/tag/v2.2) | 2.2 | 1.2.29 |

Use the published release’s assets and tagged documentation when installing that
package. Branch code can include later changes, even when its version number
matches the release. Cacti’s own PHP and database requirements also apply.

Install this plugin in **`<cacti-root>/plugins/weathermap`**, using the directory
name `weathermap` rather than `plugin_weathermap`.

See [CHANGELOG.md](https://github.com/Cacti/plugin_weathermap/blob/develop/CHANGELOG.md) for the version history.

## Bundled node icons

The node icon library in `images/objects/` includes modern corporate building,
branch office, hospital, clinic, data centre, warehouse and wireless access-point
(`AP.png`) icons, plus NAS (`NAS.png`), server (`Server.png`), printer
(`Printer.png`), CCTV recorder (`CCTV-NVR.png`), UPS (`UPS.png`) and CCTV camera
(`CCTV-Camera.png`) icons. These transparent PNGs are 96 × 96 pixels and can be selected from the editor's node
icon picker without uploading additional files.


## Compatibility

The plugin requires Cacti 1.2.29 or later, as specified in [INFO](INFO), and uses
Cacti's authentication and permissions. The editor includes theme handling for
Cacti 1.2.x and the developing 1.3.x series.

## Contribute

Check out the main [Cacti](http://www.cacti.net) web site for downloads, change
logs, release notes and more!

## Community forums

Given the large scope of Cacti, the forums tend to generate a respectable amount
of traffic. Doing your part in answering basic questions goes a long way since
we cannot be everywhere at once. Contribute to the Cacti community by
participating on the [Cacti Community Forums](http://forums.cacti.net).

For Network Weathermap's core support, there is much more information along with
tutorials and updates available at Howard Jones's site:

    http://www.network-weathermap.com/

## Important Notes

Back up the plugin and your map configurations before upgrading.

Backgrounds and node icons use separate directories: `images/backgrounds/` and
`images/objects/`. When upgrading from older versions, the upgrade script
attempts to move images and update their configuration paths. Check customised
image locations after upgrading, and ensure the poller account has permission
to move the relevant files and update map configurations.

The old `cacti-resources` and `editor-resources` directories have been replaced
by `js` and `css`. They are no longer used. The Overlib library dependency has
also been removed.

Editor access depends on Cacti's authentication and permissions. Review those
permissions when upgrading from older installations.

## Permissions

The plugin registers three realms: **View Weathermaps**, **Manage Weathermap**
(the management pages and `check.php`) and **Edit Weathermaps** (the map
editor).

## Command line tools

The `cli/` directory holds helper scripts for map configuration files. Run each
with `--help` for its options:

* `cacti-integrate.php` - populate TARGET, INFOURL, OVERLIBGRAPH and BANDWIDTH
  from Cacti data (`--input`, `--output`, `--target-rrdtool`,
  `--target-dsstats`). Links that have a TARGET are skipped unless
  `--overwrite-targets` is given, which replaces their targets. Such a link does
  not change when one of its interfaces has no data source. The bandwidth stays
  when Cacti does not know the speed of an interface.
* `convert-to-dsstats.php` - convert RRDtool targets to DSStats targets, or back
  with `--reverse` (`--input`, `--output`). Only the last value of DSStats has an
  RRDtool counterpart, so targets for averages and peaks stay as they are. A `wm`
  target also becomes an RRDtool target, and comes back as one for the last value.
  Tokens such as `{link:this:name}` in a converted target are replaced by their text.
* `map-tidyup.php` - tidy a map configuration (`--input`, `--output`).
* `upgrade_configs.php` - upgrade map configurations (`--debug`).
* `cacti-mapper.php`, `bristle.php` and `auto-overlib.pl` are described in
  `cli/README`.

## GitHub Documentation

Get involved in creating and editing Cacti Documentation!  Fork, change and
submit a pull request to help improve the documentation on
[GitHub](https://github.com/cacti/documentation).

## GitHub Development

Get involved in development of Cacti! Join the developers and community on
[GitHub](https://github.com/cacti)!

## Original Weathermap Plugin

Howard Jones's original work can still be found on GitHub at the following location.

https://github.com/howardjones/network-weathermap

This fork is maintained separately from that upstream project.

## Included 3rd Party Component Software

* ddSlick - A forked and jQueryUI compatible version of the jquery images dropdown
  plugin.

  See: https://jquery-plugins.net/ddslick-dropdown-with-images

* Network-Icons-SVG - A collection of network icons in SVG format converted
  to work with Weathermaps PNG format.

  See: https://github.com/aci686/Network-Icons-SVG

* The Bitstream Vera Open Source fonts (Vera\*.ttf) are copyright Bitstream, Inc.

  See: http://www.bitstream.com/font_rendering/products/dev_fonts/vera.html

* Historical documentation assets include the Kube CSS Framework and ParaType's
  PT Sans font. The current manual uses a self-contained stylesheet and system fonts.

  See: http://imperavi.com/kube/
  See: http://www.fontsquirrel.com/fonts/PT-Sans

* Some of the icons used in the editor, and also supplied in the images/ folder are
  from the excellent Fam Fam Fam Silk Icon collection by Mark James released under
  a Creative Commons license.

  See: http://www.famfamfam.com/lab/icons/silk/.
  See: http://creativecommons.org/licenses/by/2.5/

-----------------------------------------------------------------------------
Copyright (c) 2004-2026 - The Cacti Group, Inc.
