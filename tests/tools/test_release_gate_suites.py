"""Exercise the checks the Weathermap release gate runs on the plugin tree itself."""

from __future__ import annotations

import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SUITES = ROOT / "tests/harness/suites"

sys.dont_write_bytecode = True
sys.path.insert(0, str(SUITES))

import i18n  # noqa: E402
import live  # noqa: E402
import package  # noqa: E402


def write(base: Path, name: str, text: str) -> None:
    path = base / name
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(text, encoding="utf-8")


class VersionTest(unittest.TestCase):
    def tree(self, info: str, changelog: str) -> Path:
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        base = Path(tmp.name)
        write(base, "INFO", f"[info]\nname = weathermap\nversion = {info}\n")
        write(base, "CHANGELOG.md", changelog)
        return base

    def test_the_release_top_entry_must_equal_the_info_version(self) -> None:
        tree = self.tree("2.2", "# CHANGELOG.md\n\n## Changes\n\n--- 2.2 ---\n\n* issue#1: a\n\n--- 2.1 ---\n* b\n")

        self.assertEqual([], package.version_problems(tree, unreleased_ok=False))

    def test_a_stale_info_version_is_reported_with_both_versions(self) -> None:
        tree = self.tree("2.1", "--- 2.2 ---\n* a\n--- 2.1 ---\n* b\n")

        problems = package.version_problems(tree, unreleased_ok=False)

        self.assertEqual(1, len(problems))
        self.assertIn("2.1", problems[0])
        self.assertIn("'2.2'", problems[0])

    def test_notes_still_marked_unreleased_are_not_a_release(self) -> None:
        tree = self.tree(
            "2.1",
            "# CHANGELOG.md\n\nEditor moves (unreleased): Moving a node.\n\nIssue #373 (unreleased): MikroTik.\n\n"
            "## Changes\n\n--- 2.1 ---\n* a\n",
        )

        problems = package.version_problems(tree, unreleased_ok=False)

        self.assertIn("2 change notes marked unreleased", problems[0])
        self.assertEqual(["  Editor moves (unreleased):", "  Issue #373 (unreleased):"], problems[1:])
        self.assertEqual([], package.version_problems(tree, unreleased_ok=True))

    def test_the_word_unreleased_under_a_version_heading_is_history_not_a_pending_note(self) -> None:
        tree = self.tree("2.1", "--- 2.1 ---\n* fix: a regression (unreleased): no longer\n")

        self.assertEqual([], package.version_problems(tree, unreleased_ok=False))

    def test_an_empty_develop_section_is_skipped_when_finding_the_top_entry(self) -> None:
        text = "--- develop ---\n\n\n--- 2.1 ---\n\n* b\n"

        self.assertEqual("2.1", package.changelog_top(text))

    def test_development_accepts_develop_or_the_version_but_nothing_else(self) -> None:
        develop = self.tree("2.2", "--- develop ---\n* a\n--- 2.1 ---\n* b\n")
        stale = self.tree("2.2", "--- 2.1 ---\n* b\n")

        self.assertEqual([], package.version_problems(develop, unreleased_ok=True))
        self.assertEqual(1, len(package.version_problems(stale, unreleased_ok=True)))

    def test_a_missing_version_or_changelog_is_reported_not_raised(self) -> None:
        tree = self.tree("2.1", "no headings here\n")
        self.assertIn("no '--- version ---' heading", package.version_problems(tree, unreleased_ok=False)[0])

        (tree / "INFO").write_text("[info]\nname = weathermap\n", encoding="utf-8")
        self.assertIn("INFO", package.version_problems(tree, unreleased_ok=False)[0])

        (tree / "CHANGELOG.md").unlink()
        (tree / "INFO").write_text("[info]\nversion = 2.1\n", encoding="utf-8")
        self.assertIn("no CHANGELOG.md", package.version_problems(tree, unreleased_ok=False)[0])


