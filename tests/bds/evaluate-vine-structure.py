"""Compare directional vines and geometry in BDS and actual plugin readbacks."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import runpy
import statistics

from shape_codec import decode

HERE = Path(__file__).resolve().parent
VINES = runpy.run_path(str(HERE / "evaluate-mangrove-vines.py"))
BASE = VINES["BASE"]
DIRECTIONS = VINES["DIRECTIONS"]


def orient(shape, width, turn, metric):
    cells = set()
    for x, y, z, kind, axis in shape:
        if metric == "without_vines" and kind == "v":
            continue
        if metric == "wood" and kind not in "lrmdh":
            continue
        if turn & 4:
            x = width - 1 - x
        for _ in range(turn & 3):
            x, z = width - 1 - z, x
        if kind == "l" and turn & 1 and axis in ("x", "z"):
            axis = "z" if axis == "x" else "x"
        if kind == "v" and axis.isdigit():
            axis = str(VINES["turn_bits"](int(axis), turn))
        cells.add((x, y, z, kind, axis))
    return frozenset(cells)


def counts(shapes):
    kinds = [Counter(c[3] for c in shape) for shape in shapes]
    faces = Counter()
    masks = Counter()
    for shape in shapes:
        by_pos = {tuple(c[:3]): (c[3], c[4]) for c in shape}
        for x, y, z, kind, axis in shape:
            if kind != "v":
                continue
            if not axis.isdigit() or not 1 <= int(axis) <= 15:
                masks["unknown"] += 1
                continue
            masks[axis] += 1
            for bit, (dx, dz) in DIRECTIONS.items():
                if not int(axis) & bit:
                    continue
                support = by_pos.get((x + dx, y, z + dz), ("", ""))[0]
                above = by_pos.get((x, y + 1, z), ("", ""))[0]
                faces["direct_wood" if support == "l" else "direct_leaf" if support in ("f", "O")
                      else "other_support" if support and support != "v"
                      else "above_vine" if above == "v" else "unsupported"] += 1
    return {"trees_with_vines": sum(c["v"] > 0 for c in kinds),
            "mean_blocks": {k: round(statistics.mean(c[k] for c in kinds), 3) for k in "lfvr"},
            "vine_masks": dict(masks), "vine_faces": dict(faces)}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("bds", type=Path)
    p.add_argument("plugin", type=Path)
    p.add_argument("output", type=Path)
    p.add_argument("--species", required=True)
    p.add_argument("--width", type=int, required=True)
    args = p.parse_args()
    native = defaultdict(list)
    with gzip.open(args.bds, "rt", encoding="utf-8-sig") as f:
        for event in map(json.loads, f):
            d = event.get("data", {})
            if d.get("variant") == [args.species, args.width] and event.get("event") == "TREE":
                native[d["mode"]].append(list(decode(d["shape"])))
    opener = gzip.open if args.plugin.suffix == ".gz" else open
    with opener(args.plugin, "rt", encoding="utf-8-sig") as f:
        plugin = [r["shape"] for r in map(json.loads, f)
                  if r["variant"] == [args.species, args.width]]
    if not native or not plugin:
        p.error("Both inputs must contain the requested variant")
    result = {"method": "Supplemental directional full-block Jaccard over independent samples. "
              "Vine masks rotate with coordinates. Face counts are local support checks only.",
              "plugin": {"samples": len(plugin), "counts": counts(plugin)}, "bds": {}}
    for mode, shapes in native.items():
        result["bds"][mode] = {"samples": len(shapes), "counts": counts(shapes), "scores": {}}
    for metric in ("with_vines", "without_vines", "wood"):
        candidates = list({orient(s, args.width, t, metric) for s in plugin for t in range(8)})
        for mode, shapes in native.items():
            scores = [BASE["nearest"](orient(s, args.width, 0, metric), candidates) for s in shapes]
            result["bds"][mode]["scores"][metric] = BASE["summarize"](scores)
    args.output.write_text(json.dumps(result, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
