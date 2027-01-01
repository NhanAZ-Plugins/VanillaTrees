"""Split a world-feature JSONL gzip archive into GitHub-sized parts."""
import argparse
import collections
import gzip
import hashlib
import json
from pathlib import Path

p = argparse.ArgumentParser()
p.add_argument("archive", type=Path)
p.add_argument("directory", type=Path)
p.add_argument("--samples-per-part", type=int, default=16000)
args = p.parse_args()
if args.samples_per_part < 1:
    raise ValueError("samples-per-part must be positive")
args.directory.mkdir(parents=True, exist_ok=True)
parts, counts, digest = [], collections.Counter(), hashlib.sha256()
out = None
try:
    with gzip.open(args.archive, "rb") as source:
        for index, line in enumerate(source):
            if index % args.samples_per_part == 0:
                if out:
                    out.close()
                path = args.directory / f"world-feature-samples-{len(parts)+1:03d}.jsonl.gz"
                if path.exists():
                    raise FileExistsError(path)
                out = gzip.open(path, "wb", compresslevel=9)
                parts.append({"file": path.name, "samples": 0})
            item = json.loads(line)
            counts[item["key"]] += 1
            if item["seq"] != counts[item["key"]]:
                raise ValueError("Invalid sample sequence")
            out.write(line)
            digest.update(line)
            parts[-1]["samples"] += 1
finally:
    if out:
        out.close()
for part in parts:
    h = hashlib.sha256()
    with (args.directory / part["file"]).open("rb") as f:
        for chunk in iter(lambda: f.read(1024 * 1024), b""):
            h.update(chunk)
    part["sha256"] = h.hexdigest()
manifest = {"parts": parts, "samples": dict(counts), "uncompressedSha256": digest.hexdigest()}
(args.directory / "world-feature-samples.json").write_text(json.dumps(manifest, indent=2)+"\n", encoding="utf-8")
