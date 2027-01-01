"""Evaluate an independent branch sampler on the development holdout."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import random
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
HELD = runpy.run_path(str(HERE / "train-native-model.py"))["held_out"]
ORIENT = runpy.run_path(str(HERE / "evaluate-vine-structure.py"))["orient"]


def turn_point(x, z, turn):
    if turn & 4:
        x = 1 - x
    for _ in range(turn & 3):
        x, z = 1 - z, x
    return x, z


def split_wood(cells):
    wood = {(x, y, z) for x, y, z, k, _ in cells if k == "l"}
    h = 0
    while all((x, h, z) in wood for x in range(2) for z in range(2)):
        h += 1
    if not 9 <= h <= 30:
        raise ValueError(f"Unexpected trunk height {h}")
    remaining = {(x, y, z) for x, y, z in wood if not (x in (0, 1) and z in (0, 1))}
    branches = []
    while remaining:
        queue = [remaining.pop()]
        branch = set(queue)
        while queue:
            x, y, z = queue.pop()
            near = {(x + dx, y + dy, z + dz) for dx in (-1, 0, 1)
                    for dy in (-1, 0, 1) for dz in (-1, 0, 1)} & remaining
            remaining -= near
            branch |= near
            queue.extend(near)
        branches.append(frozenset((x, y - h, z) for x, y, z in branch))
    return h, branches


def grow_crown(wood, h, rng):
    leaves = set()
    for dy, radius in ((-1, 5), (0, 4), (1, 3)):
        for x in range(-radius, radius + 2):
            for z in range(-radius, radius + 2):
                dx, dz = max(0, -x, x - 1), max(0, -z, z - 1)
                if dx * dx + dz * dz <= radius * radius:
                    leaves.add((x, h + dy, z))
    tips = []
    for cx, cy, cz in sorted(wood):
        if (cx in (0, 1) and cz in (0, 1)) or cy < 2:
            continue
        dist = (2 * cx - 1) ** 2 + (2 * cz - 1) ** 2
        if any((cx + dx, cy + dy, cz + dz) in wood and
               ((2 * (cx + dx) - 1) ** 2 + (2 * (cz + dz) - 1) ** 2 > dist or
                (dx == dz == 0 and dy == 1))
               for dx in (-1, 0, 1) for dz in (-1, 0, 1) for dy in (0, 1)):
            continue
        tips.append((cx, cy, cz))
    for cx, cy, cz in tips:
        for layer in range(rng.randint(2, 3)):
            r = layer + 1
            leaves.update((cx + dx, cy + 1 - layer, cz + dz)
                          for dx in range(-r, r + 1) for dz in range(-r, r + 1)
                          if dx * dx + dz * dz <= r * r)
    return ([(x, y, z, "l", "y") for x, y, z in wood] +
            [(x, y, z, "f", "_") for x, y, z in leaves - wood])


def generate(model, rng):
    h, count = rng.choice(model["heights"])
    wood = {(x, y, z) for x in range(2) for z in range(2) for y in range(h)}
    added = set()
    for _ in range(count):
        for attempt in range(100):
            branch = rng.choice(model["branches"][h])
            turn = rng.randrange(8)
            points = set()
            for x, dy, z in branch:
                x, z = turn_point(x, z, turn)
                points.add((x, h + dy, z))
            touching = {(x + dx, y + dy, z + dz) for x, y, z in points
                        for dx in (-1, 0, 1) for dy in (-1, 0, 1) for dz in (-1, 0, 1)}
            if not points & wood and not touching & added:
                wood |= points
                added |= points
                break
    return grow_crown(wood, h, rng)


def score(targets, candidates, wood_only):
    ids = {}

    def encode(shape):
        return sum(1 << ids.setdefault(c, len(ids)) for c in shape)

    pool = set()
    for shape in candidates:
        for turn in range(8):
            oriented = ORIENT(shape, 2, turn, "wood" if wood_only else "without_vines")
            pool.add(encode(oriented))
    sizes = [(bits, bits.bit_count()) for bits in pool]
    values = []
    for target in targets:
        a = encode(ORIENT(target, 2, 0, "wood" if wood_only else "without_vines"))
        n = a.bit_count()
        values.append(max((a & b).bit_count() / (n + m - (a & b).bit_count()) for b, m in sizes))
    return {"mean": round(sum(values) / len(values), 4), "exact": values.count(1.0)}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("baseline", type=Path, help="Actual plugin JSONL or gzip readbacks")
    p.add_argument("output", type=Path)
    args = p.parse_args()
    model = {"heights": [], "branches": defaultdict(list)}
    targets = defaultdict(list)
    with gzip.open(HERE / "saturation-samples.jsonl.gz", "rt", encoding="utf-8-sig") as f:
        for event in map(json.loads, f):
            d = event.get("data", event)
            if d.get("variant") != ["jungle", 2]:
                continue
            cells = list(decode(d["shape"]))
            if HELD(dict(d, source="saturation-full", cell=d["seq"], batch=0)):
                targets[d["mode"]].append(cells)
            else:
                h, branches = split_wood(cells)
                model["heights"].append((h, len(branches)))
                model["branches"][h].extend(branches)
    opener = gzip.open if args.baseline.suffix == ".gz" else open
    with opener(args.baseline, "rt", encoding="utf-8-sig") as f:
        baseline = [r["shape"] for r in map(json.loads, f) if r["variant"] == ["jungle", 2]]
    if len(baseline) != 128 or not targets or not model["heights"]:
        raise ValueError("Expected 128 baseline shapes and development samples")
    rng = random.Random(20261231)
    trial = [generate(model, rng) for _ in range(128)]
    report = {"method": "Development split only. Resample trunk height and branch count jointly, "
              "then independently sample connected branch components at that height, rotating each. "
              "Crown uses the current rule. No vines or actual world placement in the trial. "
              "Compare independent held-out BDS with 128 candidates and 8 symmetries.",
              "training_trees": len(model["heights"]), "results": {}}
    for mode, shapes in targets.items():
        report["results"][mode] = {"targets": len(shapes)}
        for label, pool in (("baseline", baseline), ("trial", trial)):
            report["results"][mode][label] = {metric: score(shapes, pool, metric == "wood")
                                              for metric in ("wood", "without_vines")}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
