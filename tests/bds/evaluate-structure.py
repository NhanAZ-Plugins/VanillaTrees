"""Compare actual plugin transactions with independent BDS tree captures."""
import argparse
import collections
import gzip
import json
import math
import statistics
from pathlib import Path
from shape_codec import decode

LEAVES = "fabcoy"
WOOD = "lrmdh"


def transform(shape, width, turn, metric):
    result = set()
    for x,y,z,k,a in shape:
        if metric == "wood" and k not in WOOD:
            continue
        if metric == "geometry" and k in LEAVES:
            k = "f"
        x,z = 2*x-(width-1), 2*z-(width-1)
        if turn & 4:
            x = -x
        for _ in range(turn & 3):
            x,z = -z,x
        if turn & 1 and a in ("x", "z"):
            a = "z" if a == "x" else "x"
        result.add((x,y,z,k,a))
    return frozenset(result)


def nearest(target, candidates):
    best = 0.0
    for candidate in candidates:
        if not candidate and not target:
            return 1.0
        if min(len(target), len(candidate)) <= best * max(len(target), len(candidate)):
            continue
        intersection = len(target & candidate)
        score = intersection / (len(target) + len(candidate) - intersection)
        if score > best:
            best = score
            if best == 1.0:
                break
    return best


def summarize(values):
    ordered = sorted(values)
    return {"mean": round(statistics.mean(values), 4),
            "p05": round(ordered[math.floor((len(ordered)-1)*0.05)], 4),
            "exact": sum(v == 1.0 for v in values)}


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds_events", type=Path, help="Archived BDS suite events, gzip JSONL")
    p.add_argument("plugin_shapes", type=Path, help="Actual plugin transactions, JSONL or gzip")
    p.add_argument("report", type=Path)
    args = p.parse_args()
    native, generated = collections.defaultdict(list), collections.defaultdict(list)
    with gzip.open(args.bds_events, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            if row["group"] == "structures" and row["event"] == "TREE":
                d = row["data"]
                native[(*d["variant"], d["mode"])].append(list(decode(d["shape"])))
    opener = gzip.open if args.plugin_shapes.suffix == ".gz" else open
    with opener(args.plugin_shapes, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            generated[tuple(row["variant"])].append(row["shape"])
    results = {}
    for (species, width), shapes in sorted(generated.items()):
        metrics = {}
        for metric in ("geometry", "full", "wood"):
            candidates = list({transform(s, width, t, metric) for s in shapes for t in range(8)})
            for mode in ("natural", "meal"):
                samples = native.get((species, width, mode), [])
                if not samples:
                    continue
                key = f"{species}:{width}:{mode}"
                results.setdefault(key, {"bds_samples": len(samples), "plugin_samples": len(shapes)})
                values = [nearest(transform(s, width, 0, metric), candidates) for s in samples]
                results[key][metric] = summarize(values)
    report = {"method": "Mean nearest Jaccard over independent BDS samples and actual plugin "
              "transactions, allowing 8 horizontal symmetries. Geometry merges leaf varieties; "
              "full retains block kind, wood retains logs and roots. Log axes are compared. "
              "Samples are not seed/position paired. Nearest scores depend on candidate count "
              "and do not establish vanilla parity.", "results": results}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(f"Wrote {len(results)} groups to {args.report}")


if __name__ == "__main__":
    main()
