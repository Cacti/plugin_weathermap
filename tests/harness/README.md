# Release gate

`gate.py` runs the suites listed in `manifest.json` and gives one verdict for
one commit of the plugin. It exists so that "is this commit ready to release?"
has a single answer with the evidence attached, instead of a reading of
several separate checks. It follows the runner that Cacti core and the Thold
plugin use (`tests/harness/gate.py`), with the same manifest fields, verdicts,
exit codes and report files.

```
python3 tests/harness/gate.py list --profile pr
python3 tests/harness/gate.py run --profile pr
python3 tests/harness/gate.py run --profile nightly --only i18n-pot pest-unit
python3 tests/harness/gate.py run --profile release
python3 tests/harness/gate.py run --profile nightly --tree /path/to/worktree-of-a-tag
```

Only Python 3, Docker and `git` are needed on the machine running the gate.
PHP, Node, MariaDB, Composer and gettext run in containers named
`wmgate-*-<pid>`, and a suite removes only what it created. Passwords for the
disposable database and the administrator are generated into files at run time
and never appear on a command line or in the repository. Nothing is installed
on the host.

## Verdicts

| Verdict | Exit | Meaning |
| --- | --- | --- |
| `pass` | 0 | Every suite in the profile ran and no blocking suite failed. |
| `fail` | 1 | A blocking suite failed, timed out or could not start. |
| `incomplete` | 3 | Nothing blocking failed, but the run does not cover the profile. |

A suite that did not run is never counted as passing, and a run narrowed with
`--only` ends `incomplete` whatever it names. A failing advisory suite is
reported and does not change the verdict. Exit 2 means the gate refused to
run (bad arguments, an invalid manifest, an unknown suite or tree) and wrote
no report.

## Profiles

| Profile | Use |
| --- | --- |
| `pr` | A pull request: the suites that finish in minutes, plus the changed-line coverage check against the base branch. |
| `nightly` | Everything, including the upgrade from the last release and mutation testing. Accepts unreleased CHANGELOG notes. |
| `release` | Everything, judged as a release: the tree must be a clean commit, the CHANGELOG must have no unreleased notes, and the verdict stays `incomplete` while any tier has no blocking suite. |

`--tree` points the gate at another checkout of the plugin, such as a worktree
of a release tag, so one harness judges any version. Suites read the plugin
from `WEATHERMAP_GATE_TREE`, which the runner sets.

## Tiers and suites

