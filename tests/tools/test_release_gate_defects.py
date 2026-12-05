"""A skipped known defect that now passes is reported, and the Cacti checkout is one pinned commit."""

from __future__ import annotations

import argparse
import contextlib
import io
import os
import stat
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
HARNESS = ROOT / "tests/harness"
SUITES = HARNESS / "suites"

sys.dont_write_bytecode = True
sys.path.insert(0, str(SUITES))

import live  # noqa: E402

PEST_REF = "f3ff777992875740e4665fedfe2eff8335f5b894"

# Stands in for docker: every `docker run` is a Pest run. The run that selects
# only the skipped tests (PEST_FILTER) reports what FAKE_SKIPPED says; any other run passes.
FAKE_DOCKER = """#!/bin/bash
echo "$*" >> "$FAKE_DOCKER_LOG"
[[ "$1" == image ]] && exit 0
case "$*" in
	*PEST_FILTER=*)
		case "$FAKE_SKIPPED" in
			passes) echo "  Tests:    2 passed (4 assertions)"; exit 0 ;;
			fails) echo "  Tests:    2 failed (4 assertions)"; exit 1 ;;
			missing) echo "  No tests found."; exit 0 ;;
			broken) echo "docker: cannot start the container" >&2; exit 125 ;;
		esac ;;
esac
echo "  Tests:    870 passed (3900 assertions)"
exit 0
"""


class UnitSkipTest(unittest.TestCase):
    def run_unit(self, php: str, skipped: str) -> tuple[subprocess.CompletedProcess, list[str]]:
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            tree, cacti, cache, bin_dir = base / "tree", base / "cacti", base / "cache", base / "bin"
            for directory in (tree, cacti, bin_dir, cache / f"pest-{PEST_REF}/vendor/bin"):
                directory.mkdir(parents=True)
            (tree / "phpunit.xml").write_text("<phpunit/>", encoding="utf-8")
            (cacti / "include").mkdir()
            (cacti / "include/cacti_version").write_text("1.2.x\n", encoding="utf-8")
            pest = cache / f"pest-{PEST_REF}/vendor/bin/pest"
            pest.write_text("#!/bin/sh\n", encoding="utf-8")
            pest.chmod(pest.stat().st_mode | stat.S_IXUSR)
            docker = bin_dir / "docker"
            docker.write_text(FAKE_DOCKER, encoding="utf-8")
            docker.chmod(docker.stat().st_mode | stat.S_IXUSR)
            log = base / "docker.log"
            env = {
                **os.environ,
                "PATH": f"{bin_dir}:{os.environ['PATH']}",
                "FAKE_DOCKER_LOG": str(log),
                "FAKE_SKIPPED": skipped,
                "WEATHERMAP_GATE_TREE": str(tree),
                "WEATHERMAP_GATE_CACTI": str(cacti),
                "WEATHERMAP_GATE_CACHE": str(cache),
                "WEATHERMAP_GATE_PHP": php,
                "WEATHERMAP_GATE_TEST_DEFECTS": "8.5\tFakeTest::test$\thttps://github.com/Cacti/plugin_weathermap/issues/388 a fake defect",
            }
            done = subprocess.run(
                ["bash", str(SUITES / "unit.sh")], cwd=ROOT, env=env, capture_output=True, text=True, check=False
            )
            return done, log.read_text(encoding="utf-8").splitlines() if log.exists() else []

    def test_a_skipped_test_that_now_passes_is_reported_and_fails_the_suite(self) -> None:
        done, _ = self.run_unit("8.5", "passes")

        self.assertNotEqual(0, done.returncode, done.stderr)
        self.assertRegex(done.stderr, r"(?i)stale skip on PHP 8\.5")
        self.assertIn("issues/388", done.stderr)

    def test_a_skipped_test_that_still_fails_stays_skipped_and_the_suite_passes(self) -> None:
        done, log = self.run_unit("8.5", "fails")

        self.assertEqual(0, done.returncode, done.stderr)
        self.assertIn("skipped on PHP 8.5", done.stderr)
        self.assertNotRegex(done.stderr, r"(?i)stale")
        self.assertTrue(any("PEST_FILTER=" in line for line in log), "the skipped tests were never tried")

    def test_a_filter_that_matches_no_test_is_not_taken_for_a_pass(self) -> None:
        done, _ = self.run_unit("8.5", "missing")

        self.assertEqual(0, done.returncode, done.stderr)
        self.assertNotRegex(done.stderr, r"(?i)stale skip")
        self.assertRegex(done.stderr, r"(?i)matches no test")

    def test_skipped_tests_that_could_not_be_run_are_not_taken_for_a_still_needed_skip(self) -> None:
        done, _ = self.run_unit("8.5", "broken")

        self.assertNotEqual(0, done.returncode, done.stderr)
        self.assertRegex(done.stderr, r"(?i)could not check the skip")

    def test_a_php_version_without_a_skip_runs_nothing_extra(self) -> None:
        done, log = self.run_unit("8.4", "passes")

        self.assertEqual(0, done.returncode, done.stderr)
        self.assertFalse(any("PEST_FILTER=" in line for line in log))


