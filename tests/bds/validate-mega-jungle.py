"""Check inferred mega-jungle crown rules against independent BDS captures."""
import argparse
import collections
import gzip
import json
import runpy
from pathlib import Path

BASE = runpy.run_path(str(Path(__file__).with_name("evaluate-structure.py")))
decode = BASE["decode"]


def crown_options(wood):
    height = 0
    while all((x, height, z) in wood for x in (0, 1) for z in (0, 1)):
        height += 1
    if height < 4:
        raise ValueError("Missing 2x2 jungle trunk")
    main = set()
    for dy, radius in ((-1, 5), (0, 4), (1, 3)):
        for x in range(-radius, radius + 2):
            for z in range(-radius, radius + 2):
                if max(0, -x, x-1)**2 + max(0, -z, z-1)**2 <= radius**2:
                    main.add((x, height + dy, z))
    branches = []
    for x, y, z in wood:
        if (x in (0, 1) and z in (0, 1)) or y < 2:
            continue
        distance = (2*x-1)**2 + (2*z-1)**2
        if any((x+dx, y+dy, z+dz) in wood and
               ((2*(x+dx)-1)**2 + (2*(z+dz)-1)**2 > distance or
                (dx == dz == 0 and dy == 1))
               for dx in (-1, 0, 1) for dz in (-1, 0, 1) for dy in (0, 1)):
            continue
        layers = []
        for radius in (1, 2, 3):
            layers.append({(x+dx, y+2-radius, z+dz)
                           for dx in range(-radius, radius+1) for dz in range(-radius, radius+1)
                           if dx*dx + dz*dz <= radius*radius})
        branches.append((layers[0] | layers[1], layers[2]))
    return main, branches


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds", type=Path)
    p.add_argument("report", type=Path)
    p.add_argument("--plugin", type=Path, nargs="+", help="Actual runtime exports for supplemental crown scores")
    args = p.parse_args()
    modes = collections.defaultdict(collections.Counter)
    native = collections.defaultdict(list)
    with gzip.open(args.bds, "rt", encoding="utf-8") as f:
        for row in map(json.loads, f):
            d = row["data"]
            if d["variant"] != ["jungle", 2]:
                continue
            cells = list(decode(d["shape"]))
            wood = {(x, y, z) for x, y, z, k, _ in cells if k == "l"}
            leaves = {(x, y, z) for x, y, z, k, _ in cells if k == "f"}
            native[d["mode"]].append([c for c in cells if c[3] in "lf"])
            crown, branches = crown_options(wood)
            predicted = crown - wood
            stats = modes[d["mode"]]
            for base, outer in branches:
                predicted |= base - wood
                # The observed leaves resolve the optional layer for this diagnostic only.
                extra = outer - wood - predicted
                if extra and extra <= leaves:
                    predicted |= extra
                    stats["optional_layers"] += 1
            stats["trees"] += 1
            stats["branches"] += len(branches)
            stats["false_leaves"] += len(predicted - leaves)
            stats["missing_leaves"] += len(leaves - predicted)
            stats["exact_crowns"] += predicted == leaves
    if not modes:
        raise ValueError("No large jungle captures")
    report = {"method": "Wood-derived crown rules. Optional branch layers are resolved using BDS leaves "
              "for this diagnostic, so exact_crowns is a representability check, not a generated score. "
              "Vines and other decorations are excluded.", "modes": dict(modes)}
    if args.plugin:
        report["runtime_crown_scores"] = {}
        for index, path in enumerate(args.plugin):
            opener = gzip.open if path.suffix == ".gz" else open
            with opener(path, "rt", encoding="utf-8-sig") as f:
                shapes = [[c for c in r["shape"] if c[3] in "lf"] for r in map(json.loads, f)
                          if r["variant"] == ["jungle", 2]]
            if not shapes:
                raise ValueError(f"No large jungle runtime shapes in {path}")
            candidates = list({BASE["transform"](s, 2, t, "geometry") for s in shapes for t in range(8)})
            report["runtime_crown_scores"][f"{index}:{path.name}"] = {
                "samples": len(shapes),
                "mean_leaves": round(sum(sum(c[3] == "f" for c in s) for s in shapes) / len(shapes), 2),
                "nearest_wood_and_leaves": {mode: BASE["summarize"]([
                    BASE["nearest"](BASE["transform"](s, 2, 0, "geometry"), candidates) for s in samples])
                    for mode, samples in native.items()}}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