| Tier | Suite | What it checks |
| --- | --- | --- |
| `static` | `php-lint` | `php -l` on every PHP file on the oldest and newest PHP in `.github/workflows/plugin-ci-workflow.yml`. |
| `unit` | `pest-unit` | `phpunit.xml` on every PHP in that matrix, with the locked Pest harness and Cacti 1.2.x the plugin's CI uses, as an ordinary user. |
| `unit` | `patch-coverage` | The Pest suite under pcov, then `tests/bin/patch-coverage.php` at 100 %: every PHP line changed since the merge base with `WEATHERMAP_GATE_BASE` (default `origin/develop`) is covered (pr profile). |
| `unit` | `tools-python` | The runner and the checks below. |
| `unit` | `mutation` | Infection with the plugin's `infection.json`, run against the same Pest harness. Advisory. |
| `browser` | `browser-jsdom` | The jsdom checks in `tests/Browser`, installed with `npm ci --ignore-scripts` from the lock file and run against Cacti 1.2.x's `include/js`, as the plugin's CI runs them. |
| `i18n` | `i18n-pot` | `locales/po/cacti.pot` holds exactly the strings the plugin's own `locales/build_gettext.sh` extracts, run on a copy of the tree. |
| `i18n` | `i18n-parity` | Every translation that reaches `sprintf()` keeps the format specifiers of its source string. Advisory. |
| `i18n` | `i18n-sprintf` | Every format string that reaches `sprintf()` runs through it on the oldest and newest PHP with the arguments it names. Advisory. |
| `integration` | `install-plugin` | On a live Cacti 1.2.x and MariaDB, the plugin installs and enables from the tree; the tables, hooks and realms its source registers exist; `cacti.log` holds no error. |
| `integration` | `render-map` | `configs/simple.conf` is added as an administrator through the management page (a POST with its CSRF token), then rendered by `weathermap-cacti-rebuild.php` and by a poller run. Each time the map's PNG, thumbnail and HTML are rewritten, the image is a PNG, the HTML shows it with its image map, the map has no warnings and `cacti.log` holds no error. |
| `upgrade` | `upgrade-from-release` | A database installed from the latest earlier release tag, with a map added and rendered, is upgraded to the tree by opening the management page and running the poller. The plugin's tables must equal a fresh install's, the map must survive and render, and `cacti.log` must hold no error. |
| `ui` | `pages-crawl` | Every file the plugin registers a realm for, each of its navigation actions that a browser opens with a GET, the map images and the editor on a map answer 200 as an administrator with no PHP error in the page or the log, as do the Cacti pages it hooks into. Then each of those pages that needs a login shows the login form to an anonymous visitor, every action the management page accepts only by POST answers a GET with 405, and the map is unchanged. |
| `package` | `package-version` | `INFO` version equals the first `--- version ---` heading of `CHANGELOG.md` with entries, and no change note above it is still marked `(unreleased)` (release profile). |
| `package` | `package-version-develop` | The same, but unreleased notes and a `develop` heading are accepted (pr and nightly profiles). |
| `package` | `package-manifest` | `manifest.json` lists exactly the top-level files (the plugin's `tests/bin/validate-manifest.php`). |
| `package` | `package-archive` | `git archive HEAD`, which is what a tag's source archive holds, has no development files. Advisory until `.gitattributes` excludes them. |

Choices in these suites:

- The `cacti.log` check fails on any error or warning written during the suite, from any component, not only lines that name Weathermap. The stack runs nothing but Cacti and the plugin, so a warning from core or the poller there is still worth a look before a release.
- The refusal checks in `pages-crawl` run after the log check, because Cacti logs a warning for each refused GET by design.
- The i18n checks model Cacti's `__()`: it passes a translated string to `sprintf()` only when the string holds one of its placeholders, so text such as `80% utilisation` is not a format string unless its source string is one.
- A file that the plugin registers for a realm but that is missing from the tree is reported as a note by `pages-crawl`, not a failure.

## Known defects

A check that shows a known defect is skipped with a reason that starts with the
issue URL, or with `defect:` and the file and line until one is filed, and is
written for the correct behaviour, so fixing the defect means deleting the
entry. It is never an expected failure. The entries are `KNOWN_DEFECTS` in
`suites/unit.sh` (Pest tests, by PHP version) and in `suites/live.py` (pages
left out of the crawl). Every skip is printed in the suite's log.

A skip must not outlive its defect. `pest-unit` runs each skipped row's tests on
the PHP versions it applies to, and the crawl still opens each skipped page. A
row whose tests pass, or a page that opens cleanly, is reported as a stale skip
and fails the suite until the row is deleted. A row that matches no test is
noted in the log, since it proves nothing.

Advisory suites stay advisory while they fail on `develop` for reasons outside
the harness:

- `i18n-parity` and `i18n-sprintf`: several catalogs translate plain text with a placeholder (`1 User` as `%d ...`), or a placeholder with a space flag (`% d`), which Cacti then shows wrongly.
- `mutation`: `infection.json` names a `src` directory the plugin does not have, so Infection has nothing to mutate. The suite reports that and stops. Past that check it has been run only as far as Infection's initial test run, which did not complete in a spot check; making Infection and this Pest harness work together is still open.
- `package-archive`: the repository has no `export-ignore` rules.

## Left out, and why

Core's `load`, `scale` and `configuration` tiers, its `droplet` host option and
its Docker smoke test have no counterpart here; every suite runs on the machine
that runs the gate. The plugin configures neither php-cs-fixer nor PHPStan, so
there is no static-analysis suite beyond `php -l`.

The page crawl uses HTTP requests, not a browser, so JavaScript errors and
layout are covered only by the jsdom checks. The web container uses PHP's
built-in server, not nginx or Apache. SNMP devices, real traffic data sources,
remote pollers and non-admin users with map permissions are not covered.

## Results

Each run writes to `tests/harness/results/` (or `--results DIR`):

- `report.json`: profile, commit, verdict, uncovered tiers and one record per suite.
- `report.html`: the same as a table with links to the logs.
- `<suite id>.log`: the suite's combined output.
- `pages-crawl.json`: every page the crawl opened, with its status and problems.

Downloads (a Cacti checkout, the Pest harness, Infection, npm's cache) and
built images are kept in `tests/harness/cache/` and in Docker as `wmgate-*`
images; both can be deleted at any time.

## Settings

| Variable | Default | Use |
| --- | --- | --- |
| `WEATHERMAP_GATE_PHP` | the CI matrix | Space-separated PHP minors, to narrow `php-lint`, `pest-unit` and the PHP runs of `i18n-sprintf`; for the live suites, the one PHP of the web container (default 8.2). |
| `WEATHERMAP_GATE_CACTI` | a checkout of Cacti `1.2.x` at the pinned commit | A Cacti 1.2.x directory to use instead; its commit is printed in each suite's log. |
| `WEATHERMAP_GATE_CACTI_COMMIT` | the commit in `tests/harness/cacti-commit` | The Cacti commit to check out, so a verdict is for one plugin commit and one core commit. Every suite logs the commit it used. |
| `WEATHERMAP_GATE_CACTI_REPO` | `https://github.com/Cacti/cacti.git` | Where the pinned commit is fetched from. |
| `WEATHERMAP_GATE_FROM` | newest release tag that is not the tree | The tag `upgrade-from-release` starts from. |
| `WEATHERMAP_GATE_BASE` | `origin/develop` | The branch `patch-coverage` measures changed lines against. |
| `WEATHERMAP_GATE_MUTATION_FILTER` | none | A source path Infection mutates alone, for a spot check. |
| `WEATHERMAP_GATE_CACHE` | `tests/harness/cache` | Where downloads are kept. |

## Adding a suite

Add an object to `manifest.json`:

| Field | Value |
| --- | --- |
| `id` | Lower-case letters, digits and hyphens. Names the log file. |
| `tier` | One of the tiers above. |
| `title` | What a pass shows, in a few words. |
| `command` | Argument list run from the repository root. No shell is involved. |
| `profiles` | Any of `pr`, `nightly` and `release`. |
| `blocking` | `true` if a failure must fail the gate. |
| `timeout_minutes` | After this long the suite and the processes it started are asked to stop, then killed a minute later. |

The command must exit non-zero when its check fails and read the plugin from
`WEATHERMAP_GATE_TREE`. `tests/tools/test_release_gate_manifest.py` checks that
the manifest is valid and that the scripts it names exist.
