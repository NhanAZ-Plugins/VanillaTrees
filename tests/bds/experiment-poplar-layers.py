"""Test independently sampled poplar foliage layers on held-out BDS trees."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import random
import runpy
import statistics

from shape_codec import decode

HERE = Path(__file__).resolve().parent
HELD = runpy.run_path(str(HERE / "train-native-model.py"))["held_out"]
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))
LEAVES = "fabcoy"


def layers(cells):
    result = defaultdict(set)
    for x, y, z, k, _ in cells:
        if k in LEAVES:
            result[y].add((x, z))
    return result


def turn(x, z, t):
    if t & 4:
        x = -x
    for _ in range(t & 3):
        x, z = -z, x
    return x, z


def generate(shape, donors, rng, block_size):
    wood = {(x, y, z) for x, y, z, k, _ in shape if k == "l"}
    result = [(x, y, z, k, a) for x, y, z, k, a in shape if k not in LEAVES]
    rows = sorted(layers(shape).items())
    i = 0
    while i < len(rows):
        count = min(block_size, len(rows) - i)
        while count:
            section = rows[i:i + count]
            key = tuple(max(max(abs(x), abs(z)) for x, z in points) for _, points in section)
            if key in donors and all(section[j][0] + 1 == section[j + 1][0] for j in range(count - 1)):
                break
            count -= 1
        if not count:
            raise ValueError("Missing single-layer donor")
        masks = rng.choice(donors[key])
        t = rng.randrange(8)
        for (y, _), mask in zip(section, masks):
            for x, z in mask:
                x, z = turn(x, z, t)
                if (x, y, z) not in wood:
                    result.append((x, y, z, "f", "_"))
        i += count
    return result


def summary(shapes):
    counts = [sum(k in LEAVES for x, y, z, k, a in s) for s in shapes]
    return {"mean_leaves": round(statistics.mean(counts), 2),
            "sd_leaves": round(statistics.pstdev(counts), 2)}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("readbacks", type=Path)
    p.add_argument("output", type=Path)
    p.add_argument("--seeds", type=int, nargs="+", default=[20261231, 20261232, 20261233])
    args = p.parse_args()
    donors, targets = defaultdict(list), defaultdict(list)
    with gzip.open(HERE / "saturation-samples.jsonl.gz", "rt", encoding="utf-8-sig") as f:
        for event in map(json.loads, f):
            d = event.get("data", event)
            if d.get("variant") != ["poplar", 1]:
                continue
            cells = list(decode(d["shape"]))
            if HELD(dict(d, source="saturation-full", cell=d["seq"], batch=0)):
                targets[d["mode"]].append(cells)
                continue
            wood = {(x, y, z) for x, y, z, k, _ in cells if k == "l"}
            rows = sorted(layers(cells).items())
            for i in range(len(rows)):
                for count in range(1, min(7, len(rows) - i) + 1):
                    section = rows[i:i + count]
                    if any(section[j][0] + 1 != section[j + 1][0] for j in range(count - 1)):
                        break
                    radii, masks = [], []
                    for y, points in section:
                        radius = max(max(abs(x), abs(z)) for x, z in points)
                        radii.append(radius)
                        # Wood may occupy a position where foliage would have been placed.
                        masks.append(points | {(x, z) for x, yy, z in wood
                                                if yy == y and max(abs(x), abs(z)) <= radius})
                    donors[tuple(radii)].append(masks)
    opener = gzip.open if args.readbacks.suffix == ".gz" else open
    with opener(args.readbacks, "rt", encoding="utf-8-sig") as f:
        baseline = [r["shape"] for r in map(json.loads, f) if r["variant"] == ["poplar", 1]]
    if len(baseline) != 128 or not donors or not targets:
        raise ValueError("Expected 128 poplar readbacks and development data")
    results = {mode: {} for mode in targets}
    for seed in args.seeds:
        rng = random.Random(seed)
        trials = {f"layers_{n}": [generate(s, donors, rng, n) for s in baseline] for n in (1, 2, 3, 4, 7)}
        for name, pool in (("baseline", baseline), *trials.items()):
            ids = {}
            candidates = [D["encode"](s, 1, ids) for s in pool]
            for mode, shapes in targets.items():
                encoded = [D["encode"](s, 1, ids) for s in shapes]
                score = D["geometry_summary"](encoded, candidates)["mean"]
                results[mode].setdefault(name, {"mean_scores": []})["mean_scores"].append(score)
    for modes in results.values():
        for trial in modes.values():
            trial["average"] = round(statistics.mean(trial["mean_scores"]), 4)
    report = {"method": "Development-only layer masks grouped by radius. Independently resample "
              "and rotate blocks of consecutive layers on the baseline wood and envelope. Compare against the "
              "separate BDS development holdout. The trial is a Python simulation without "
              "world placement, vines or leaf colors. This does not replace the runtime gate.",
              "seeds": args.seeds, "results": results}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
