"""Compare crown occupancy around wood-derived cherry tips in BDS and plugin output."""
import argparse
import collections
import gzip
import json
import runpy
import statistics
from pathlib import Path

decode = runpy.run_path(str(Path(__file__).with_name("evaluate-structure.py")))["decode"]


def tips(wood):
    return [(x, y, z) for x, y, z in wood if y >= 2 and not any(
        (x+dx, y+1, z+dz) in wood or
        ((x+dx, y, z+dz) in wood and (x+dx)**2+(z+dz)**2 > x*x+z*z)
        for dx in range(-1, 2) for dz in range(-1, 2))]


def summarize(shapes):
    hits, totals, tip_counts = collections.Counter(), collections.Counter(), collections.Counter()
    leaves = []
    for shape in shapes:
        wood = {(x, y, z) for x, y, z, k, _ in shape if k == "l"}
        foliage = {(x, y, z) for x, y, z, k, _ in shape if k == "f"}
        centers = tips(wood)
        tip_counts[len(centers)] += 1
        leaves.append(len(foliage))
        if len(centers) != 1:
            continue
        x, y, z = centers[0]
        for dy in range(-3, 4):
            for dx in range(-3, 4):
                for dz in range(-3, 4):
                    pos = x+dx, y+dy, z+dz
                    if pos in wood:
                        continue
                    key = dy, max(abs(dx), abs(dz)), min(abs(dx), abs(dz))
                    totals[key] += 1
                    hits[key] += pos in foliage
    if not leaves or not totals:
        raise ValueError("No cherry trees with a single wood-derived tip")
    return tip_counts, statistics.mean(leaves), hits, totals


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("bds", type=Path)
    parser.add_argument("plugin", type=Path)
    parser.add_argument("report", type=Path)
    args = parser.parse_args()
    with gzip.open(args.bds, "rt", encoding="utf8") as f:
        bds = [list(decode(r["data"]["shape"])) for r in map(json.loads, f)
               if r["group"] == "structures" and r["event"] == "TREE" and
               r["data"]["variant"] == ["cherry", 1]]
    with gzip.open(args.plugin, "rt", encoding="utf8") as f:
        plugin = [r["shape"] for r in map(json.loads, f) if r["variant"] == ["cherry", 1]]
    bt, bl, bh, bn = summarize(bds)
    pt, pl, ph, pn = summarize(plugin)
    positions = []
    for key in sorted(bn.keys() & pn.keys()):
        positions.append({"dy": key[0], "outer": key[1], "inner": key[2],
                          "bds_probability": round(bh[key]/bn[key], 4),
                          "plugin_probability": round(ph[key]/pn[key], 4)})
    report = {"method": "Marginal leaf occupancy around a single wood-derived tip, grouped by "
              "horizontal symmetry. Independent samples; this is a supplementary check.",
              "bds_samples": len(bds), "plugin_samples": len(plugin),
              "bds_tip_counts": bt, "plugin_tip_counts": pt,
              "bds_mean_leaves": round(bl, 3), "plugin_mean_leaves": round(pl, 3),
              "mean_absolute_probability_error": round(statistics.mean(
                  abs(p["bds_probability"]-p["plugin_probability"]) for p in positions), 5),
              "positions": positions}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf8")
    print("Wrote", args.report)


if __name__ == "__main__":
    main()
