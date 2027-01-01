"""Validate the inferred azalea canopy scatter against separate BDS captures."""
import argparse
import collections
import gzip
import json
import math
import random
import runpy
import statistics
from pathlib import Path

HERE = Path(__file__).resolve().parent
transform = runpy.run_path(str(HERE / "train-coherent-model.py"))["transform"]
decode = runpy.run_path(str(HERE / "evaluate-structure.py"))["decode"]


def canonical(shape):
    signatures = [tuple(sorted(transform(c, 1, t) for c in shape if c[3] in "lrmdh")) for t in range(8)]
    turn = min(range(8), key=lambda t: signatures[t])
    return signatures[turn], [transform(c, 1, turn) for c in shape]


def prediction(signature):
    occupied = {(x,y,z) for x,y,z,k,a in signature}
    anchors = [(x,y,z) for x,y,z,k,a in signature if k == "l" and y >= 3]
    empty = collections.defaultdict(lambda: 1.0)
    for x,y,z in anchors:
        for dx in range(-2,3):
            for dy in range(-1,2):
                for dz in range(-2,3):
                    p = (x+dx,y+dy,z+dz)
                    if p in occupied: continue
                    q = (3-abs(dx))*(2-abs(dy))*(3-abs(dz))/324
                    empty[p] *= (1-q)**50
    return {p: 1-v for p,v in empty.items()}, anchors, occupied


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds_events", type=Path)
    p.add_argument("report", type=Path)
    args = p.parse_args()
    groups = collections.defaultdict(list)
    with gzip.open(args.bds_events, "rt", encoding="utf8") as f:
        for row in map(json.loads, f):
            d = row["data"]
            species = d["variant"][0]
            if species not in ("azalea", "flowering_azalea"): continue
            sig, shape = canonical(list(decode(d["shape"])))
            groups[species,sig].append(shape)
    results = []
    for (species, sig), shapes in sorted(groups.items()):
        probs, anchors, occupied = prediction(sig)
        hits = collections.Counter((x,y,z) for s in shapes for x,y,z,k,a in s if k in "ab")
        leaves = [sum(k in "ab" for x,y,z,k,a in s) for s in shapes]
        flower = sum(k == "b" for s in shapes for x,y,z,k,a in s)
        positions = probs.keys() | hits.keys()
        mae = statistics.mean(abs(probs.get(p,0)-hits[p]/len(shapes)) for p in positions)
        results.append({"species": species, "samples": len(shapes), "anchors": len(anchors),
            "observed_leaf_mean": round(statistics.mean(leaves), 3),
            "predicted_leaf_mean": round(sum(probs.values()), 3),
            "observed_leaf_variance": round(statistics.pvariance(leaves), 3),
            "voxel_probability_mae": round(mae, 5),
            "observed_flower_fraction": round(flower/sum(leaves), 4),
            "leaves_outside_predicted_support": sum(n for p,n in hits.items() if p not in probs)})
    report = {"method": "Predicted marginal occupancy from 50 independent triangular-offset "
              "attempts per upper log. Canonical wood groups align BDS trees before comparing "
              "voxel probabilities. This tests marginal probabilities, not identical random trees.",
              "groups": results}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf8")
    print(f"Wrote {len(results)} azalea groups to {args.report}")


if __name__ == "__main__":
    main()
