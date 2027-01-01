"""Verify archived historical documentation against its original experiment manifests."""
import hashlib
import json
from pathlib import Path
import zipfile

ROOT = Path(__file__).resolve().parents[2]
RUNS = ROOT / "tests/bds/runs"
ARCHIVE = ROOT / "tests/bds/historical-documentation.zip"


def main():
    checked = set()
    with zipfile.ZipFile(ARCHIVE) as archive:
        if archive.testzip() is not None:
            raise RuntimeError("Historical documentation archive is corrupt")
        for manifest in RUNS.glob("*/manifest.json"):
            data = json.loads(manifest.read_text(encoding="utf-8-sig"))
            for name, expected in data.get("files_sha256", {}).items():
                if not name.lower().endswith(".md"):
                    continue
                key = (manifest.parent / name).relative_to(ROOT).as_posix()
                if hashlib.sha256(archive.read(key)).hexdigest() != expected:
                    raise RuntimeError("Historical document hash mismatch " + key)
                checked.add(key)
        for name in archive.namelist():
            if not name.startswith("tests/bds/runs/") or not name.endswith(".md"):
                raise RuntimeError("Unexpected archive entry " + name)
    print("Verified", len(checked), "historical document hashes")


if __name__ == "__main__":
    main()
