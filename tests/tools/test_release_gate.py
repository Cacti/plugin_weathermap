"""Exercise the Weathermap release gate runner's verdict, report and manifest contracts."""

from __future__ import annotations

import contextlib
import importlib.util
import io
import json
import os
import shutil
import signal
import subprocess
import sys
import tempfile
import time
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]

sys.dont_write_bytecode = True


def load(name: str, path: Path):
    spec = importlib.util.spec_from_file_location(name, path)
    assert spec and spec.loader
    module = importlib.util.module_from_spec(spec)
    sys.modules[spec.name] = module
    spec.loader.exec_module(module)
    return module


GATE = load("release_gate", ROOT / "tests/harness/gate.py")
CLEAN = {"sha": "a" * 40, "dirty": False}
PY = sys.executable


def suite(suite_id: str, code: str = "pass", **overrides) -> dict:
    entry = {
        "id": suite_id,
        "tier": "unit",
        "title": suite_id,
        "command": [PY, "-c", code],
        "profiles": ["pr", "nightly", "release"],
        "blocking": True,
        "timeout_minutes": 1,
    }
    entry.update(overrides)
    return entry


class GateRun:
    """Run the CLI against a temporary manifest and expose what it wrote."""

    def __init__(self, suites: list[dict], *args: str, ref: dict | None = None) -> None:
        self.tmp = tempfile.TemporaryDirectory()
        base = Path(self.tmp.name)
        manifest = base / "manifest.json"
        manifest.write_text(json.dumps({"version": 1, "suites": suites}), encoding="utf-8")
        self.results = base / "results"
        output = io.StringIO()
        argv = ["run", "--manifest", str(manifest), "--results", str(self.results), *args]
        with mock.patch.object(GATE, "git_ref", return_value=ref or CLEAN), \
                contextlib.redirect_stdout(output), contextlib.redirect_stderr(output):
            self.status = GATE.main(argv)
        self.output = output.getvalue()
        report = self.results / "report.json"
        # Empty when the gate refused to run and so wrote no report.
        self.report: dict = json.loads(report.read_text(encoding="utf-8")) if report.is_file() else {}

    def suite_status(self, suite_id: str) -> str:
        return {s["id"]: s["status"] for s in self.report["suites"]}[suite_id]

    def close(self) -> None:
        self.tmp.cleanup()


