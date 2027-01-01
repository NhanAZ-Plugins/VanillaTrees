"""Estimate 128-candidate nearest similarity without sampling noise."""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
M = runpy.run_path(str(HERE / "experiment-acacia-wood-joint.py"))
D, HELD, PARAMS, GENERATE = M["D"], M["HELD"], M["parameters"], M["generate"]


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("runtime", type=Path, help="4096 generated acacia shapes")
    p.add_argument("output", type=Path)
    args = p.parse_args()
    counts = {k: Counter() for k in ("development", "heldout", "runtime")}
    with gzip.open(HERE / "saturation-samples.jsonl.gz", "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            d = row.get("data", row)
            if d["variant"] != ["acacia", 1]:
                continue
            split = "heldout" if HELD(dict(d, source="saturation-full", cell=d["seq"], batch=0)) else "development"
            counts[split][PARAMS(list(decode(d["shape"])))] += 1
    with args.runtime.open(encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            counts["runtime"][PARAMS(row["shape"])] += 1
    if sum(counts["runtime"].values()) != 4096 or not all(counts.values()):
        raise ValueError("Expected 4096 runtime trees and both BDS splits")
    meta = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8"))["results"]["acacia:1"]
    targets = {"heldout": counts["heldout"]}
    for mode, path in meta["bds"].items():
        targets[mode] = Counter(PARAMS(list(decode(r["data"]["shape"]))) for r in D["archive"](HERE / path)
                                if (r["group"], r["event"]) == ("structures", "TREE") and
                                r["data"]["variant"] == ["acacia", 1] and r["data"]["mode"] == mode)
    ids = {}
    keys = sorted(set().union(*(c.keys() for c in counts.values()), *(c.keys() for c in targets.values())))
    masks = {k: D["encode"](GENERATE(k), 1, ids) for k in keys}
    sizes = {k: masks[k][0].bit_count() for k in keys}
    probs = {name: {k: c[k] / sum(c.values()) for k in keys}
             for name, c in counts.items() if name != "heldout"}
    results = {}
    for mode, target in targets.items():
        results[mode] = {}
        for name, probabilities in probs.items():
            mean = exact = 0.0
            for t, frequency in target.items():
                levels = Counter()
                for k, prob in probabilities.items():
                    if not prob:
                        continue
                    common = D["intersection"](masks[t][0], masks[k])
                    score = common / (sizes[t] + sizes[k] - common)
                    levels[score] += prob
                cumulative = last = expected = 0.0
                for score, probability in sorted(levels.items()):
                    cumulative = min(1.0, cumulative + probability)
                    expected += score * (cumulative**128 - last**128)
                    last = cumulative
                mean += frequency * expected
                exact += frequency * (1 - (1 - levels[1.0])**128)
            results[mode][name] = {"expected_mean": round(mean / sum(target.values()), 5),
                                   "expected_exact_fraction": round(exact / sum(target.values()), 5)}
    report = {"method": "Compute expected nearest geometry similarity for 128 independent draws "
              "from the empirical runtime or development parameter distribution. Acacia crown "
              "reconstruction is exact on all 2508 source trees up to horizontal symmetry. "
              "This estimate assumes independent candidates and does not replace the runtime gate.",
              "samples": {k: sum(v.values()) for k, v in counts.items()}, "results": results}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
