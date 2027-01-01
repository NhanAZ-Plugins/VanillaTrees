"""Compare mangrove projections and block distributions on the same BDS targets."""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path
import runpy
import statistics

from shape_codec import decode

HERE = Path(__file__).resolve().parent
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))
V = runpy.run_path(str(HERE / "evaluate-mangrove-vines.py"))


def read_plugin(path):
    opener = gzip.open if path.suffix == ".gz" else open
    with opener(path, "rt", encoding="utf-8-sig") as stream:
        return [r["shape"] for r in map(json.loads, stream) if r["variant"] == ["mangrove", 1]]


def encode(shape, projection, ids):
    if projection == "no_vines":
        shape = [c for c in shape if c[3] != "v"]
    elif projection == "wood_and_leaves":
        shape = [c for c in shape if c[3] in "lf"]
    if projection != "directional":
        return D["encode"](shape, 1, ids)
    masks = []
    for turn in range(8):
        mask = 0
        for x, y, z, kind, axis in V["orient"](shape, turn, True):
            kind = "f" if kind in "fabcoy" else kind
            token = (2*x, y, 2*z, kind, axis)
            mask |= 1 << ids.setdefault(token, len(ids))
        masks.append(mask)
    return tuple(masks)


def counts(shapes):
    groups = {}
    for shape in shapes:
        lift = min(y for x, y, z, k, a in shape if k == "l")
        group = groups.setdefault("tall" if lift >= 5 else "regular", [])
        group.append(Counter(k for x, y, z, k, a in shape))
    return {form: {"samples": len(rows), "mean_blocks": {
        k: round(statistics.mean(row[k] for row in rows), 3) for k in "lfrmgsv"}}
        for form, rows in groups.items()}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("bds", type=Path)
    parser.add_argument("before", type=Path)
    parser.add_argument("after", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    native = {"natural": [], "meal": []}
    with gzip.open(args.bds, "rt", encoding="utf-8-sig") as stream:
        for row in map(json.loads, stream):
            d = row["data"]
            if d["variant"] == ["mangrove", 1]:
                native[d["mode"]].append(list(decode(d["shape"])))
    pools = {"before": read_plugin(args.before), "after": read_plugin(args.after)}
    if any(len(v) != 128 for v in [*native.values(), *pools.values()]):
        raise ValueError("Expected 128 trees in each mode and plugin export")
    scores = {}
    for projection in ("historical", "directional", "no_vines", "wood_and_leaves"):
        ids = {}
        targets = {mode: [encode(s, projection, ids) for s in shapes] for mode, shapes in native.items()}
        candidates = {name: [encode(s, projection, ids) for s in shapes] for name, shapes in pools.items()}
        scores[projection] = {name: {mode: D["geometry_summary"](rows, pool)
                                     for mode, rows in targets.items()}
                              for name, pool in candidates.items()}
    report = {"method": "Independent nearest Jaccard on 128 actual plugin trees and 128 BDS targets "
              "per mode. Historical is the unchanged acceptance metric. Directional rotates vine "
              "face masks as well as positions. Other projections omit the named block kinds. "
              "These diagnostics do not establish seed-paired parity.",
              "scores": scores, "counts": {**{mode: counts(rows) for mode, rows in native.items()},
                                            **{name: counts(rows) for name, rows in pools.items()}}}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
