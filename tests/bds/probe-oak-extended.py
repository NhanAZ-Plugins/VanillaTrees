"""Inspect straight oak crowns that extend beyond the four-layer round profile."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import subprocess

from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]


def classify(cells):
    wood = {(x, y, z, a) for x, y, z, k, a in cells if k == "l"}
    if not wood or any(x or z or a != "y" or y < 0 for x, y, z, a in wood):
        return "branched"
    height = max(y for _, y, _, _ in wood) + 1
    if len(wood) != height:
        return "branched"
    for x, y, z, k, _ in cells:
        if k not in "fabcoy":
            continue
        dy = y - height
        radius = 2 if dy <= -2 else 1
        if dy < -3 or dy > 0 or abs(x) > radius or abs(z) > radius:
            return "straight_extended"
    return "straight_round"


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("sources", type=Path, nargs="+", help="BDS event or world readback JSONL, optionally gzipped")
    p.add_argument("--output", type=Path, required=True)
    p.add_argument("--generate", type=int, default=0, help="Also sample this many pure PHP seeds at Y=100")
    args = p.parse_args()
    results = {}
    for source in args.sources:
        groups = defaultdict(Counter)
        opener = gzip.open if source.suffix == ".gz" else open
        with opener(source, "rt", encoding="utf-8-sig") as f:
            for event in map(json.loads, f):
                row = event.get("data", event)
                if row.get("variant") != ["oak", 1]:
                    continue
                cells = list(decode(row["shape"])) if isinstance(row["shape"], str) else row["shape"]
                groups[row.get("mode", "runtime")][classify(cells)] += 1
        if not groups:
            raise ValueError(f"No oak samples in {source}")
        results[source.name] = groups
    if args.generate:
        if args.generate < 1:
            p.error("Sample count must be positive")
        counts = Counter()
        command = ["php", "tests/sample-tree-shapes.php", "oak", "1", str(args.generate), "--sequential", "100"]
        with subprocess.Popen(command, cwd=ROOT, stdout=subprocess.PIPE, text=True, encoding="utf-8") as proc:
            for line in proc.stdout:
                counts[classify(json.loads(line)["shape"])] += 1
            if proc.wait() or sum(counts.values()) != args.generate:
                raise RuntimeError("PHP generation failed")
        results["pure_generator"] = counts
    report = {"method": "Straight oak requires a continuous vertical center log. Extended means "
              "at least one leaf falls outside the four-layer round crown envelope. "
              "Counts describe support and frequency, not full geometry similarity.", "results": results}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