class ArchiveTest(unittest.TestCase):
    def test_development_files_are_found_by_what_they_are(self) -> None:
        names = [
            "INFO", "setup.php", "lib/WeatherMap.class.php", "locales/po/cacti.pot",
            ".github/workflows/x.yml", "tests/Unit/A.php", "phpunit.xml", "infection.json", ".gitignore",
            "coverage/clover.xml", "tests/harness/gate.py", "configs/simple.conf",
        ]

        self.assertEqual(
            [".github/workflows/x.yml", "tests/Unit/A.php", "phpunit.xml", "infection.json", ".gitignore",
             "coverage/clover.xml", "tests/harness/gate.py"],
            package.development_files(names),
        )

    def test_the_files_in_a_release_archive_are_the_committed_ones_minus_export_ignore(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            write(base, "setup.php", "<?php\n")
            write(base, "tests/a.php", "<?php\n")
            write(base, ".gitattributes", "tests export-ignore\n.gitattributes export-ignore\n")
            git = ["git", "-C", str(base), "-c", "user.name=g", "-c", "user.email=g@example.invalid", "-c", "commit.gpgsign=false", "-c", "core.hooksPath=/dev/null"]
            subprocess.run([*git, "init", "--quiet"], check=True)
            subprocess.run([*git, "add", "setup.php", "tests/a.php", ".gitattributes"], check=True)
            subprocess.run([*git, "commit", "--quiet", "-m", "a"], check=True)
            # An untracked file is not in a tag's archive, whatever is on disk.
            write(base, "scratch.php", "<?php\n")

            files = package.archive_files(base)

        self.assertEqual(["setup.php"], files)


PO = '''msgid ""
msgstr ""
"Plural-Forms: nplurals=2; plural=n != 1;\\n"

#: a.php
#, php-format
msgid "%d Month"
msgid_plural "%d Months"
msgstr[0] "%d Monat"
msgstr[1] "Monate"

#: b.php
msgid "Hello "
"world"
msgstr "Hallo "
"Welt"

#: c.php
#, fuzzy, php-format
msgid "%s of %s"
msgstr "%s"

msgctxt "ctx"
msgid "%d%% done"
msgstr "%d%%%"
'''


class PoTest(unittest.TestCase):
    def entries(self, text: str = PO) -> list[i18n.Entry]:
        return i18n.parse_po(text)

    def test_the_parser_joins_continuation_lines_and_keeps_plurals_and_context(self) -> None:
        entries = self.entries()

        self.assertEqual(["", "%d Month", "Hello world", "%s of %s", "%d%% done"], [e.msgid for e in entries])
        self.assertEqual({0: "%d Monat", 1: "Monate"}, entries[1].msgstr)
        self.assertEqual("Hallo Welt", entries[2].msgstr[0])
        self.assertEqual("ctx", entries[4].msgctxt)
        self.assertTrue(entries[3].fuzzy)

    def test_escapes_in_a_string_are_decoded(self) -> None:
        entries = self.entries('msgid "a\\"b\\\\c\\n"\nmsgstr "x"\n')

        self.assertEqual('a"b\\c\n', entries[0].msgid)

    def test_a_double_percent_is_a_literal_and_is_not_a_specifier(self) -> None:
        self.assertEqual([], i18n.specifiers("100%% done"))
        self.assertEqual(["s", "d"], i18n.specifiers("%s of %d"))
        self.assertEqual(["1$s", "2$d"], i18n.specifiers("%1$s %2$d"))
        self.assertEqual(["5.2f"], i18n.specifiers("%5.2f"))

    def test_only_what_cacti_treats_as_a_placeholder_reaches_sprintf(self) -> None:
        # Cacti's __() formats a string only when it holds one of its placeholders.
        for text in ("%s of %d", "%1$s", "%-5s", "%.2f", "%+d", "%c", "%5u"):
            self.assertTrue(i18n.formatted(text), text)
        for text in ("Links at 80% utilisation", "From (usually %)", "100%% done", "% d Month", "0% is the first"):
            self.assertFalse(i18n.formatted(text), text)

    def test_a_translation_that_drops_a_specifier_is_reported_with_its_line(self) -> None:
        text = '#, php-format\nmsgid "%s of %s"\nmsgstr "%s"\n'

        problems = i18n.parity_problems(self.entries(text))

        self.assertEqual(1, len(problems))
        self.assertIn("line 2", problems[0])
        self.assertIn("%s of %s", problems[0])

    def test_a_translation_that_adds_a_placeholder_to_plain_text_is_reported(self) -> None:
        # Cacti then formats the translation with the text domain as its argument.
        text = 'msgid "1 User"\nmsgstr "%d Benutzer"\n'

        self.assertEqual(1, len(i18n.parity_problems(self.entries(text))))

    def test_percent_signs_in_text_that_never_reaches_sprintf_are_not_compared(self) -> None:
        text = 'msgid "Links at 80% utilisation"\nmsgstr "Liens a 80% utilises"\n'

        self.assertEqual([], i18n.parity_problems(self.entries(text)))
        self.assertEqual([], i18n.formats_to_execute("fr.po", self.entries(text)))

    def test_reordering_with_positional_specifiers_is_allowed(self) -> None:
        text = '#, php-format\nmsgid "%s of %s"\nmsgstr "%2$s von %1$s"\n'

        self.assertEqual([], i18n.parity_problems(self.entries(text)))

    def test_fuzzy_and_untranslated_entries_are_not_used_at_runtime_so_not_compared(self) -> None:
        text = '#, fuzzy, php-format\nmsgid "%s of %s"\nmsgstr "%s"\n\nmsgid "%d x"\nmsgstr ""\n'

        self.assertEqual([], i18n.parity_problems(self.entries(text)))

    def test_plural_forms_are_checked_against_the_singular_or_the_plural_id(self) -> None:
        good = '#, php-format\nmsgid "%d Month"\nmsgid_plural "%d Months"\nmsgstr[0] "%d Monat"\nmsgstr[1] "%d Monate"\n'
        bad = good.replace('msgstr[1] "%d Monate"', 'msgstr[1] "Monate"')

        self.assertEqual([], i18n.parity_problems(self.entries(good)))
        self.assertEqual(1, len(i18n.parity_problems(self.entries(bad))))

    def test_formats_to_execute_cover_the_id_and_every_translation_once(self) -> None:
        formats = i18n.formats_to_execute("de.po", self.entries())

        texts = [f["text"] for f in formats]
        self.assertIn("%d%%%", texts)
        self.assertIn("%d Monat", texts)
        # The translation of a formatted string is formatted even when it lost its placeholder.
        self.assertNotIn("Monate", texts)
        # Fuzzy entries are not loaded by gettext, so their strings never reach sprintf.
        self.assertNotIn("%s", texts)
        self.assertEqual(len(formats), len({(f["text"], f["line"]) for f in formats}))

    def test_a_translation_of_a_formatted_string_runs_even_without_a_placeholder(self) -> None:
        text = 'msgid "%d Month"\nmsgstr "75% month"\n'

        self.assertIn("75% month", [f["text"] for f in i18n.formats_to_execute("x.po", self.entries(text))])

    def test_pot_comparison_ignores_locations_and_header_but_not_ids(self) -> None:
        old = self.entries('#: a.php\nmsgid "One"\nmsgstr ""\n\n#: a.php\nmsgid "Two"\nmsgstr ""\n')
        moved = self.entries('#: b.php\nmsgid "Two"\nmsgstr ""\n\n#: b.php\nmsgid "One"\nmsgstr ""\n')
        changed = self.entries('msgid "One"\nmsgstr ""\n\nmsgid "Three"\nmsgstr ""\n')

        self.assertEqual(([], []), i18n.pot_difference(old, moved))
        self.assertEqual((["Three"], ["Two"]), i18n.pot_difference(old, changed))


class LiveChecksTest(unittest.TestCase):
    def test_php_output_and_a_login_form_make_a_page_fail_even_with_status_200(self) -> None:
        php = b"<html><b>Warning</b>:  Undefined variable $x in <b>/var/www/cacti/a.php</b> on line <b>3</b>"
        text_php = b"Deprecated: Implicit conversion in /var/www/cacti/a.php on line 9"
        login = b"<form><input name='login_username'></form>"

        self.assertIn("PHP error", live.judge(200, {}, php)[0])
        self.assertIn("PHP error", live.judge(200, {}, text_php)[0])
        self.assertEqual(["showed the login form"], live.judge(200, {}, login))
        self.assertEqual(["HTTP 500"], live.judge(500, {}, b"ok"))
        self.assertEqual(["empty page"], live.judge(200, {}, b" \n"))
        self.assertEqual([], live.judge(200, {}, b"<html><title>Weathermaps</title>Warning: this is prose</html>"))

    def test_a_denied_page_is_noticed_by_its_title(self) -> None:
        self.assertEqual(
            ["permission denied"], live.judge(200, {}, b"<html><title>Cacti - Permission Denied</title></html>")
        )

    def test_an_image_must_be_served_as_one_and_hold_image_bytes(self) -> None:
        png = b"\x89PNG\r\n\x1a\n" + b"\0" * 32

        self.assertEqual([], live.judge_image(200, {"Content-Type": "image/png"}, png))
        self.assertEqual(["HTTP 404"], live.judge_image(404, {"Content-Type": "image/png"}, png))
        self.assertIn("not an image", live.judge_image(200, {"Content-Type": "text/html"}, png)[0])
        self.assertIn("not a PNG", live.judge_image(200, {"Content-type": "image/png"}, b"<html>")[0])

    def test_only_failure_lines_of_the_cacti_log_count(self) -> None:
        log = (
            "12/04/2026 09:34:06 - SYSTEM STATS: Time:0.2350 Method:cmd.php\n"
            "12/04/2026 09:34:07 - ERROR PHP WARNING in  Plugin 'weathermap': Undefined array key\n"
            "12/04/2026 09:34:08 - WEBUI WARNING: Attempt to use GET method for POST operations\n"
            "12/04/2026 09:34:09 - PHP Deprecated: x in a.php on line 1\n"
            "12/04/2026 09:34:10 - WEATHERMAP NOTE: Weathermap Run is a Force Run\n"
        )

        self.assertEqual(3, len(live.log_problems(log)))

    def plugin(self, base: Path) -> None:
        write(base, "weathermap-cacti-plugin.php", "<?php\n")
        write(base, "weathermap-cacti-plugin-mgmt.php", "<?php\n$wm_post_actions = [\n\t'delete_map', 'activate_map'\n];\n")
        write(base, "check.php", "<?php\n")
        write(
            base,
            "setup.php",
            "<?php\n$nav['weathermap-cacti-plugin.php:'] = [];\n$nav['weathermap-cacti-plugin.php:viewimage'] = [];\n"
            "$nav['weathermap-cacti-plugin.php:viewmap'] = [];\n$nav['weathermap-cacti-plugin-mgmt.php:root'] = [];\n"
            "$nav['weathermap-cacti-plugin-mgmt.php:delete_map'] = [];\n$nav['weathermap-cacti-plugin-mgmt.php:activate_map'] = [];\n"
            "$nav['weathermap-cacti-plugin-mgmt.php:addmap'] = [];\n$nav['weathermap-cacti-plugin-mgmt.php:groupadmin'] = [];\n"
            "$nav['wm-viewer-root:'] = [];\n",
        )

    def test_pages_come_from_the_registered_realms_that_exist_and_their_navigation_actions(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            self.plugin(base)

            urls, missing = live.page_urls(
                ["weathermap-cacti-plugin.php", "weathermap-cacti-plugin-mgmt.php", "gone.php"], base, "a" * 20
            )

        plugin = [u for u in urls if u[0].startswith("plugins/")]
        self.assertEqual(
            [
                ("plugins/weathermap/weathermap-cacti-plugin-mgmt.php", False),
                ("plugins/weathermap/weathermap-cacti-plugin-mgmt.php?action=groupadmin", False),
                ("plugins/weathermap/weathermap-cacti-plugin.php", False),
                (f"plugins/weathermap/weathermap-cacti-plugin.php?action=viewimage&id={'a' * 20}", True),
                ("plugins/weathermap/weathermap-cacti-plugin.php?action=viewmap&id=1", False),
                ("plugins/weathermap/weathermap-cacti-plugin-editor.php?mapname=simple.conf", False),
            ],
            plugin,
        )
        self.assertEqual(live.HOOKED_PAGES, [u for u, _ in urls if not u.startswith("plugins/")])
        self.assertEqual(["gone.php"], missing)

    def test_the_post_only_actions_are_read_from_the_management_page(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            self.plugin(base)

            self.assertEqual({"delete_map", "activate_map"}, live.post_only_actions(base))

    def test_the_shipped_post_only_list_is_found_so_the_crawl_never_gets_a_state_change(self) -> None:
        actions = live.post_only_actions(ROOT)

        self.assertIn("delete_map", actions)
        self.assertIn("deactivate_map", actions)

    def test_every_skipped_page_names_an_issue_or_a_defect_location(self) -> None:
        for url, reason in live.KNOWN_DEFECTS.items():
            with self.subTest(url):
                self.assertRegex(reason, r"^(https://github\.com/Cacti/plugin_weathermap/issues/\d+|defect: [\w./-]+:\d+) ")

    def test_what_the_source_registers_is_what_the_database_must_hold(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            write(
                base,
                "setup.php",
                "<?php\napi_plugin_register_hook('weathermap', 'config_arrays', 'weathermap_config_arrays', 'setup.php');\n"
                "api_plugin_register_hook('weathermap', 'rrd_graph_graph_options', 'weathermap_hover_graph_options', 'setup.php', true);\n"
                "api_plugin_register_realm('weathermap', 'weathermap-cacti-plugin-mgmt.php,check.php', 'Manage Weathermap', 1);\n",
            )
            write(base, "includes/database.php", "<?php\ndb_execute('CREATE TABLE IF NOT EXISTS weathermap_maps (\n`id` int)');\n")

            wanted = live.expected_registration(base)

            self.assertEqual({"weathermap_maps"}, wanted["tables"])
            self.assertEqual(
                {("config_arrays", "weathermap_config_arrays", "setup.php"),
                 ("rrd_graph_graph_options", "weathermap_hover_graph_options", "setup.php")},
                wanted["hooks"],
            )
            self.assertEqual({"weathermap-cacti-plugin-mgmt.php", "check.php"}, wanted["realms"])
            self.assertEqual([], live.registration_problems(
                wanted, {"weathermap_maps", "other"}, wanted["hooks"], {"weathermap-cacti-plugin-mgmt.php", "check.php"}))
            problems = live.registration_problems(wanted, set(), {("x", "y", "setup.php")}, {"check.php"})
            self.assertEqual(5, len(problems))

    def test_a_source_the_patterns_no_longer_match_is_a_problem_not_a_pass(self) -> None:
        empty = {"tables": set(), "hooks": set(), "realms": set()}

        problems = live.registration_problems(empty, set(), set(), set())

        self.assertEqual(
            ["no tables found in the source to check", "no hooks found in the source to check",
             "no realms found in the source to check"],
            problems,
        )

    def test_the_shipped_source_registers_the_plugins_tables_hooks_and_realms(self) -> None:
        wanted = live.expected_registration(ROOT)

        self.assertIn("weathermap_maps", wanted["tables"])
        self.assertIn(("poller_bottom", "weathermap_poller_bottom", "setup.php"), wanted["hooks"])
        self.assertIn("weathermap-cacti-plugin-editor.php", wanted["realms"])

    def test_the_tag_to_upgrade_from_is_the_newest_release_the_tree_is_not(self) -> None:
        tags = ["v1.5", "v1.7", "v2.0", "v2.1", "nightly"]

        self.assertEqual("v2.1", live.choose_from_tag(tags, head_tags=[]))
        self.assertEqual("v2.0", live.choose_from_tag(tags, head_tags=["v2.1"]))
        self.assertEqual("v2.10", live.choose_from_tag(["v2.9", "v2.10"], head_tags=[]))
        self.assertIsNone(live.choose_from_tag(["v2.1"], head_tags=["v2.1"]))


class CsrfTest(unittest.TestCase):
    def test_the_token_is_taken_from_a_form_field_or_the_page_script(self) -> None:
        session = live.Session("http://127.0.0.1:1/cacti")

        session.remember_token(b"<input type='hidden' name='__csrf_magic' value='sid:abc,123'>")
        self.assertEqual("sid:abc,123", session.token)

        session.remember_token(b"<script>var csrfMagicToken = 'sid:def&amp;,456';</script>")
        self.assertEqual("sid:def&,456", session.token)

        session.remember_token(b"no token here")
        self.assertEqual("sid:def&,456", session.token)


if __name__ == "__main__":
    unittest.main()
