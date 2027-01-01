"""Compare the acacia crown formula to BDS foliage given the exact BDS wood."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import runpy
import statistics

from shape_codec import decode

HERE = Path(__file__).resolve().parent
HELD = runpy.run_path(str(HERE / "train-native-model.py"))["held_out"]
INFER = runpy.run_path(str(HERE / "train-acacia-grammar.py"))["infer"]


def crown(cx, cy, cz, main):
    points = set()
    for layer in (0, 1):
        radius = 4 if layer == 0 else 2 if main else 1
        for dx in range(-radius, radius + 1):
            for dz in range(-radius, radius + 1):
                inside = (dx*dx + dz*dz <= (13 if main else 5) if layer == 0 else
                          dx*dx + dz*dz <= 4 if main else True)
                if inside:
                    points.add((cx + dx, cy + layer, cz + dz))
    return points


def tips(shape):
    wood = {(x, y, z) for x, y, z, k, _ in shape if k == "l"}
    (lean, steps, _), (offset, length) = INFER(wood)
    height = max(y for x, y, z in wood) + 1
    main = min((p for p in wood if p[1] == height - 1), key=lambda p: p[0]**2 + p[2]**2)
    dx, dz = main[0] // steps, main[2] // steps
    trunk = {(dx * min(steps, max(0, y - height + lean + 1)), y,
              dz * min(steps, max(0, y - height + lean + 1))) for y in range(height)}
    branch = wood - trunk
    if len(branch) != length:
        raise ValueError("Unexpected branch decomposition")
    return wood, main, max(branch, key=lambda p: p[1]) if branch else None


def analyze(shape):
    wood, main, branch = tips(shape)
    actual = {(x, y, z) for x, y, z, k, _ in shape if k in "fabcoy"}
    predicted = crown(*main, True)
    if branch:
        predicted |= crown(*branch, False)
    predicted -= wood
    missing, extra = actual - predicted, predicted - actual
    return len(actual), missing, extra


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("output", type=Path)
    args = p.parse_args()
    stats = defaultdict(list)
    missing, extra = defaultdict(Counter), defaultdict(Counter)
    with gzip.open(HERE / "saturation-samples.jsonl.gz", "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            d = row.get("data", row)
            if d["variant"] != ["acacia", 1]:
                continue
            split = "heldout" if HELD(dict(d, source="saturation-full", cell=d["seq"], batch=0)) else "development"
            shape = list(decode(d["shape"]))
            wood, tip, branch = tips(shape)
            n, m, e = analyze(shape)
            stats[split].append((n, len(m), len(e)))
            # Relative to the main tip, with radial symmetry for each position.
            for points, counter in ((m, missing[split]), (e, extra[split])):
                for x, y, z in points:
                    dx, dz = abs(x-tip[0]), abs(z-tip[2])
                    counter[(y-tip[1], max(dx, dz), min(dx, dz))] += 1
    result = {}
    for split, rows in stats.items():
        def positions(counter):
            return [{"dy": y, "outer": x, "inner": z, "count": n}
                    for (y, x, z), n in counter.most_common(20)]
        result[split] = {"samples": len(rows), "mean_leaves": round(statistics.mean(r[0] for r in rows), 3),
                         "missing_per_tree": round(statistics.mean(r[1] for r in rows), 3),
                         "extra_per_tree": round(statistics.mean(r[2] for r in rows), 3),
                         "missing_positions": positions(missing[split]), "extra_positions": positions(extra[split])}
    report = {"method": "Use BDS wood to isolate crown errors. Predict with the current acacia crown "
              "formula at the inferred main and branch tips. Separate development and held-out samples. "
              "Positions are folded around the main tip and include branch effects.", "results": result}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
