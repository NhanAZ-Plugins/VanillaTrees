"""Compare mangrove root and decoration distributions without changing tree Jaccard."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
from shape_codec import decode


def describe(trees):
    groups = defaultdict(lambda: {"trees": 0, "hist": defaultdict(Counter), "cells": Counter(), "rays": 0})
    for cells in trees:
        wood = {(x, y, z) for x, y, z, k, _ in cells if k == "l"}
        roots = {(x, y, z) for x, y, z, k, _ in cells if k in "rm"}
        lift = min(y for _, y, _ in wood)
        group = groups[lift]
        group["trees"] += 1
        kinds = Counter(k for _, _, _, k, _ in cells)
        for kind in "lrmfvgs":
            group["hist"][kind][kinds[kind]] += 1
        for dx, dz in ((1, 0), (-1, 0), (0, 1), (0, -1)):
            ray = {(x*dx + z*dz, y) for x, y, z in roots if x*dx + z*dz > 0}
            group["rays"] += 1
            group["hist"]["ray_size"][len(ray)] += 1
            group["hist"]["ray_extent"][max(d for d, _ in ray)] += 1
            group["cells"].update(ray)
    return groups


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds", type=Path)
    p.add_argument("plugin", type=Path)
    p.add_argument("output", type=Path)
    args = p.parse_args()
    native, generated = defaultdict(list), []
    with gzip.open(args.bds, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            d = row.get("data", row)
            if d["variant"] == ["mangrove", 1]:
                native[d["mode"]].append(list(decode(d["shape"])))
    with gzip.open(args.plugin, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            if row["variant"] == ["mangrove", 1]:
                generated.append(row["shape"])
    if not generated or not native:
        raise ValueError("Missing mangrove samples")
    plugin = describe(generated)
    report = {}
    for mode, trees in sorted(native.items()):
        bds = describe(trees)
        lifts = {}
        for lift in sorted(bds.keys() & plugin.keys()):
            a, b = bds[lift], plugin[lift]
            hist = {}
            for kind, av in sorted(a["hist"].items()):
                bv = b["hist"][kind]
                na, nb = sum(av.values()), sum(bv.values())
                hist[kind] = {"bds_mean": sum(k*v for k, v in av.items()) / na,
                              "plugin_mean": sum(k*v for k, v in bv.items()) / nb,
                              "total_variation": sum(abs(av[k]/na - bv[k]/nb)
                                                     for k in av.keys() | bv.keys()) / 2}
            ac, bc = a["cells"], b["cells"]
            error = sum(abs(ac[k]/a["rays"] - bc[k]/b["rays"]) for k in ac.keys() | bc.keys())
            lifts[str(lift)] = {"bds_trees": a["trees"], "plugin_trees": b["trees"],
                                "histograms": hist, "root_occupancy_l1_per_ray": error}
        report[mode] = {"bds_samples": len(trees), "plugin_samples": len(generated),
                        "by_trunk_lift": lifts,
                        "missing_plugin_lifts": sorted(bds.keys() - plugin.keys())}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
