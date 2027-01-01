"""Measure mega-spruce geometry score variability over fixed generator batches."""
import argparse
import collections
import gzip
import json
import statistics
from pathlib import Path


def mask(shape, turn=0):
    value = 0
    for x, y, z, kind, *_ in shape:
        if kind not in "lf":
            raise ValueError(f"Unexpected spruce block {kind}")
        if turn & 4:
            x = 1 - x
        for _ in range(turn & 3):
            x, z = 1 - z, x
        if not (-9 <= x < 11 and -9 <= z < 11 and 0 <= y < 32):
            raise ValueError("Spruce block outside diagnostic bounds")
        index = (y * 20 + z + 9) * 20 + x + 9 + (12800 if kind == "l" else 0)
        value |= 1 << index
    return value


def decode(shape):
    for token in shape.split("."):
        if token:
            n = int(token[:-2], 36)
            yield n % 37 - 18, n // 1369 - 8, n // 37 % 37 - 18, token[-2]


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds", type=Path)
    p.add_argument("output", type=Path)
    p.add_argument("generators", type=Path, nargs="+")
    args = p.parse_args()
    targets = collections.defaultdict(list)
    with gzip.open(args.bds, "rt", encoding="utf-8") as f:
        for row in map(json.loads, f):
            d = row["data"]
            if d["variant"] == ["spruce", 2]:
                targets[d["mode"]].append(mask(decode(d["shape"])))
    if not targets or any(len(v) != 128 for v in targets.values()):
        raise ValueError("Expected 128 BDS samples per mode")
    report = {"method": "Geometry Jaccard with distinct logs and leaves and eight symmetries. "
              "Sixteen fixed batches of 128 pure-generator seeds at base Y=100. "
              "The first batch was verified against actual Axolotl-PM transactions.",
              "generators": {}}
    for path in args.generators:
        with path.open(encoding="utf-8-sig") as f:
            rows = list(map(json.loads, f))
        if [r["seed"] for r in rows] != list(range(2048)):
            raise ValueError("Expected seeds 0 through 2047")
        batches = []
        for start in range(0, len(rows), 128):
            candidates = {mask(r["shape"], t) for r in rows[start:start + 128] for t in range(8)}
            sizes = [(m, m.bit_count()) for m in candidates]
            scores = {}
            for mode, samples in targets.items():
                values = []
                for target in samples:
                    size, best = target.bit_count(), 0.0
                    for candidate, n in sizes:
                        if min(size, n) <= best * max(size, n):
                            continue
                        intersection = (target & candidate).bit_count()
                        best = max(best, intersection / (size + n - intersection))
                    values.append(best)
                scores[mode] = statistics.mean(values)
            batches.append(scores)
        report["generators"][path.name] = {
            "batches": batches,
            "summary": {mode: {"mean": round(statistics.mean(b[mode] for b in batches), 5),
                               "batch_sd": round(statistics.stdev(b[mode] for b in batches), 5)}
                        for mode in targets}}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
