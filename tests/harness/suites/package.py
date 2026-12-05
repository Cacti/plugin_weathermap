#!/usr/bin/env python3
"""Check that the plugin tree is ready to be packaged as a release.

  package.py version [--unreleased-ok]   INFO version matches the CHANGELOG top entry
                                          and no change note is still marked unreleased
  package.py archive                     a release archive holds no development files

The tree is WEATHERMAP_GATE_TREE, or the repository holding this script.
"""

from __future__ import annotations

import argparse
import io
import os
import re
import subprocess
import sys
import tarfile
from pathlib import Path

HEADING = re.compile(r"^---\s*(.+?)\s*---\s*$")
VERSION = re.compile(r"^\s*version\s*=\s*(\S+)\s*$", re.M)
# Change notes for work after the last release are written above the version
# headings as "<subject> (unreleased): <text>" until the release is cut.
UNRELEASED = re.compile(r"^\S[^:\n]*\(unreleased\):", re.M | re.I)
# Top-level names that exist to build, test or review the plugin, not to run it.
DEVELOPMENT_ROOTS = {
    ".github", "tests", "coverage", "node_modules", ".phpunit.cache", ".phpunit.result.cache",
    "phpunit.xml", "infection.json", "composer.json", "composer.lock", ".editorconfig",
}
DEVELOPMENT_SUFFIXES = (".orig", ".rej", ".swp", ".bak")


def info_version(tree: Path) -> str | None:
    try:
        match = VERSION.search((tree / "INFO").read_text(encoding="utf-8"))
    except OSError:
        return None
    return match.group(1) if match else None


def changelog(tree: Path) -> str | None:
    try:
        return (tree / "CHANGELOG.md").read_text(encoding="utf-8")
    except OSError:
        return None


def changelog_top(text: str) -> str | None:
    """The first heading that has an entry under it; an empty section is a placeholder."""
    heading = None
    has_entry = False
    for line in [*text.splitlines(), "--- end ---"]:
        found = HEADING.match(line)
        if found:
            if heading is not None and has_entry:
                return heading
            heading, has_entry = found.group(1), False
        elif line.strip():
            has_entry = True
    return None


def unreleased_notes(text: str) -> list[str]:
    """The unreleased change notes above the first version heading."""
    first = next((i for i, line in enumerate(text.splitlines()) if HEADING.match(line)), None)
    head = "\n".join(text.splitlines()[:first])
    return [match.group(0) for match in UNRELEASED.finditer(head)]


def version_problems(tree: Path, unreleased_ok: bool) -> list[str]:
    version = info_version(tree)
    text = changelog(tree)

    if version is None:
        return ["INFO has no version = line"]
    if text is None:
        return ["the tree has no CHANGELOG.md"]
    top = changelog_top(text)
    if top is None:
        return [f"CHANGELOG.md has no '--- version ---' heading with entries (INFO says {version})"]

    problems = []
    if not (top == version or (unreleased_ok and top == "develop")):
        problems.append(f"INFO version is {version} but the CHANGELOG top entry is '{top}'")
    if not unreleased_ok:
        notes = unreleased_notes(text)
        if notes:
            problems.append(f"CHANGELOG.md still has {len(notes)} change notes marked unreleased above '--- {top} ---':")
            problems += [f"  {note}" for note in notes]
    return problems


def archive_files(tree: Path) -> list[str]:
    """What `git archive HEAD` ships, which is what a tag's source archive holds."""
    done = subprocess.run(
        ["git", "-C", str(tree), "archive", "--format=tar", "HEAD"], capture_output=True, check=False
    )
    if done.returncode != 0:
        raise RuntimeError(done.stderr.decode(errors="replace").strip() or "git archive failed")
    with tarfile.open(fileobj=io.BytesIO(done.stdout)) as archive:
        return sorted(m.name for m in archive.getmembers() if not m.isdir())


def development_files(names: list[str]) -> list[str]:
    def is_development(name: str) -> bool:
        root = name.split("/", 1)[0]
        return (
            root in DEVELOPMENT_ROOTS
            or (root.startswith(".git") and root != ".gitkeep")
            or name.endswith(DEVELOPMENT_SUFFIXES)
            or name.rsplit("/", 1)[-1] == ".DS_Store"
        )

    return [name for name in names if is_development(name)]


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    commands = parser.add_subparsers(dest="command", required=True)
    version = commands.add_parser("version")
    version.add_argument(
        "--unreleased-ok", action="store_true",
        help="Accept a develop heading as the top entry and change notes marked unreleased.",
    )
    commands.add_parser("archive")
    args = parser.parse_args(argv)

    tree = Path(os.environ.get("WEATHERMAP_GATE_TREE") or Path(__file__).resolve().parents[3])

    if args.command == "version":
        problems = version_problems(tree, args.unreleased_ok)
        if not problems:
            print(f"INFO {info_version(tree)} matches the CHANGELOG top entry '{changelog_top(changelog(tree) or '')}'.")
    else:
        try:
            files = archive_files(tree)
        except RuntimeError as exc:
            print(exc, file=sys.stderr)
            return 2
        extra = development_files(files)
        problems = [f"{len(extra)} of {len(files)} files in a release archive are development files:"] + [
            f"  {name}" for name in extra
        ] if extra else []
        if not extra:
            print(f"{len(files)} files in a release archive, none of them development files.")

    for problem in problems:
        print(problem, file=sys.stderr)
    return 1 if problems else 0


if __name__ == "__main__":
    raise SystemExit(main())
