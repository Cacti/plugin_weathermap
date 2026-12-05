#!/usr/bin/env python3
"""HTTP and source checks against the disposable Cacti stack started by stack.sh.

  live.py pages --url URL --admin-file FILE --realms a.php,b.php --hash HASH [--out report.json]
                                    crawl every plugin page, image and hooked Cacti page as an administrator
  live.py refusals --url URL --admin-file FILE
                                    anonymous visitors get the login form; POST-only actions refuse a GET
  live.py addmap --url URL --admin-file FILE --file NAME
                                    add a map from configs/ the way the management page does
  live.py fetch --url URL --admin-file FILE PATH...
                                    open pages as an administrator; any PHP error fails
  live.py registration --tables F --hooks F --realms F
                                    the database holds the tables, hooks and realms the source registers
  live.py tables                    the plugin's tables, quoted for SQL
  live.py from-tag                  the release tag the upgrade suite starts from
  live.py log-problems FILE         print the cacti.log lines that are errors

The tree under test is WEATHERMAP_GATE_TREE, or the repository holding this script.
Only the standard library is used.
"""

from __future__ import annotations

import argparse
import html
import http.cookiejar
import json
import os
import re
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

PLUGIN = "plugins/weathermap"
VIEWER = "weathermap-cacti-plugin.php"
MANAGER = "weathermap-cacti-plugin-mgmt.php"
EDITOR = "weathermap-cacti-plugin-editor.php"

# PHP prints these when display_errors is on; the log check covers the rest.
PHP_OUTPUT = re.compile(
    r"(<b>(Fatal error|Parse error|Warning|Notice|Deprecated)</b>:|\b(Fatal error|Parse error|Warning|Notice|Deprecated): .{0,200} on line \d+"
    r"|Uncaught \w*(Error|Exception)).{0,300}",
    re.S,
)
# A cacti.log line that reports a failure rather than progress.
LOG_PROBLEM = re.compile(
    r"\b(ERROR|FATAL|CRITICAL)\b|\bWARNING\b|\bSQL Error\b|PHP (Notice|Warning|Deprecated|Fatal|Parse|Error)|Uncaught |\bDEPRECATED\b",
    re.I,
)
CSRF = re.compile(
    r"name=['\"]__csrf_magic['\"]\s+value=['\"]([^'\"]+)['\"]|csrfMagicToken\s*=\s*['\"]([^'\"]+)['\"]"
)
NAV = re.compile(r"\$nav\[['\"]([A-Za-z0-9_.-]+\.php):([A-Za-z0-9_]*)['\"]\]")
POST_ACTIONS = re.compile(r"\$wm_post_actions\s*=\s*\[(.*?)\];", re.S)
# Actions that change data but are not in the management page's POST-only list,
# or that the navigation names without a handler for a plain GET.
CHANGES_DATA = {
    "addmap", "newmap", "dupmap", "save", "delete_config", "map_settings_add", "map_settings_update",
    "map_settings_delete", "perms_add_user", "perms_delete_user", "group_update", "groupadmin_delete",
    "chgroup_update", "rebuildnow", "enable_poller_output", "actions",
}
# Query strings for the actions that need a row: the map seeded as id 1, its
# group 1, and the config file it was made from. The image actions name the map
# by its 20 character file hash, filled in for {hash}.
QUERIES = {
    (VIEWER, "viewmap"): "id=1",
    (VIEWER, "liveview"): "id=1",
    (VIEWER, "liveviewimage"): "id={hash}",
    (VIEWER, "viewimage"): "id={hash}",
    (VIEWER, "viewthumb"): "id={hash}",
    (MANAGER, "viewconfig"): "file=simple.conf",
    (MANAGER, "perms_edit"): "id=1",
    (MANAGER, "map_settings"): "id=1",
    (MANAGER, "map_settings_form"): "mapid=1",
    (MANAGER, "group_form"): "id=1",
    (MANAGER, "chgroup"): "id=1",
}
# Responses that are pictures, not pages.
IMAGES = {(VIEWER, "viewimage"), (VIEWER, "viewthumb"), (VIEWER, "liveviewimage")}
# The editor opened on the seeded map, which no realm or navigation entry names.
EXTRA_PAGES = [f"{PLUGIN}/{EDITOR}?mapname=simple.conf"]
# Pages outside the plugin on which it hooks in: a tab, a settings tab, the page title.
HOOKED_PAGES = ["index.php", "plugins.php", "settings.php?tab=wmap", "graph_view.php"]
# Pages left out of the crawl because opening them shows a known defect. The
# reason starts with the issue URL once one is filed, or with `defect:` and the
# file and line until then; fixing the defect means deleting the entry.
KNOWN_DEFECTS = {
    f"{PLUGIN}/check.php": "https://github.com/Cacti/plugin_weathermap/issues/389 check.php:99 reads 'Loaded Configuration File' from parsed phpinfo() rows whose names keep a trailing space, so every visit logs an undefined array key warning",
}
# Pages an anonymous visitor must be sent to the login form for.
ANONYMOUS_DENIED = [f"{PLUGIN}/{MANAGER}", f"{PLUGIN}/{EDITOR}?mapname=simple.conf", f"{PLUGIN}/check.php", f"{PLUGIN}/{VIEWER}"]


