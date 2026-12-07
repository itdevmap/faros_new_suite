"""Read-only source inventory for the FAROS V2 documentation audit; no app imports."""
import hashlib
import json
import re
import sys
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
OUT = Path(__file__).resolve().parent
APP = ROOT / "faros-app"


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def inventory():
    paths = []
    for folder in ("app", "bootstrap", "config", "database", "public", "resources", "routes", "tests"):
        for p in (APP / folder).rglob("*"):
            if p.is_file() and not {"cache", "__pycache__", "node_modules"}.intersection(p.parts):
                paths.append(p)
    paths.extend(APP / n for n in ("composer.json", "composer.lock", "phpunit.xml", "artisan"))
    paths.extend(ROOT / n for n in ("START_FAROS_APP.ps1", "START_FAROS.ps1", "START_FAROS.sh", "SETUP_FAROS_CLAMAV.ps1", "AGENTS.md"))
    for folder in ("assets/ui", "docs/ui-reference"):
        paths.extend(p for p in (ROOT / folder).rglob("*") if p.is_file())
    return [{"path": p.relative_to(ROOT).as_posix(), "bytes": p.stat().st_size, "sha256": digest(p)}
            for p in sorted(set(paths)) if p.exists()]


def write(name, value):
    (OUT / name).write_text(json.dumps(value, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


mode = sys.argv[1]
current = inventory()
timestamp = datetime.now(timezone.utc).isoformat()
if mode == "before":
    write("source-inventory-before.json", {"captured_at_utc": timestamp, "files": current})
    symbols = []
    for item in current:
        p = ROOT / item["path"]
        if p.suffix != ".php":
            continue
        lines = p.read_text(encoding="utf-8-sig").splitlines()
        for no, line in enumerate(lines, 1):
            match = re.search(r"\bfunction\s+(\w+)\s*\(", line)
            if match:
                symbols.append({"file": item["path"], "line": no, "symbol": match[1]})
    write("source-symbols.json", symbols)
    locked = json.loads((APP / "composer.lock").read_text(encoding="utf-8-sig"))
    write("dependency-versions.json", [{"name": p["name"], "version": p["version"]}
          for p in locked["packages"] + locked["packages-dev"]])
    print(json.dumps({"inventory_files": len(current), "php_symbols": len(symbols)}))
elif mode == "after":
    baseline = json.loads((OUT / "source-inventory-before.json").read_text(encoding="utf-8"))
    before = {i["path"]: i["sha256"] for i in baseline["files"]}
    after = {i["path"]: i["sha256"] for i in current}
    changed = [{"path": p, "before": before.get(p), "after": after.get(p)}
               for p in sorted(before.keys() | after.keys()) if before.get(p) != after.get(p)]
    write("source-inventory-after.json", {"captured_at_utc": timestamp, "files": current})
    write("source-comparison.json", {"captured_at_utc": timestamp, "differences": changed,
          "note": "Differences indicate concurrent changes; this documentation task owns no runtime file."})
    print(json.dumps({"inventory_files": len(current), "differences": changed}))
else:
    raise SystemExit("Expected before or after")
