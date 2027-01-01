"""Test joint acacia wood parameters against independent BDS structures."""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path
import random
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
HELD = runpy.run_path(str(HERE / "train-native-model.py"))["held_out"]
INFER = runpy.run_path(str(HERE / "train-acacia-grammar.py"))["infer"]
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))
CROWN = runpy.run_path(str(HERE / "experiment-acacia-crown.py"))["crown"]


def parameters(shape):
    wood = {(x, y, z) for x, y, z, k, _ in shape if k == "l"}
    (lean, steps, _), (offset, length) = INFER(wood)
    height = max(y for x, y, z in wood) + 1
    main = min((p for p in wood if p[1] == height - 1), key=lambda p: p[0]**2 + p[2]**2)
    dx, dz = main[0] // steps, main[2] // steps
    start = height - lean
    trunk = {(dx * min(steps, max(0, y-start+1)), y, dz * min(steps, max(0, y-start+1)))
             for y in range(height)}
    branch = sorted(wood - trunk, key=lambda p: p[1])
    direction = 0
    if branch:
        bx, _, bz = branch[0]
        dot = bx * dx + bz * dz
        direction = 1 if dot == -1 else 2 if dot == 0 else -1
        if direction < 0:
            raise ValueError("Unexpected forward branch")
    return height, lean, steps, offset, length, direction


def generate(params):
    height, lean, steps, offset, length, direction = params
    start = height - lean
    wood = {(min(steps, max(0, y-start+1)), y, 0) for y in range(height)}
    main = steps, height - 1, 0
    leaves = CROWN(*main, True)
    if length:
        dx, dz = (-1, 0) if direction == 1 else (0, 1)
        origin_y = start - offset
        for i in range(1, length + 1):
            branch = dx * i, origin_y + i, dz * i
            wood.add(branch)
        leaves |= CROWN(*branch, False)
    return [(x, y, z, "l", "y") for x, y, z in wood] + [(x, y, z, "f", "_") for x, y, z in leaves - wood]


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("runtime", type=Path, help="4096 acacia shapes from sample-tree-shapes.php")
    p.add_argument("output", type=Path)
    args = p.parse_args()
    groups = {"development": [], "heldout": []}
    with gzip.open(HERE / "saturation-samples.jsonl.gz", "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            d = row.get("data", row)
            if d["variant"] != ["acacia", 1]:
                continue
            split = "heldout" if HELD(dict(d, source="saturation-full", cell=d["seq"], batch=0)) else "development"
            groups[split].append(list(decode(d["shape"])))
    with args.runtime.open(encoding="utf-8-sig") as f:
        runtime = [r["shape"] for r in map(json.loads, f)]
    counts = Counter(parameters(s) for s in groups["development"])
    transform = D["METRIC"]["transform"]
    for s in groups["development"] + groups["heldout"]:
        original = [c for c in s if c[3] in "lf"]
        generated = generate(parameters(s))
        target = transform(original, 1, 0, "geometry")
        if not any(transform(generated, 1, t, "geometry") == target for t in range(8)):
            raise ValueError("Parameter reconstruction changed the tree geometry")
    meta = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8"))["results"]["acacia:1"]
    historical = {}
    for mode, path in meta["bds"].items():
        historical[mode] = [list(decode(r["data"]["shape"])) for r in D["archive"](HERE / path)
                            if (r["group"], r["event"]) == ("structures", "TREE") and
                            r["data"]["variant"] == ["acacia", 1] and r["data"]["mode"] == mode]
    targets = {"heldout": groups["heldout"], **historical}
    results = {}
    population = list(counts.elements())
    for seed in (20261231, 20261232, 20261233):
        rng = random.Random(seed)
        pools = {"runtime": runtime[:128], "joint": [generate(rng.choice(population)) for _ in range(128)]}
        ids = {}
        encoded = {name: [D["encode"](s, 1, ids) for s in pool] for name, pool in pools.items()}
        results[str(seed)] = {}
        for mode, shapes in targets.items():
            native = [D["encode"](s, 1, ids) for s in shapes]
            results[str(seed)][mode] = {name: D["geometry_summary"](native, pool)
                                       for name, pool in encoded.items()}
    report = {"method": "Sample joint height, lean, steps, branch offset, length and direction "
              "from development-only BDS parameter counts. Reconstruct wood and the exactly "
              "observed crown formula. Compare 128 samples against held-out and historical "
              "BDS using the existing geometry metric. This is an offline simulation.",
              "development_samples": len(population), "exact_reconstructed_trees": sum(map(len, groups.values())),
              "parameter_combinations": len(counts), "results": results}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
