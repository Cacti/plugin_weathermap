#!/usr/bin/env python3
"""Checks on the gettext template and the translation catalogs.

  i18n.py parity [CATALOG ...]       every translation keeps its source string's format specifiers
  i18n.py formats OUT.json [FILE...] write the strings tests/harness/suites/sprintf-formats.php runs
  i18n.py compare-pot NEW COMMITTED  the committed template holds exactly the regenerated strings

The tree is WEATHERMAP_GATE_TREE, or the repository holding this script. Only the
standard library is used.
"""

from __future__ import annotations

import json
import os
import re
import sys
from collections import Counter
from dataclasses import dataclass, field
from pathlib import Path

# %% is a literal percent sign; anything else after a % that is not a complete
# specifier is left unmatched so that the sprintf run can report it.
SPECIFIER = re.compile(r"%%|%((?:\d+\$)?(?:[-+ 0]|'.)*\d*(?:\.\d+)?[bcdeEfFgGosuxX])")
ESCAPES = {"n": "\n", "t": "\t", "r": "\r", '"': '"', "\\": "\\"}
# What Cacti's __() treats as a placeholder (include/global_languages.php). It
# hands a translated string to sprintf() only when, with %% removed, the string
# holds one of these, so text such as "80% utilisation" is shown as it is.
CACTI_FORMAT = re.compile(
    r"%(?:[0-9]+\$)?c"
    r"|%(?:[0-9]+\$)?(?:[-+]?[0-9]*(?:[.][0-9]+)?)?[deEfFgGhH]"
    r"|%(?:[0-9]+\$)?(?:-?[0-9]*(?:[.][0-9]+)?)?[bosuxX]"
)


@dataclass
class Entry:
    line: int
    msgid: str = ""
    msgid_plural: str | None = None
    msgctxt: str | None = None
    msgstr: dict[int, str] = field(default_factory=dict)
    flags: set[str] = field(default_factory=set)

    @property
    def fuzzy(self) -> bool:
        return "fuzzy" in self.flags


def unquote(text: str) -> str:
    body = text.strip()[1:-1]
    return re.sub(r"\\(.)", lambda m: ESCAPES.get(m.group(1), "\\" + m.group(1)), body)


def parse_po(text: str) -> list[Entry]:
    entries: list[Entry] = []
    current: Entry | None = None
    flags: set[str] = set()
    target: tuple[str, int] | None = None
    context: str | None = None

    def begin(number: int) -> Entry:
        nonlocal current, flags, context
        if current is None or current.msgstr:
            current = Entry(line=number, flags=flags, msgctxt=context)
            entries.append(current)
            flags, context = set(), None
        return current

    for number, raw in enumerate(text.splitlines(), 1):
        line = raw.strip()
        if not line:
            current, target = None, None
            continue
        if line.startswith("#~"):
            continue
        if line.startswith("#,"):
            flags |= {f.strip() for f in line[2:].split(",")}
            continue
        if line.startswith("#"):
            continue

        keyword = re.match(r"(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+(\".*\")$", line)
        if keyword:
            name, index, value = keyword.group(1), keyword.group(2), unquote(keyword.group(3))
            if name == "msgctxt":
                current, context = None, value
                target = ("msgctxt", 0)
            elif name == "msgid":
                entry = begin(number)
                entry.msgid, target = value, ("msgid", 0)
            elif name == "msgid_plural":
                assert current is not None
                current.msgid_plural, target = value, ("msgid_plural", 0)
            else:
                assert current is not None
                position = int(index or 0)
                current.msgstr[position] = value
                target = ("msgstr", position)
        elif line.startswith('"') and target and current is not None:
            value = unquote(line)
            kind, position = target
            if kind == "msgid":
                current.msgid += value
            elif kind == "msgid_plural":
                current.msgid_plural = (current.msgid_plural or "") + value
            elif kind == "msgstr":
                current.msgstr[position] += value
        elif line.startswith('"') and target == ("msgctxt", 0):
            context = (context or "") + unquote(line)

    return entries


def formatted(text: str) -> bool:
    """Whether Cacti's __() would run this text through sprintf()."""
    return bool(CACTI_FORMAT.search(text.replace("%%", "")))


