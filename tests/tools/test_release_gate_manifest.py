"""Check the manifest the Weathermap release gate ships."""

from __future__ import annotations

import contextlib
import importlib.util
import io
import re
import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

sys.dont_write_bytecode = True


def load(name: str, path: Path):
    spec = importlib.util.spec_from_file_location(name, path)
    assert spec and spec.loader
    module = importlib.util.module_from_spec(spec)
    sys.modules[spec.name] = module
    spec.loader.exec_module(module)
    return module


GATE = load("release_gate_manifest", ROOT / "tests/harness/gate.py")


class ShippedManifestTest(unittest.TestCase):
    def test_the_shipped_manifest_is_valid(self) -> None:
        suites = GATE.load_manifest(GATE.MANIFEST)

        self.assertTrue(any(s["blocking"] for s in suites))

    def test_every_tier_has_a_blocking_suite_so_a_release_can_pass(self) -> None:
        suites = GATE.load_manifest(GATE.MANIFEST)
        blocking = {s["tier"] for s in suites if s["blocking"] and "release" in s["profiles"]}

        self.assertEqual(set(GATE.TIERS), blocking)

    def test_script_paths_named_by_the_shipped_manifest_exist(self) -> None:
        for entry in GATE.load_manifest(GATE.MANIFEST):
            for argument in entry["command"]:
                if argument.startswith(("tests/", ".github/")):
                    self.assertTrue((ROOT / argument).exists(), f"{entry['id']}: {argument}")

    def test_the_list_command_prints_every_nightly_suite(self) -> None:
        output = io.StringIO()

        with contextlib.redirect_stdout(output):
            status = GATE.main(["list", "--profile", "nightly"])

        self.assertEqual(0, status)
        for entry in GATE.load_manifest(GATE.MANIFEST):
            if "nightly" in entry["profiles"]:
                self.assertIn(entry["id"], output.getvalue())

    def test_every_profile_has_a_blocking_suite_in_each_quick_tier(self) -> None:
        suites = GATE.load_manifest(GATE.MANIFEST)

        for profile in GATE.PROFILES:
            blocking = {s["tier"] for s in suites if s["blocking"] and profile in s["profiles"]}
            with self.subTest(profile):
                self.assertLessEqual({"static", "unit", "browser", "i18n", "integration", "ui", "package"}, blocking)

    def test_every_shell_suite_sources_the_shared_helpers_and_stops_on_error(self) -> None:
        for entry in GATE.load_manifest(GATE.MANIFEST):
            if entry["command"][0] != "bash":
                continue
            text = (ROOT / entry["command"][1]).read_text(encoding="utf-8")
            with self.subTest(entry["id"]):
                self.assertIn("set -euo pipefail", text)
                self.assertIn('source "$(dirname "$0")/lib.sh"', text)

    def test_every_profile_fits_in_the_workflow_job_timeout(self) -> None:
        # Suites run in series; the job also needs time to check out and build images.
        workflow = (ROOT / ".github/workflows/release-gate.yml").read_text(encoding="utf-8")
        job_minutes = int(re.search(r"^\s*timeout-minutes:\s*(\d+)", workflow, re.M).group(1))
        suites = GATE.load_manifest(GATE.MANIFEST)

        for profile in GATE.PROFILES:
            total = sum(s["timeout_minutes"] for s in suites if profile in s["profiles"])
            with self.subTest(profile):
                self.assertLessEqual(total + 15, job_minutes)

    def test_no_suite_command_carries_a_literal_secret(self) -> None:
        for entry in GATE.load_manifest(GATE.MANIFEST):
            for argument in entry["command"]:
                self.assertNotRegex(argument, r"(?i)(password|passwd|secret|token)=\S", entry["id"])


if __name__ == "__main__":
    unittest.main()
