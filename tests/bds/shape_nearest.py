"""Nearest full-tree voxel comparison under horizontal rotations/reflections."""
import argparse
import itertools
import json
import statistics
from pathlib import Path

from analyze_structure import decode, distance_to_simple, read_rows


def transforms(voxels):
    for swap, sx, sz in itertools.product((False, True), (-1, 1), (-1, 1)):
        out = set()
        for (x, y, z), kind in voxels.items():
            if swap:
                x, z = z, x
                kind = {"x": "z", "z": "x"}.get(kind, kind)
            out.add((x * sx, y, z * sz, kind))
        yield frozenset(out)


def nearest(target, candidates):
    variants = set(transforms(target))
    size = len(target)
    best, seed = float("inf"), None
    for n, candidate in sorted(candidates, key=lambda item: abs(len(item[1]) - size)):
        lower_bound = abs(len(candidate) - size)
        if lower_bound > best:
            break
        for variant in variants:
            distance = size + len(candidate) - 2 * len(variant & candidate)
            if distance < best:
                best, seed = distance, n
                if best == 0:
                    return {"distance": best, "seed": seed}
    return {"distance": best, "seed": seed}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--bds", required=True)
    parser.add_argument("--plugin", required=True)
    parser.add_argument("--out", required=True)
    args = parser.parse_args()
    plugin = [(r["seed"], frozenset((*p, k) for p, k in decode(r["voxels"]).items()))
              for r in read_rows(args.plugin) if r["mode"] == "fancy"]
    train = [(s, v) for s, v in plugin if s < 2900]
    held_out = [(s, v) for s, v in plugin if s >= 2900]
    results = {"bds": [], "plugin_fancy_held_out": []}
    for row in read_rows(args.bds):
        voxels = decode(row["voxels"])
        if distance_to_simple(voxels) == 0:
            continue
        match = nearest(voxels, train)
        results["bds"].append({"mode": row["mode"], "blocks": len(voxels), **match})
    for seed, voxels in held_out:
        target = {(x, y, z): k for x, y, z, k in voxels}
        match = nearest(target, train)
        results["plugin_fancy_held_out"].append({"seed": seed, "blocks": len(voxels), **match})
    Path(args.out).write_text(json.dumps(results, indent=2), encoding="utf-8")


if __name__ == "__main__":
    main()