class LiveSkipTest(unittest.TestCase):
    def crawl(self, status: int, body: bytes) -> tuple[int, str, str]:
        page = f"{live.PLUGIN}/gone.php"
        session = mock.Mock()
        session.get.return_value = (status, {}, body)
        out, err = io.StringIO(), io.StringIO()
        args = argparse.Namespace(realms="", hash="", out=None, url="", admin_file="")
        with mock.patch.dict(live.KNOWN_DEFECTS, {page: "https://github.com/Cacti/plugin_weathermap/issues/1 x"}, clear=True), \
                mock.patch.object(live, "page_urls", return_value=([(page, False)], [])), \
                mock.patch.object(live, "admin_session", return_value=session), \
                contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
            code = live.crawl(args)
        return code, out.getvalue(), err.getvalue()

    def test_a_skipped_page_that_now_opens_cleanly_is_stale_and_fails_the_crawl(self) -> None:
        code, out, err = self.crawl(200, b"<html><title>Check</title>fine</html>")

        self.assertEqual(1, code)
        self.assertRegex(out + err, r"(?i)stale skip")

    def test_a_skipped_page_that_still_shows_the_defect_stays_skipped(self) -> None:
        code, out, _ = self.crawl(200, b"<b>Warning</b>:  Undefined array key in <b>/a.php</b> on line <b>9</b>")

        self.assertEqual(0, code)
        self.assertIn("skip ", out)


class CactiPinTest(unittest.TestCase):
    def git(self, repo: Path, *args: str) -> str:
        done = subprocess.run(
            ["git", "-C", str(repo), "-c", "user.name=t", "-c", "user.email=t@example.invalid", "-c", "commit.gpgsign=false", *args],
            capture_output=True, text=True, check=True,
        )
        return done.stdout.strip()

    def source_repo(self, base: Path) -> tuple[Path, str, str]:
        repo = base / "cacti.git-src"
        repo.mkdir()
        self.git(repo, "init", "--quiet", "-b", "1.2.x")
        (repo / "include").mkdir()
        (repo / "include/cacti_version").write_text("1.2.31\n", encoding="utf-8")
        self.git(repo, "add", ".")
        self.git(repo, "commit", "--quiet", "-m", "pinned")
        pinned = self.git(repo, "rev-parse", "HEAD")
        (repo / "include/cacti_version").write_text("1.2.32\n", encoding="utf-8")
        self.git(repo, "commit", "--quiet", "-am", "later")
        return repo, pinned, self.git(repo, "rev-parse", "HEAD")

    def cacti_tree(self, base: Path, repo: Path, commit: str, cache: Path | None = None) -> subprocess.CompletedProcess:
        env = {
            **os.environ,
            "WEATHERMAP_GATE_CACHE": str(cache or base / "cache"),
            "WEATHERMAP_GATE_CACTI_REPO": repo.as_uri(),
            "WEATHERMAP_GATE_CACTI_COMMIT": commit,
        }
        env.pop("WEATHERMAP_GATE_CACTI", None)
        return subprocess.run(
            ["bash", "-c", f'source "{SUITES}/lib.sh"; cacti_tree'], cwd=ROOT, env=env, capture_output=True, text=True, check=False
        )

    def test_the_checkout_is_the_pinned_commit_not_the_branch_tip_and_the_log_names_it(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            repo, pinned, tip = self.source_repo(base)

            done = self.cacti_tree(base, repo, pinned)

            self.assertEqual(0, done.returncode, done.stderr)
            tree = Path(done.stdout.strip())
            self.assertEqual(pinned, self.git(tree, "rev-parse", "HEAD"))
            self.assertEqual("1.2.31", (tree / "include/cacti_version").read_text(encoding="utf-8").strip())
            self.assertIn(pinned, done.stderr)
            self.assertNotEqual(pinned, tip)

    def test_a_cached_checkout_at_another_commit_is_moved_to_the_pin(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            repo, pinned, tip = self.source_repo(base)
            self.assertEqual(0, self.cacti_tree(base, repo, tip).returncode)

            done = self.cacti_tree(base, repo, pinned)

            self.assertEqual(0, done.returncode, done.stderr)
            self.assertEqual(pinned, self.git(Path(done.stdout.strip()), "rev-parse", "HEAD"))
            self.assertIn(pinned, done.stderr)

    def test_a_cache_inside_the_plugin_checkout_leaves_that_checkout_alone(self) -> None:
        # The gate's cache lives under tests/harness of the plugin's own git checkout, as in CI.
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            repo, pinned, _ = self.source_repo(base)
            plugin = base / "plugin"
            plugin.mkdir()
            self.git(plugin, "init", "--quiet", "-b", "develop")
            (plugin / "keep.txt").write_text("plugin file\n", encoding="utf-8")
            self.git(plugin, "add", ".")
            self.git(plugin, "commit", "--quiet", "-m", "plugin")
            head = self.git(plugin, "rev-parse", "HEAD")

            done = self.cacti_tree(base, repo, pinned, cache=plugin / "tests/harness/cache")

            self.assertEqual(0, done.returncode, done.stderr)
            self.assertEqual(head, self.git(plugin, "rev-parse", "HEAD"))
            self.assertTrue((plugin / "keep.txt").is_file())
            self.assertEqual(pinned, self.git(Path(done.stdout.strip()), "rev-parse", "HEAD"))
            self.assertEqual(Path(done.stdout.strip()).resolve(), (plugin / "tests/harness/cache/cacti").resolve())

    def test_the_shipped_pin_is_a_full_commit_hash(self) -> None:
        pin = (HARNESS / "cacti-commit").read_text(encoding="utf-8").strip()

        self.assertRegex(pin, r"^[0-9a-f]{40}$")


if __name__ == "__main__":
    unittest.main()
