#!/usr/bin/env bash
# Build doorman-ai.zip: one top-level doorman-ai/ folder, ready to upload in WordPress.
# The plugin header, the DOORMAN_AI_VERSION constant, and readme.txt's Stable tag must match.
# Pass the tag version (without the leading v) to require that match as well:
#   scripts/build-zip.sh 0.3.4
# Add --wporg to build drmn-ai.zip, the copy for the wordpress.org directory.
# It leaves out the GitHub updater, the Update URI header and the readme paragraph about it,
# because wordpress.org delivers that copy's updates:
#   scripts/build-zip.sh --wporg 0.3.4
set -euo pipefail

wporg=0
if [[ "${1:-}" == "--wporg" ]]; then
	wporg=1
	shift
fi

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"

header="$(php -r 'preg_match("/^[ \\t]*\\*[ \\t]*Version:[ \\t]*(\\S+)/m", file_get_contents("drmn-ai.php"), $m) || exit(1); echo $m[1];')"
constant="$(php -r 'preg_match("/define\\(\\s*\\x27DOORMAN_AI_VERSION\\x27\\s*,\\s*\\x27([^\\x27]+)\\x27/", file_get_contents("drmn-ai.php"), $m) || exit(1); echo $m[1];')"
stable="$(php -r 'preg_match("/^Stable tag:[ \\t]*(\\S+)/m", file_get_contents("readme.txt"), $m) || exit(1); echo $m[1];')"

if [[ "$header" != "$constant" || "$header" != "$stable" ]]; then
	echo "Version mismatch: plugin header ${header}, DOORMAN_AI_VERSION ${constant}, readme.txt Stable tag ${stable}" >&2
	exit 1
fi

if [[ $# -ge 1 && "$1" != "$header" ]]; then
	echo "Tag version ${1} does not match plugin version ${header}" >&2
	exit 1
fi

out="$root/doorman-ai.zip"
if [[ "$wporg" == 1 ]]; then
	out="$root/drmn-ai.zip"
fi
rm -f "$out"

# Runtime plugin, license, and readmes. Tests, docs, and the release tooling stay in the repository.
python3 - "$root" "$out" "$header" "$wporg" << 'PY'
import re, sys, zipfile
from pathlib import Path

root, out, version, wporg = Path(sys.argv[1]), Path(sys.argv[2]), sys.argv[3], sys.argv[4] == "1"

# Files the wordpress.org copy leaves out or changes. wordpress.org serves that copy's updates itself.
# The public build uses its directory slug. Keep the GitHub asset compatible with its updater.
slug = "drmn-ai" if wporg else "doorman-ai"
wporg_skip = {"src/WordPress/GithubUpdater.php", "README.md"}

def wporg_text(rel: str, text: str) -> str:
    if rel == "drmn-ai.php":
        text, n = re.subn(r"^ \* Update URI:.*\n", "", text, flags=re.M)
        if n != 1:
            sys.exit("Update URI header not found in drmn-ai.php")
    elif rel == "src/WordPress/Plugin.php":
        text, n = re.subn(r"^[ \t]*// github-release:start.*?// github-release:end[^\n]*\n", "", text, flags=re.M | re.S)
        if n != 1:
            sys.exit("github-release markers not found in src/WordPress/Plugin.php")
    elif rel == "readme.txt":
        text, n = re.subn(r"^To look for a new version of this plugin, .*\n\n", "", text, flags=re.M)
        if n != 1:
            sys.exit("GitHub update paragraph not found in readme.txt")
    return text
skip_dirs = {".git", ".github", "tests", "docs", "scripts", "node_modules", ".cursor", "vendor", ".phpunit.cache"}
skip_names = {".gitignore", ".gitattributes", ".DS_Store", "composer.json", "composer.lock", "phpunit.xml.dist", "CLA.md", "CONTRIBUTING.md"}

def allowed(path: Path) -> bool:
    rel = path.relative_to(root)
    if any(part in skip_dirs for part in rel.parts):
        return False
    if path.name in skip_names or path.suffix == ".zip":
        return False
    return True

count = 0
with zipfile.ZipFile(out, "w", compression=zipfile.ZIP_DEFLATED) as zf:
    for path in sorted(root.rglob("*")):
        if not allowed(path):
            continue
        if path.is_symlink():
            sys.exit(f"Refusing to package symlink: {path.relative_to(root)}")
        if not path.is_file():
            continue
        rel = path.relative_to(root).as_posix()
        target = f"{slug}.php" if rel == "drmn-ai.php" else rel
        arc = f"{slug}/{target}"
        if wporg and rel in wporg_skip:
            continue
        if wporg and rel in ("drmn-ai.php", "src/WordPress/Plugin.php", "readme.txt"):
            zf.writestr(arc, wporg_text(rel, path.read_text(encoding="utf-8")))
        else:
            zf.write(path, arc)
        count += 1
    names = zf.namelist()

forbidden = (".git/", ".github/", "tests/", "node_modules/", "docs/", "scripts/", "vendor/", ".phpunit.cache/")
forbidden_names = {"composer.json", "composer.lock", "phpunit.xml.dist"}
if not names:
    sys.exit("zip is empty")
for name in names:
    if name.startswith("/") or ".." in name.split("/"):
        sys.exit(f"unsafe zip entry: {name}")
    if not name.startswith(f"{slug}/"):
        sys.exit(f"entry outside {slug}/: {name}")
    rest = name[len(slug) + 1:]
    for prefix in forbidden:
        if rest.startswith(prefix) or f"/{prefix}" in "/" + rest:
            sys.exit(f"forbidden path in zip: {name}")
    if Path(rest).name in forbidden_names:
        sys.exit(f"forbidden path in zip: {name}")
header = zipfile.ZipFile(out).read(f"{slug}/{slug}.php").decode("utf-8")
stable = zipfile.ZipFile(out).read(f"{slug}/readme.txt").decode("utf-8")
if f"* Version:           {version}" not in header:
    sys.exit("plugin header version missing from ZIP")
if f"Stable tag: {version}" not in stable:
    sys.exit("Stable tag missing from zipped readme.txt")
if wporg:
    if not re.search(r"^ \* Text Domain:\s*drmn-ai\s*$", header, re.M):
        sys.exit("Directory text domain must match drmn-ai")
    if names.count("drmn-ai/drmn-ai.php") != 1 or "drmn-ai/doorman-ai.php" in names:
        sys.exit("Unexpected directory entry point")
    z = zipfile.ZipFile(out)
    if set(z.namelist()) & {f"{slug}/{path}" for path in wporg_skip}:
        sys.exit("GitHub-only file in directory ZIP")
    if len(z.read(f"{slug}/readme.txt")) > 10000:
        sys.exit("Trim directory readme before release")
    for name in z.namelist():
        if not name.endswith((".php", ".txt", ".js")):
            continue
        body = z.read(name).decode("utf-8", "replace")
        for needle in ("GithubUpdater", "Update URI:", "api.github.com"):
            if needle in body:
                sys.exit(f"{needle} left in {name} of the wordpress.org build")
print(f"{out.name} {version}: {count} files, single top-level {slug}/")
PY