class VerdictTest(unittest.TestCase):
    def run_gate(self, suites: list[dict], *args: str, ref: dict | None = None) -> GateRun:
        run = GateRun(suites, *args, ref=ref)
        self.addCleanup(run.close)
        return run

    def test_all_blocking_suites_passing_is_a_pass(self) -> None:
        run = self.run_gate([suite("a"), suite("b")], "--profile", "nightly")

        self.assertEqual(0, run.status, run.output)
        self.assertEqual("pass", run.report["verdict"])
        self.assertEqual("nightly", run.report["profile"])
        self.assertEqual(CLEAN, run.report["ref"])

    def test_a_failing_blocking_suite_fails_the_gate_and_later_suites_still_run(self) -> None:
        run = self.run_gate(
            [suite("broken", "import sys; print('boom'); sys.exit(3)"), suite("after")],
            "--profile", "nightly",
        )

        self.assertEqual(1, run.status)
        self.assertEqual("fail", run.report["verdict"])
        self.assertEqual("failed", run.suite_status("broken"))
        self.assertEqual("passed", run.suite_status("after"))
        broken = run.report["suites"][0]
        self.assertEqual(3, broken["exit_code"])
        self.assertIn("boom", (run.results / broken["log"]).read_text(encoding="utf-8"))

    def test_a_failing_advisory_suite_is_reported_without_failing_the_gate(self) -> None:
        run = self.run_gate(
            [suite("ok"), suite("advisory", "raise SystemExit(1)", blocking=False)],
            "--profile", "nightly",
        )

        self.assertEqual(0, run.status)
        self.assertEqual("pass", run.report["verdict"])
        self.assertEqual("failed", run.suite_status("advisory"))

    def test_a_suite_past_its_timeout_is_killed_and_fails_the_gate(self) -> None:
        started = time.monotonic()
        run = self.run_gate(
            [suite("slow", "import time; time.sleep(60)", timeout_minutes=0.01)],
            "--profile", "nightly",
        )

        self.assertLess(time.monotonic() - started, 30)
        self.assertEqual(1, run.status)
        self.assertEqual("timeout", run.suite_status("slow"))

    def test_a_suite_past_its_timeout_gets_to_clean_up_before_it_is_killed(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            marker = Path(tmp) / "cleaned"
            code = (
                "import signal, sys, time, pathlib\n"
                f"signal.signal(signal.SIGTERM, lambda *_: (pathlib.Path({str(marker)!r}).write_text('x'), sys.exit(1)))\n"
                "time.sleep(60)"
            )

            run = self.run_gate([suite("slow", code, timeout_minutes=0.02)], "--profile", "nightly")

            self.assertEqual("timeout", run.suite_status("slow"))
            self.assertTrue(marker.is_file())

    def test_a_suite_that_ignores_the_stop_request_is_killed_after_the_grace_period(self) -> None:
        code = "import signal, time\nsignal.signal(signal.SIGTERM, signal.SIG_IGN)\ntime.sleep(60)"
        started = time.monotonic()

        with mock.patch.object(GATE, "STOP_GRACE_SECONDS", 1):
            run = self.run_gate([suite("stubborn", code, timeout_minutes=0.02)], "--profile", "nightly")

        self.assertLess(time.monotonic() - started, 30)
        self.assertEqual("timeout", run.suite_status("stubborn"))

    def test_a_command_that_cannot_start_is_an_error_not_a_pass(self) -> None:
        run = self.run_gate(
            [suite("missing", command=["/nonexistent/release-gate-tool"])],
            "--profile", "nightly",
        )

        self.assertEqual(1, run.status)
        self.assertEqual("error", run.suite_status("missing"))

    def test_a_filtered_run_is_incomplete_even_when_everything_selected_passes(self) -> None:
        run = self.run_gate([suite("a"), suite("b")], "--profile", "nightly", "--only", "a")

        self.assertEqual(3, run.status)
        self.assertEqual("incomplete", run.report["verdict"])
        self.assertEqual("passed", run.suite_status("a"))
        self.assertEqual("not_run", run.suite_status("b"))

    def test_a_filter_naming_every_suite_is_still_incomplete(self) -> None:
        run = self.run_gate([suite("a"), suite("b")], "--profile", "nightly", "--only", "a", "b")

        self.assertEqual(3, run.status)
        self.assertEqual("incomplete", run.report["verdict"])

    def test_a_command_the_system_rejects_outright_is_recorded_as_an_error(self) -> None:
        run = self.run_gate([suite("nul", command=["a\u0000b"])], "--profile", "nightly")

        self.assertEqual(1, run.status)
        self.assertEqual("error", run.suite_status("nul"))

    @unittest.skipUnless(hasattr(os, "killpg"), "needs POSIX process groups")
    def test_stopping_the_gate_also_stops_the_suite_it_was_running(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            pid_file = base / "pid"
            code = f"import os, time; open({str(pid_file)!r}, 'w').write(str(os.getpid())); time.sleep(120)"
            manifest = base / "manifest.json"
            manifest.write_text(json.dumps({"version": 1, "suites": [suite("slow", code)]}), encoding="utf-8")
            gate = subprocess.Popen(
                [PY, str(ROOT / "tests/harness/gate.py"), "run", "--profile", "nightly",
                 "--manifest", str(manifest), "--results", str(base / "results")],
                stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
            )
            self.addCleanup(gate.kill)
            deadline = time.monotonic() + 20
            while not (pid_file.is_file() and pid_file.read_text()) and time.monotonic() < deadline:
                time.sleep(0.05)
            child = int(pid_file.read_text())

            gate.send_signal(signal.SIGTERM)

            self.assertEqual(1, gate.wait(timeout=20))
            with self.assertRaises(ProcessLookupError):
                os.kill(child, 0)

    def test_an_unknown_suite_id_is_rejected_before_anything_runs(self) -> None:
        run = self.run_gate([suite("a")], "--profile", "nightly", "--only", "nope")

        self.assertEqual(2, run.status)
        self.assertEqual({}, run.report)
        self.assertIn("nope", run.output)

    def test_every_kind_of_refusal_removes_an_earlier_report(self) -> None:
        refusals = {
            "unknown suite": ([suite("a")], ["--profile", "nightly", "--only", "nope"]),
            "invalid manifest": ([suite("a"), suite("a")], ["--profile", "nightly"]),
        }

        for name, (suites, args) in refusals.items():
            with self.subTest(name), tempfile.TemporaryDirectory() as tmp:
                base = Path(tmp)
                manifest = base / "manifest.json"
                manifest.write_text(json.dumps({"version": 1, "suites": suites}), encoding="utf-8")
                results = base / "results"
                results.mkdir()
                for stale in ("report.json", "report.html"):
                    (results / stale).write_text("pass", encoding="utf-8")

                with contextlib.redirect_stderr(io.StringIO()):
                    status = GATE.main(["run", *args, "--manifest", str(manifest), "--results", str(results)])

                self.assertEqual(2, status)
                self.assertEqual([], sorted(p.name for p in results.iterdir()))

    def test_suites_outside_the_profile_are_left_out_of_the_report(self) -> None:
        run = self.run_gate(
            [suite("a"), suite("release-only", "raise SystemExit(1)", profiles=["release"])],
            "--profile", "nightly",
        )

        self.assertEqual(0, run.status)
        self.assertEqual(["a"], [s["id"] for s in run.report["suites"]])


class TierTest(unittest.TestCase):
    def test_the_tiers_are_the_ones_a_plugin_release_needs(self) -> None:
        # Core's load, scale and configuration tiers have no plugin counterpart; mutation is an advisory unit suite.
        self.assertEqual(
            ("static", "unit", "browser", "i18n", "integration", "upgrade", "ui", "package"), GATE.TIERS
        )

    def test_the_profiles_are_pr_nightly_and_release(self) -> None:
        self.assertEqual(("pr", "nightly", "release"), GATE.PROFILES)


class PrProfileTest(unittest.TestCase):
    """The pr profile is a quick subset: it needs no tier coverage and accepts a dirty tree."""

    def run_gate(self, suites: list[dict], ref: dict | None = None) -> GateRun:
        run = GateRun(suites, "--profile", "pr", ref=ref)
        self.addCleanup(run.close)
        return run

    def test_a_pr_run_passes_without_covering_every_tier(self) -> None:
        run = self.run_gate([suite("a")])

        self.assertEqual(0, run.status, run.output)
        self.assertEqual("pass", run.report["verdict"])
        self.assertIn("package", run.report["uncovered_tiers"])

    def test_a_pr_run_judges_a_tree_with_uncommitted_changes(self) -> None:
        dirty = {"sha": "a" * 40, "dirty": True}

        run = self.run_gate([suite("a")], ref=dirty)

        self.assertEqual(0, run.status, run.output)
        self.assertEqual(dirty, run.report["ref"])

    def test_suites_only_in_other_profiles_do_not_run_in_a_pr_run(self) -> None:
        run = self.run_gate([suite("a"), suite("slow", "raise SystemExit(1)", profiles=["nightly", "release"])])

        self.assertEqual("pass", run.report["verdict"])
        self.assertEqual(["a"], [s["id"] for s in run.report["suites"]])

    def test_a_failing_blocking_suite_fails_a_pr_run(self) -> None:
        run = self.run_gate([suite("a", "raise SystemExit(1)")])

        self.assertEqual(1, run.status)
        self.assertEqual("fail", run.report["verdict"])


class ReleaseProfileTest(unittest.TestCase):
    def run_gate(self, suites: list[dict], ref: dict | None = None) -> GateRun:
        run = GateRun(suites, "--profile", "release", ref=ref)
        self.addCleanup(run.close)
        return run

    def test_a_release_with_an_uncovered_tier_is_incomplete(self) -> None:
        run = self.run_gate([suite("a")])

        self.assertEqual(3, run.status)
        self.assertEqual("incomplete", run.report["verdict"])
        self.assertNotIn("unit", run.report["uncovered_tiers"])
        self.assertIn("package", run.report["uncovered_tiers"])

    def test_a_release_covering_every_tier_passes(self) -> None:
        run = self.run_gate([suite(tier, tier=tier) for tier in GATE.TIERS])

        self.assertEqual(0, run.status, run.output)
        self.assertEqual("pass", run.report["verdict"])
        self.assertEqual([], run.report["uncovered_tiers"])

    def test_a_tier_covered_only_by_an_advisory_suite_is_still_uncovered(self) -> None:
        suites = [suite(tier, tier=tier, blocking=tier != "package") for tier in GATE.TIERS]
        run = self.run_gate(suites)

        self.assertEqual(["package"], run.report["uncovered_tiers"])
        self.assertEqual("incomplete", run.report["verdict"])

    def test_a_release_refuses_a_tree_with_uncommitted_changes(self) -> None:
        run = self.run_gate([suite("a")], ref={"sha": "a" * 40, "dirty": True})

        self.assertEqual(2, run.status)
        self.assertEqual({}, run.report)
        self.assertIn("uncommitted", run.output)

    def test_a_release_refuses_a_tree_with_no_commit_to_name(self) -> None:
        run = self.run_gate([suite("a")], ref={"sha": None, "dirty": False})

        self.assertEqual(2, run.status)
        self.assertEqual({}, run.report)


class TreeTest(unittest.TestCase):
    """The gate can judge a tree other than the one holding the harness, such as a release tag."""

    def test_a_suite_is_told_which_tree_it_is_checking(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            tree = Path(tmp) / "tree"
            tree.mkdir()
            seen = Path(tmp) / "seen"
            code = f"import os; open({str(seen)!r}, 'w').write(os.environ['WEATHERMAP_GATE_TREE'])"

            run = GateRun([suite("a", code)], "--profile", "nightly", "--tree", str(tree))
            self.addCleanup(run.close)

            self.assertEqual(0, run.status, run.output)
            self.assertEqual(str(tree.resolve()), seen.read_text())

    def test_the_report_names_the_commit_of_the_tree_not_of_the_harness(self) -> None:
        asked: list[Path] = []

        def fake(root: Path) -> dict:
            asked.append(Path(root))
            return {"sha": "b" * 40, "dirty": False}

        with tempfile.TemporaryDirectory() as tmp:
            output = io.StringIO()
            manifest = Path(tmp) / "manifest.json"
            manifest.write_text(json.dumps({"version": 1, "suites": [suite("a")]}), encoding="utf-8")
            argv = ["run", "--profile", "nightly", "--manifest", str(manifest),
                    "--results", str(Path(tmp) / "r"), "--tree", tmp]
            with mock.patch.object(GATE, "git_ref", side_effect=fake), contextlib.redirect_stdout(output):
                GATE.main(argv)
            self.assertEqual([Path(tmp).resolve()], asked)

    def test_a_tree_that_does_not_exist_is_refused_before_anything_runs(self) -> None:
        run = GateRun([suite("a")], "--profile", "nightly", "--tree", "/nonexistent/weathermap-tree")
        self.addCleanup(run.close)

        self.assertEqual(2, run.status)
        self.assertEqual({}, run.report)
        self.assertIn("/nonexistent/weathermap-tree", run.output)

    def test_without_the_option_the_tree_is_the_repository_holding_the_harness(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            seen = Path(tmp) / "seen"
            code = f"import os; open({str(seen)!r}, 'w').write(os.environ['WEATHERMAP_GATE_TREE'])"

            run = GateRun([suite("a", code)], "--profile", "nightly")
            self.addCleanup(run.close)

            self.assertEqual(str(ROOT), seen.read_text())


class ReportTest(unittest.TestCase):
    def test_the_html_report_escapes_suite_text(self) -> None:
        run = GateRun([suite("a", title="<script>x</script>")], "--profile", "nightly")
        self.addCleanup(run.close)

        page = (run.results / "report.html").read_text(encoding="utf-8")

        self.assertNotIn("<script>x</script>", page)
        self.assertIn("&lt;script&gt;x&lt;/script&gt;", page)
        self.assertIn(CLEAN["sha"], page)

    def test_stale_results_from_an_earlier_run_are_not_reported(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            manifest = base / "manifest.json"
            manifest.write_text(json.dumps({"version": 1, "suites": [suite("a")]}), encoding="utf-8")
            results = base / "results"
            results.mkdir()
            (results / "report.json").write_text('{"verdict": "pass"}', encoding="utf-8")
            argv = ["run", "--profile", "release", "--manifest", str(manifest), "--results", str(results)]
            dirty = {"sha": "a" * 40, "dirty": True}

            with mock.patch.object(GATE, "git_ref", return_value=dirty), \
                    contextlib.redirect_stderr(io.StringIO()):
                status = GATE.main(argv)

            self.assertEqual(2, status)
            self.assertFalse((results / "report.json").exists())


class ManifestTest(unittest.TestCase):
    def problems(self, suites: object) -> str:
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / "manifest.json"
            path.write_text(json.dumps({"version": 1, "suites": suites}), encoding="utf-8")
            with self.assertRaises(GATE.ManifestError) as caught:
                GATE.load_manifest(path)
        return str(caught.exception)

    def test_duplicate_ids_are_rejected(self) -> None:
        self.assertIn("duplicate id 'a'", self.problems([suite("a"), suite("a")]))

    def test_an_unknown_tier_is_rejected(self) -> None:
        self.assertIn("unknown tier 'smoke'", self.problems([suite("a", tier="smoke")]))

    def test_an_unknown_profile_is_rejected(self) -> None:
        self.assertIn("unknown profile 'weekly'", self.problems([suite("a", profiles=["weekly"])]))

    def test_a_shell_string_command_is_rejected(self) -> None:
        self.assertIn("command must be", self.problems([suite("a", command="composer test")]))

    def test_a_missing_field_and_a_bad_timeout_are_reported_together(self) -> None:
        broken = suite("a", timeout_minutes=0)
        del broken["blocking"]

        message = self.problems([broken])

        self.assertIn("blocking must be", message)
        self.assertIn("timeout_minutes must be", message)

    def test_an_id_that_would_escape_the_results_directory_is_rejected(self) -> None:
        self.assertIn("id must match", self.problems([suite("../x")]))

    def test_an_empty_suite_list_is_rejected(self) -> None:
        self.assertIn("suites must be", self.problems([]))


    def test_an_unreadable_manifest_stops_the_run_with_a_usage_error(self) -> None:
        errors = io.StringIO()

        with tempfile.TemporaryDirectory() as tmp, contextlib.redirect_stderr(errors):
            status = GATE.main(["list", "--manifest", str(Path(tmp) / "absent.json")])

        self.assertEqual(2, status)
        self.assertIn("absent.json", errors.getvalue())


class GitRefTest(unittest.TestCase):
    def test_a_directory_with_no_commit_has_no_sha_and_counts_as_dirty(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            ref = GATE.git_ref(Path(tmp))

        self.assertEqual({"sha": None, "dirty": True}, ref)

    @unittest.skipUnless(shutil.which("git"), "git is not installed")
    def test_a_committed_tree_reports_its_sha_and_notices_a_new_file(self) -> None:
        identity = ["-c", "user.name=gate", "-c", "user.email=gate@example.invalid", "-c", "commit.gpgsign=false", "-c", "core.hooksPath=/dev/null"]

        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            subprocess.run(["git", "init", "--quiet", str(root)], check=True)
            (root / "a").write_text("a", encoding="utf-8")
            subprocess.run(["git", "-C", str(root), "add", "a"], check=True)
            subprocess.run(["git", "-C", str(root), *identity, "commit", "--quiet", "-m", "a"], check=True)

            clean = GATE.git_ref(root)
            (root / "b").write_text("b", encoding="utf-8")
            changed = GATE.git_ref(root)

        self.assertRegex(clean["sha"], r"^[0-9a-f]{40}$")
        self.assertFalse(clean["dirty"])
        self.assertEqual(clean["sha"], changed["sha"])
        self.assertTrue(changed["dirty"])




if __name__ == "__main__":
    unittest.main()