def tree() -> Path:
    return Path(os.environ.get("WEATHERMAP_GATE_TREE") or Path(__file__).resolve().parents[3])


def log_problems(text: str) -> list[str]:
    return [line for line in text.splitlines() if LOG_PROBLEM.search(line)]


def nav_actions(root: Path) -> dict[str, set[str]]:
    """The file:action pairs the plugin registers for Cacti's navigation, which name its views."""
    found: dict[str, set[str]] = {}
    for page, action in NAV.findall((root / "setup.php").read_text(encoding="utf-8", errors="replace")):
        found.setdefault(page, set()).add(action)
    return found


def post_only_actions(root: Path) -> set[str]:
    """The management actions the plugin refuses on a GET."""
    match = POST_ACTIONS.search((root / MANAGER).read_text(encoding="utf-8", errors="replace"))
    return set(re.findall(r"'(\w+)'", match.group(1))) if match else set()


def page_urls(realm_files: list[str], root: Path, filehash: str) -> tuple[list[tuple[str, bool]], list[str]]:
    """The (URL, is image) pairs to crawl and the registered realm files the tree does not have."""
    actions = nav_actions(root)
    skip = post_only_actions(root) | CHANGES_DATA
    urls, missing = [], []
    for name in sorted(set(realm_files)):
        if not (root / name).is_file():
            missing.append(name)
            continue
        for action in sorted(actions.get(name, set()) | {""}):
            if action in skip or action == "root":
                continue
            query = [f"action={action}"] if action else []
            if (name, action) in QUERIES:
                query.append(QUERIES[(name, action)].format(hash=filehash))
            urls.append((f"{PLUGIN}/{name}" + ("?" + "&".join(query) if query else ""), (name, action) in IMAGES))
    urls += [(url, False) for url in EXTRA_PAGES + HOOKED_PAGES]
    return urls, missing


TABLE = re.compile(r"CREATE TABLE IF NOT EXISTS\s+`?(\w+)`?")
HOOK = re.compile(r"api_plugin_register_hook\(\s*'weathermap'\s*,\s*'(\w+)'\s*,\s*'(\w+)'\s*,\s*'([\w./-]+)'")
REALM = re.compile(r"api_plugin_register_realm\(\s*'weathermap'\s*,\s*'([^']+)'")


def expected_registration(root: Path) -> dict[str, set]:
    """What the plugin's own source says it creates and registers when installed."""
    setup = (root / "setup.php").read_text(encoding="utf-8", errors="replace")
    schema = (root / "includes/database.php").read_text(encoding="utf-8", errors="replace")
    realms: set[str] = set()
    for entry in REALM.findall(setup):
        realms |= {name for name in entry.split(",") if name}
    return {"tables": set(TABLE.findall(schema)), "hooks": set(HOOK.findall(setup)), "realms": realms}


def registration_problems(wanted: dict[str, set], tables: set, hooks: set, realms: set) -> list[str]:
    # Nothing found in the source means the patterns no longer match it, not that nothing is needed.
    problems = [f"no {kind} found in the source to check" for kind in ("tables", "hooks", "realms") if not wanted[kind]]
    problems += [f"table {name} is not in the database" for name in sorted(wanted["tables"] - tables)]
    problems += [f"hook {h[0]} -> {h[1]} ({h[2]}) is not registered" for h in sorted(wanted["hooks"] - hooks)]
    problems += [f"realm file {name} is not registered" for name in sorted(wanted["realms"] - realms)]
    problems += [f"hook {h[0]} -> {h[1]} ({h[2]}) is registered but the source does not register it" for h in sorted(hooks - wanted["hooks"])]
    return problems


def choose_from_tag(tags: list[str], head_tags: list[str]) -> str | None:
    """The newest release tag that is not the tree itself, so a release is upgraded from its predecessor.

    The caller passes only tags merged into the tree, so judging an older release never picks a newer one.
    """
    def key(tag: str) -> tuple[int, ...]:
        return tuple(int(n) for n in tag[1:].split("."))

    releases = [t for t in tags if re.fullmatch(r"v\d+(\.\d+)*", t) and t not in head_tags]
    return max(releases, key=key) if releases else None


