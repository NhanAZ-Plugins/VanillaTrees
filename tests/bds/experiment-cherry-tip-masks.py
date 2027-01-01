"""Test foliage masks conditioned on cherry branch tips using development data."""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import random
import runpy
import statistics

from shape_codec import decode

HERE = Path(__file__).resolve().parent
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))
HELD = runpy.run_path(str(HERE / "train-native-model.py"))["held_out"]
TIPS = runpy.run_path(str(HERE / "validate-cherry-crowns.py"))["tips"]


def turn(x, z, t):
    if t & 4:
        x = -x
    for _ in range(t & 3):
        x, z = -z, x
    return x, z


def outward(x, z):
    goal = max(abs(x), abs(z)), min(abs(x), abs(z))
    return next(t for t in range(8) if turn(x, z, t) == goal)


def inverse(t):
    return next(i for i in range(8) if turn(*turn(2, 3, t), i) == (2, 3))


def context(shape):
    wood = {(x, y, z) for x, y, z, k, _ in shape if k == "l"}
    centers = sorted(TIPS(wood))
    return wood, centers


def keys(center, centers):
    x, y, z = center
    height = y - max(c[1] for c in centers)
    radius = min(2, max(abs(x), abs(z)))
    return (len(centers), height, radius), (len(centers), height), (len(centers),)


def train():
    donors = defaultdict(list)
    with gzip.open(HERE / "saturation-samples.jsonl.gz", "rt", encoding="utf-8-sig") as f:
        for event in map(json.loads, f):
            d = event.get("data", event)
            if d.get("variant") != ["cherry", 1] or HELD(dict(d, source="saturation-full", cell=d["seq"], batch=0)):
                continue
            shape = list(decode(d["shape"]))
            _, centers = context(shape)
            if not centers:
                continue
            masks = [set() for _ in centers]
            for x, y, z, kind, _ in shape:
                if kind not in "fabcoy":
                    continue
                i = min(range(len(centers)), key=lambda j: (x-centers[j][0])**2 +
                        (y-centers[j][1])**2 + (z-centers[j][2])**2)
                cx, cy, cz = centers[i]
                dx, dz = turn(x-cx, z-cz, outward(cx, cz))
                masks[i].add((dx, y-cy, dz))
            for center, mask in zip(centers, masks):
                for key in keys(center, centers):
                    donors[key].append(mask)
    return donors


def generate(shape, donors, rng):
    wood, centers = context(shape)
    if not centers:
        return shape
    cells = {(x, y, z): (k, a) for x, y, z, k, a in shape if k not in "fabcoy"}
    for cx, cy, cz in centers:
        options = next((donors[key] for key in keys((cx, cy, cz), centers) if donors.get(key)), None)
        if not options:
            raise ValueError("No matching donor")
        mask = rng.choice(options)
        t = inverse(outward(cx, cz))
        # A centered tip has no outward direction.
        if cx == cz == 0:
            t = rng.randrange(8)
        for dx, dy, dz in mask:
            dx, dz = turn(dx, dz, t)
            pos = cx+dx, cy+dy, cz+dz
            if pos not in cells:
                cells[pos] = "f", "_"
    return [(x, y, z, k, a) for (x, y, z), (k, a) in cells.items()]


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("readbacks", type=Path)
    p.add_argument("output", type=Path)
    args = p.parse_args()
    donors = train()
    meta = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8"))["results"]["cherry:1"]
    opener = gzip.open if args.readbacks.suffix == ".gz" else open
    with opener(args.readbacks, "rt", encoding="utf-8-sig") as f:
        baseline = [r["shape"] for r in map(json.loads, f) if r["variant"] == ["cherry", 1]]
    if len(baseline) != 128 or not donors:
        raise ValueError("Expected 128 runtime trees and development donors")
    targets = {}
    for mode, path in meta["bds"].items():
        targets[mode] = [list(decode(r["data"]["shape"])) for r in D["archive"](HERE / path)
                         if (r["group"], r["event"]) == ("structures", "TREE") and
                         r["data"]["variant"] == ["cherry", 1] and r["data"]["mode"] == mode]
        if len(targets[mode]) != 128:
            raise ValueError("Expected 128 BDS targets")
    results = {}
    for seed in (20261231, 20261232, 20261233):
        rng = random.Random(seed)
        trial = [generate(s, donors, rng) for s in baseline]
        ids = {}
        pools = {name: [D["encode"](s, 1, ids) for s in shapes]
                 for name, shapes in (("runtime", baseline), ("tip_masks", trial))}
        results[str(seed)] = {}
        for mode, shapes in targets.items():
            encoded = [D["encode"](s, 1, ids) for s in shapes]
            results[str(seed)][mode] = {name: D["geometry_summary"](encoded, pool)
                                       for name, pool in pools.items()}
    report = {"method": "Development-only leaf masks assigned to the nearest wood-derived tip, "
              "normalized by outward direction and grouped by tip count, relative height and radius. "
              "Resample masks independently onto actual runtime wood. Three simulations against "
              "historical BDS targets. This is not a world readback or fresh validation.", "results": results}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