def specifiers(text: str) -> list[str]:
    return [m.group(1) for m in SPECIFIER.finditer(text) if m.group(1)]


def conversions(text: str) -> Counter:
    # Width, precision and position may differ between languages; the types may not.
    return Counter(spec[-1] for spec in specifiers(text))


def parity_problems(entries: list[Entry]) -> list[str]:
    problems = []
    for entry in entries:
        if not entry.msgid or entry.fuzzy:
            continue
        sources = [entry.msgid] + ([entry.msgid_plural] if entry.msgid_plural is not None else [])
        wanted = [conversions(s) for s in sources]
        for index, translation in sorted(entry.msgstr.items()):
            # A pair that never reaches sprintf() is shown as written, so its percent signs are text.
            if not translation or not any(formatted(text) for text in (*sources, translation)):
                continue
            if conversions(translation) not in wanted:
                problems.append(
                    f"line {entry.line}: msgid {entry.msgid!r} has specifiers {sorted(wanted[0].elements())} "
                    f"but msgstr[{index}] {translation!r} has {sorted(conversions(translation).elements())}"
                )
    return problems


def formats_to_execute(name: str, entries: list[Entry]) -> list[dict]:
    """The strings that reach sprintf(): those Cacti's __() formats, and every
    translation of a source string that is formatted, since the caller formats
    whatever translation it is given."""
    found, seen = [], set()
    for entry in entries:
        if not entry.msgid or entry.fuzzy:
            continue
        sources = [entry.msgid, entry.msgid_plural or ""]
        source_formatted = any(formatted(text) for text in sources)
        texts = [*sources, *entry.msgstr.values()]
        for text in texts:
            if "%" in text and text not in seen and (source_formatted or formatted(text)):
                seen.add(text)
                found.append({"file": name, "line": entry.line, "text": text})
    return found


def pot_difference(committed: list[Entry], regenerated: list[Entry]) -> tuple[list[str], list[str]]:
    def keys(entries: list[Entry]) -> dict[tuple, str]:
        return {(e.msgctxt, e.msgid, e.msgid_plural): e.msgid for e in entries if e.msgid}

    old, new = keys(committed), keys(regenerated)
    return (
        sorted(new[k] for k in new.keys() - old.keys()),
        sorted(old[k] for k in old.keys() - new.keys()),
    )


def tree() -> Path:
    return Path(os.environ.get("WEATHERMAP_GATE_TREE") or Path(__file__).resolve().parents[3])


def catalogs(root: Path) -> list[Path]:
    return sorted((root / "locales/po").glob("*.po"))


def read(path: Path) -> list[Entry]:
    return parse_po(path.read_text(encoding="utf-8"))


def main(argv: list[str]) -> int:
    if not argv:
        print(__doc__, file=sys.stderr)
        return 2
    command, rest = argv[0], argv[1:]
    root = tree()

    if command == "parity":
        files = [Path(a) for a in rest] or catalogs(root)
        if not files:
            print("no catalogs under locales/po", file=sys.stderr)
            return 2
        failed = 0
        for path in files:
            problems = parity_problems(read(path))
            for problem in problems:
                print(f"{path.name}: {problem}", file=sys.stderr)
            failed += len(problems)
        print(f"{len(files)} catalogs checked, {failed} specifier mismatches.")
        return 1 if failed else 0

    if command == "formats":
        out, files = Path(rest[0]), [Path(a) for a in rest[1:]] or [*catalogs(root), root / "locales/po/cacti.pot"]
        rows = [row for path in files for row in formats_to_execute(path.name, read(path))]
        out.write_text(json.dumps(rows), encoding="utf-8")
        print(f"{len(rows)} format strings from {len(files)} files.")
        return 0

    if command == "compare-pot" and len(rest) == 2:
        added, removed = pot_difference(read(Path(rest[1])), read(Path(rest[0])))
        for text in added:
            print(f"in the source but not in the template: {text!r}", file=sys.stderr)
        for text in removed:
            print(f"in the template but not in the source: {text!r}", file=sys.stderr)
        print(f"template differs by {len(added)} missing and {len(removed)} stale strings.")
        return 1 if added or removed else 0

    print(__doc__, file=sys.stderr)
    return 2


if __name__ == "__main__":
    raise SystemExit(main(sys.argv[1:]))
