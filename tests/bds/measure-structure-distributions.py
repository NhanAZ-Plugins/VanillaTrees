"""Find structural distribution differences without treating unrelated trees as paired."""
import argparse
import collections
import gzip
import json
import math
import runpy
import statistics
from pathlib import Path

ev = runpy.run_path(str(Path(__file__).with_name("evaluate-structure.py")))
NEIGHBORS = [(x,y,z) for x in (-1,0,1) for y in (-1,0,1) for z in (-1,0,1) if x or y or z]


def describe(shape, width):
    wood = {(x,y,z) for x,y,z,k,a in shape if k == "l"}
    leaves = [(x,y,z) for x,y,z,k,a in shape if k in "fabcoy"]
    roots = [(x,y,z) for x,y,z,k,a in shape if k in "rmdh"]
    if not wood or not leaves:
        raise ValueError("Missing wood or leaves")
    xs, ys, zs = zip(*leaves)
    spans = sorted((max(xs)-min(xs)+1, max(zs)-min(zs)+1))
    height = max(y for x,y,z in wood) + 1
    degrees = [sum((x+dx,y+dy,z+dz) in wood for dx,dy,dz in NEIGHBORS) for x,y,z in wood]
    return {"wood_height": height, "total_height": max(y for x,y,z,k,a in shape)+1,
            "wood_blocks": len(wood), "leaf_blocks": len(leaves), "root_blocks": len(roots),
            "root_depth": max(0, -min((y for x,y,z in roots), default=0)),
            "canopy_width_min": spans[0], "canopy_width_max": spans[1],
            "canopy_depth": max(ys)-min(ys)+1,
            "horizontal_logs": sum(k == "l" and a in ("x","z") for x,y,z,k,a in shape),
            "wood_junctions": sum(d >= 3 for d in degrees),
            "canopy_radial_moment": round(sum((x-(width-1)/2)**2 + (z-(width-1)/2)**2
                                                for x,y,z in leaves)/len(leaves), 3)}


def ks(a, b):
    ca, cb = collections.Counter(a), collections.Counter(b)
    na, nb = len(a), len(b)
    x = y = 0
    result = 0.0
    for value in sorted(ca.keys() | cb.keys()):
        x += ca[value]; y += cb[value]
        result = max(result, abs(x/na-y/nb))
    return result


def read_bds(path):
    groups = collections.defaultdict(list)
    with gzip.open(path, "rt", encoding="utf8") as f:
        for row in map(json.loads, f):
            if row["group"] == "structures" and row["event"] == "TREE":
                d = row["data"]; species, width = d["variant"]
                groups[species,width,d["mode"]].append(describe(list(ev["decode"](d["shape"])), width))
    return groups


def main():
    p = argparse.ArgumentParser()
    p.add_argument("reference_bds", type=Path)
    p.add_argument("target_bds", type=Path)
    p.add_argument("plugin_shapes", type=Path)
    p.add_argument("report", type=Path)
    args = p.parse_args()
    reference, target = read_bds(args.reference_bds), read_bds(args.target_bds)
    plugin = collections.defaultdict(list)
    with gzip.open(args.plugin_shapes, "rt", encoding="utf8") as f:
        for row in map(json.loads, f):
            species, width = row["variant"]
            plugin[species,width].append(describe(row["shape"], width))
    results = {}
    for key, rows in sorted(target.items()):
        species, width, mode = key
        ref, generated = reference[key], plugin[species,width]
        metrics = {}
        for feature in rows[0]:
            a, b, c = ([r[feature] for r in group] for group in (rows, ref, generated))
            metrics[feature] = {"bds_mean": round(statistics.mean(a), 3),
                                "plugin_mean": round(statistics.mean(c), 3),
                                "bds_vs_bds_ks": round(ks(a,b), 4),
                                "plugin_vs_bds_ks": round(ks(a,c), 4)}
        results[f"{species}:{width}:{mode}"] = {"bds_samples": len(rows), "plugin_samples": len(generated),
                                                 "features": metrics}
    report = {"method": "Rotation-invariant descriptors and empirical two-sample KS distance. "
              "Lower KS is closer. Each descriptor is marginal and does not establish 99% "
              "blockwise similarity. Reference BDS and target BDS are independent runs.", "results": results}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf8")
    print(f"Wrote {len(results)} structural distribution groups to {args.report}")


if __name__ == "__main__":
    main()