class Session:
    def __init__(self, base: str) -> None:
        self.base = base.rstrip("/")
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.token: str | None = None

    def remember_token(self, body: bytes) -> None:
        found = CSRF.search(body.decode(errors="replace"))
        if found:
            self.token = html.unescape(found.group(1) or found.group(2))

    def get(self, path: str) -> tuple[int, dict, bytes]:
        try:
            with self.opener.open(f"{self.base}/{path.lstrip('/')}", timeout=60) as response:
                status, headers, body = response.status, dict(response.headers), response.read()
        except urllib.error.HTTPError as error:
            status, headers, body = error.code, dict(error.headers), error.read()
        self.remember_token(body)
        return status, headers, body

    def post(self, path: str, fields: dict[str, str]) -> tuple[int, bytes]:
        if self.token:
            fields = {**fields, "__csrf_magic": self.token}
        data = urllib.parse.urlencode(fields).encode()
        try:
            with self.opener.open(f"{self.base}/{path.lstrip('/')}", data=data, timeout=60) as response:
                status, body = response.status, response.read()
        except urllib.error.HTTPError as error:
            status, body = error.code, error.read()
        self.remember_token(body)
        return status, body

    def login(self, username: str, password: str) -> None:
        self.get("index.php")
        status, body = self.post("index.php", {"action": "login", "login_username": username, "login_password": password})
        if status != 200 or b"login_username" in body:
            raise SystemExit(f"login as {username} failed (HTTP {status})")


def admin_session(args: argparse.Namespace) -> Session:
    session = Session(args.url)
    session.login("admin", Path(args.admin_file).read_text(encoding="utf-8").strip())
    return session


def judge(status: int, headers: dict, body: bytes) -> list[str]:
    problems = []
    if status != 200:
        problems.append(f"HTTP {status}")
    text = body.decode(errors="replace")
    found = PHP_OUTPUT.search(text)
    if found:
        problems.append("PHP error in output: " + " ".join(found.group(0).split())[:240])
    if "login_username" in text:
        problems.append("showed the login form")
    title = re.search(r"<title>(.*?)</title>", text, re.S)
    if title and re.search(r"denied", title.group(1), re.I):
        problems.append("permission denied")
    if not text.strip():
        problems.append("empty page")
    return problems


def judge_image(status: int, headers: dict, body: bytes) -> list[str]:
    kind = headers.get("Content-type") or headers.get("Content-Type") or ""
    if status != 200:
        return [f"HTTP {status}"]
    if not kind.startswith("image/"):
        return [f"served {kind or 'no content type'}, not an image"]
    if not body.startswith(b"\x89PNG\r\n\x1a\n") and not body.startswith(b"\xff\xd8") and not body.startswith(b"GIF8"):
        return [f"{len(body)} bytes that are not a PNG, JPEG or GIF"]
    return []


def refusal_problems(args: argparse.Namespace, root: Path) -> list[str]:
    """What must be refused is refused: anonymous visitors and state changes by GET."""
    problems = []
    anonymous = Session(args.url)
    for url in ANONYMOUS_DENIED:
        status, _, body = anonymous.get(url)
        if b"login_username" not in body:
            problems.append(f"anonymous {url}: HTTP {status} without the login form")
    admin = admin_session(args)
    for action in sorted(post_only_actions(root)):
        status, headers, _ = admin.get(f"{PLUGIN}/{MANAGER}?action={action}&id=1&mapid=1")
        if status != 405 or "POST" not in (headers.get("Allow") or ""):
            problems.append(f"GET {MANAGER}?action={action}: HTTP {status}, expected 405 with Allow: POST")
    return problems


def crawl(args: argparse.Namespace) -> int:
    root = tree()
    urls, missing = page_urls([f for f in args.realms.split(",") if f], root, args.hash)
    session = admin_session(args)

    results, skipped, stale = [], [], []
    for url, image in urls:
        status, headers, body = session.get(url)
        found = judge_image(status, headers, body) if image else judge(status, headers, body)
        if url in KNOWN_DEFECTS:
            # A skip must not outlive its defect: a page that opens cleanly again is reported.
            (skipped if found else stale).append({"url": url, "reason": KNOWN_DEFECTS[url]})
            continue
        results.append({"url": url, "status": status, "problems": found})

    report = {"pages": results, "skipped": skipped, "stale_skips": stale, "registered_but_missing": missing}
    if args.out:
        Path(args.out).write_text(json.dumps(report, indent=2), encoding="utf-8")

    failed = [r for r in results if r["problems"]]
    for r in results:
        print(f"{'FAIL' if r['problems'] else 'ok  '} {r['status']} {r['url']}")
        for problem in r["problems"]:
            print(f"       {problem}", file=sys.stderr)
    for entry in skipped:
        print(f"skip {entry['url']}: {entry['reason']}")
    for entry in stale:
        print(f"stale skip {entry['url']}: the page opens cleanly now, so delete its KNOWN_DEFECTS entry: {entry['reason']}", file=sys.stderr)
    for name in missing:
        print(f"note: realm file {name} is registered but is not in the tree", file=sys.stderr)
    print(f"{len(results)} pages crawled, {len(failed)} with problems, {len(skipped)} skipped for known defects, {len(stale)} stale skips.")
    return 1 if failed or stale else 0


