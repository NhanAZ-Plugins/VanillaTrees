"""Measure cherry changes across 32 disjoint 128-tree runtime batches."""
import argparse
import gzip
import json
from pathlib import Path
import runpy
import statistics

from shape_codec import decode

HERE = Path(__file__).resolve().parent
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("before", type=Path)
    p.add_argument("after", type=Path)
    p.add_argument("bds", type=Path, nargs="+", help="Independent BDS event archives")
    p.add_argument("--output", type=Path, required=True)
    args = p.parse_args()
    ids = {}
    pools = {}
    for label, path in (("before", args.before), ("after", args.after)):
        with path.open(encoding="utf-8-sig") as f:
            rows = [r for r in map(json.loads, f) if r.get("variant", ["cherry", 1]) == ["cherry", 1]]
        if [r["seed"] for r in rows] != list(range(4096)):
            raise ValueError("Expected sequential seeds 0..4095")
        pools[label] = [D["encode"](r["shape"], 1, ids) for r in rows]
    results = {}
    for path in args.bds:
        targets = {"natural": [], "meal": []}
        with gzip.open(path, "rt", encoding="utf-8-sig") as f:
            for row in map(json.loads, f):
                if (row["group"], row["event"]) != ("structures", "TREE"):
                    continue
                d = row["data"]
                if d["variant"] == ["cherry", 1]:
                    targets[d["mode"]].append(D["encode"](list(decode(d["shape"])), 1, ids))
        if any(len(v) != 128 for v in targets.values()):
            raise ValueError("Expected 128 targets per mode")
        results[path.parent.name + "/" + path.name] = {}
        for mode, native in targets.items():
            scores = {}
            for label, candidates in pools.items():
                scores[label] = [D["geometry_summary"](native, candidates[i:i+128])["mean"]
                                 for i in range(0, 4096, 128)]
            delta = [b-a for a, b in zip(scores["before"], scores["after"])]
            results[path.parent.name + "/" + path.name][mode] = {
                "before_mean": round(statistics.mean(scores["before"]), 5),
                "after_mean": round(statistics.mean(scores["after"]), 5),
                "paired_delta_mean": round(statistics.mean(delta), 5),
                "paired_delta_sd": round(statistics.pstdev(delta), 5),
                "improved_batches": sum(d > 0 for d in delta),
                "batch_scores": scores}
    report = {"method": "Direct PHP generator outputs in 32 disjoint batches of 128 sequential seeds. "
              "Each batch uses the unchanged geometry metric against the same 128 BDS targets. "
              "Batch variation is descriptive, not independent BDS validation or a replacement for world readback.",
              "results": results}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
