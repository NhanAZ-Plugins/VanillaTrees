"""Compare conditional azalea leaf scatter in BDS and actual PHP output."""
import argparse
from collections import Counter, defaultdict
import gzip
from itertools import combinations
import json
from pathlib import Path
import runpy
import statistics

from shape_codec import decode

HERE = Path(__file__).resolve().parent
TRANSFORM = runpy.run_path(str(HERE / "train-coherent-model.py"))["transform"]
HELD = runpy.run_path(str(HERE / "train-native-model.py"))["held_out"]


def canonical(shape):
    signatures = [tuple(sorted(TRANSFORM(c, 1, t) for c in shape if c[3] in "ld")) for t in range(8)]
    turn = min(range(8), key=lambda t: signatures[t])
    return signatures[turn], [TRANSFORM(c, 1, turn) for c in shape]


def summarize(shapes):
    singles, pairs, counts = Counter(), Counter(), []
    flowers = 0
    for s in shapes:
        leaves = sorted((x, y, z) for x, y, z, k, _ in s if k in "ab")
        singles.update(leaves)
        pairs.update(combinations(leaves, 2))
        counts.append(len(leaves))
        flowers += sum(k == "b" for x, y, z, k, _ in s)
    n = len(shapes)
    return n, singles, pairs, {"samples": n, "mean_leaves": round(statistics.mean(counts), 4),
                              "variance_leaves": round(statistics.pvariance(counts), 4),
                              "flower_fraction": round(flowers / sum(counts), 4)}


def compare(a, b):
    na, sa, pa, _ = a
    nb, sb, pb, _ = b
    positions = sorted(sa.keys() | sb.keys())
    singles = [abs(sa[p] / na - sb[p] / nb) for p in positions]
    pairs = []
    for x, y in combinations(positions, 2):
        ca = pa[(x, y)] / na - sa[x] * sa[y] / na**2
        cb = pb[(x, y)] / nb - sb[x] * sb[y] / nb**2
        pairs.append(abs(ca - cb))
    return {"voxel_probability_mae": round(statistics.mean(singles), 5),
            "pair_covariance_mae": round(statistics.mean(pairs), 5)}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("runtime", type=Path, help="4096 actual azalea shapes")
    p.add_argument("output", type=Path)
    args = p.parse_args()
    groups = defaultdict(lambda: defaultdict(list))
    with gzip.open(HERE / "saturation-samples.jsonl.gz", "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            d = row.get("data", row)
            if d["variant"] != ["azalea", 1]:
                continue
            split = "heldout" if HELD(dict(d, source="saturation-full", cell=d["seq"], batch=0)) else "development"
            wood, shape = canonical(list(decode(d["shape"])))
            groups[wood][split].append(shape)
    with args.runtime.open(encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            wood, shape = canonical(row["shape"])
            groups[wood]["runtime"].append(shape)
    results = []
    for wood, group in sorted(groups.items()):
        if set(group) != {"development", "heldout", "runtime"}:
            raise ValueError("Unexpected wood group")
        summaries = {name: summarize(shapes) for name, shapes in group.items()}
        results.append({"wood": wood, "groups": {k: v[3] for k, v in summaries.items()},
                        "heldout_vs_development": compare(summaries["heldout"], summaries["development"]),
                        "heldout_vs_runtime": compare(summaries["heldout"], summaries["runtime"])})
    report = {"method": "Align wood and rooted dirt by horizontal symmetry. Compare azalea leaf "
              "occupancy and pair covariance within each wood group. Finite sample noise affects "
              "both comparisons. This is a conditional diagnostic, not the geometry acceptance score.",
              "groups": results}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
