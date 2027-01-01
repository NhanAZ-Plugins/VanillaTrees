"""Compare held-out BDS trees against equal-sized BDS and plugin shape pools.

Nearest-neighbour overlap measures coverage of a finite pool, not seed parity.
"""
import argparse
import collections
import gzip
import hashlib
import json
from pathlib import Path
import random
import statistics
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from shape_codec import decode


def encode(shape, width, turn, index):
    shape = [(x, y, z, k, a) for x, y, z, k, a in shape if k in "lfabcoyrmdh"]
    base = [(x, z) for x, y, z, k, _ in shape if k == "l" and y == 0]
    ox = min(x for x, _ in base) if width == 2 and len(base) >= 4 else 0
    oz = min(z for _, z in base) if width == 2 and len(base) >= 4 else 0
    bits = bytearray()
    for x, y, z, kind, axis in shape:
        if kind in "fabcoy":
            kind, axis = "f", "_"
        x, z = 2*(x-ox)-(width-1), 2*(z-oz)-(width-1)
        if turn & 4:
            x = -x
        for _ in range(turn & 3):
            x, z = -z, x
        if turn & 1 and axis in ("x", "z"):
            axis = "z" if axis == "x" else "x"
        token = x, y, z, kind, axis
        i = index.setdefault(token, len(index))
        if i // 8 >= len(bits):
            bits.extend(b"\0" * (i//8+1-len(bits)))
        bits[i//8] |= 1 << (i%8)
    return int.from_bytes(bits, "little")


def pool(shapes, width, index):
    masks = {encode(s, width, t, index) for s in shapes for t in range(8)}
    return [(mask, mask.bit_count()) for mask in masks]


def nearest(target, candidates):
    best, size = 0.0, target.bit_count()
    for mask, n in candidates:
        if min(size, n) <= best * max(size, n):
            continue
        common = (target & mask).bit_count()
        best = max(best, common / max(1, size+n-common))
    return best


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("report", type=Path)
    p.add_argument("captures", nargs="+", type=Path)
    p.add_argument("--pool", type=int, default=64)
    a = p.parse_args()
    if not 1 <= a.pool <= 256:
        p.error("pool must be 1..256")
    rng = random.Random(9817442)
    groups = collections.defaultdict(list)
    for path in a.captures:
        with gzip.open(path, "rt", encoding="utf-8-sig") as f:
            data = json.load(f)
        for run in data["runs"]:
            for event in run["events"]:
                if event["status"] == "tree":
                    groups[(*event["variant"], event["mode"])].append(list(decode(event["shape"])))
    results = {}
    for species, width in sorted({(s, w) for s, w, _ in groups}):
        proc = subprocess.run(["php", "tests/sapling-shapes.php", species, str(width),
                               str(a.pool*2), "shape-coverage-v1"],
                              cwd=ROOT, capture_output=True, text=True, encoding="utf-8", check=True)
        candidates = [r["shape"] for r in map(json.loads, proc.stdout.splitlines()) if r["shape"]]
        rng.shuffle(candidates)
        for mode in ("natural", "meal"):
            shapes = groups.get((species, width, mode), [])[:]
            rng.shuffle(shapes)
            n = min(a.pool, len(shapes)//2)
            if n < 4 or len(candidates) < n:
                continue
            targets, references = shapes[:n], shapes[n:2*n]
            index = {}
            bds_pool = pool(references, width, index)
            plugin_pool = pool(candidates[:n], width, index)
            masks = [encode(s, width, 0, index) for s in targets]
            bds = [nearest(m, bds_pool) for m in masks]
            plugin = [nearest(m, plugin_pool) for m in masks]
            results[f"{species}:{width}:{mode}"] = {
                "targets": n, "pool_each": n, "bds_mean": round(statistics.mean(bds), 5),
                "plugin_mean": round(statistics.mean(plugin), 5),
                "mean_paired_difference": round(statistics.mean(p-b for p,b in zip(plugin,bds)), 5)}
        print("Compared", species, width, flush=True)
    report = {"scope": "Post-hoc nearest Jaccard of geometry with eight horizontal symmetries. "
                       "Equal reference pools. No seed pairing; scores depend on pool size.",
              "captures_sha256": {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in a.captures},
              "results": results}
    a.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