def refusals(args: argparse.Namespace) -> int:
    problems = refusal_problems(args, tree())
    for problem in problems:
        print(f"FAIL {problem}", file=sys.stderr)
    print(f"{len(ANONYMOUS_DENIED)} pages refused to an anonymous visitor and "
          f"{len(post_only_actions(tree()))} POST-only actions refused on GET; {len(problems)} not refused.")
    return 1 if problems else 0


def main(argv: list[str]) -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    commands = parser.add_subparsers(dest="command", required=True)
    pages = commands.add_parser("pages")
    pages.add_argument("--url", required=True)
    pages.add_argument("--admin-file", required=True)
    pages.add_argument("--realms", required=True)
    pages.add_argument("--hash", required=True, help="File hash of the seeded map, which names its images.")
    pages.add_argument("--out")
    refused = commands.add_parser("refusals")
    refused.add_argument("--url", required=True)
    refused.add_argument("--admin-file", required=True)
    addmap = commands.add_parser("addmap")
    addmap.add_argument("--url", required=True)
    addmap.add_argument("--admin-file", required=True)
    addmap.add_argument("--file", required=True)
    fetch = commands.add_parser("fetch")
    fetch.add_argument("--url", required=True)
    fetch.add_argument("--admin-file", required=True)
    fetch.add_argument("paths", nargs="+")
    commands.add_parser("from-tag")
    commands.add_parser("tables")
    registration = commands.add_parser("registration")
    for name in ("tables", "hooks", "realms"):
        registration.add_argument(f"--{name}", required=True)
    problems = commands.add_parser("log-problems")
    problems.add_argument("file")
    args = parser.parse_args(argv)

    if args.command == "pages":
        return crawl(args)

    if args.command == "refusals":
        return refusals(args)

    if args.command == "tables":
        print(",".join(f"'{name}'" for name in sorted(expected_registration(tree())["tables"])))
        return 0

    if args.command == "from-tag":
        git = ["git", "-C", str(tree())]
        tags = subprocess.run([*git, "tag", "--merged", "HEAD", "--list", "v*"], capture_output=True, text=True, check=False).stdout.split()
        head = subprocess.run([*git, "tag", "--points-at", "HEAD"], capture_output=True, text=True, check=False).stdout.split()
        chosen = os.environ.get("WEATHERMAP_GATE_FROM") or choose_from_tag(tags, head)
        if not chosen:
            print("no earlier release tag to upgrade from", file=sys.stderr)
            return 1
        print(chosen)
        return 0

    if args.command == "addmap":
        session = admin_session(args)
        # The page carries the CSRF token the POST needs, as it does for a browser.
        session.get(f"{PLUGIN}/{MANAGER}?action=addmap_picker")
        status, body = session.post(f"{PLUGIN}/{MANAGER}", {"action": "addmap", "file": args.file})
        found = judge(status, {}, body)
        for problem in found:
            print(f"addmap {args.file}: {problem}", file=sys.stderr)
        return 1 if found else 0

    if args.command == "fetch":
        session = admin_session(args)
        failed = 0
        for path in args.paths:
            status, headers, body = session.get(path)
            found = judge(status, headers, body)
            failed += bool(found)
            print(f"{'FAIL' if found else 'ok  '} {status} {path}")
            for problem in found:
                print(f"       {problem}", file=sys.stderr)
        return 1 if failed else 0

    if args.command == "registration":
        def rows(path: str) -> list[list[str]]:
            return [line.split("\t") for line in Path(path).read_text(encoding="utf-8").splitlines() if line.strip()]

        wanted = expected_registration(tree())
        realms = {name for row in rows(args.realms) for name in row[0].split(",") if name}
        found = registration_problems(wanted, {r[0] for r in rows(args.tables)}, {tuple(r) for r in rows(args.hooks)}, realms)
        for problem in found:
            print(problem, file=sys.stderr)
        print(
            f"{len(wanted['tables'])} tables, {len(wanted['hooks'])} hooks and {len(wanted['realms'])} realm files "
            f"expected from the source; {len(found)} differences from the database."
        )
        return 1 if found else 0

    lines = log_problems(Path(args.file).read_text(encoding="utf-8", errors="replace"))
    for line in lines:
        print(line)
    return 1 if lines else 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv[1:]))
