"""Compare plugin and independent BDS candidate pools at equal size."""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import random
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("readbacks", type=Path, help="128-per-variant actual world export, optionally gzipped")
    p.add_argument("output", type=Path)
    args = p.parse_args()
    opener = gzip.open if args.readbacks.suffix == ".gz" else open
    plugin = defaultdict(dict)
    with opener(args.readbacks, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            variant = ":".join(map(str, row["variant"]))
            if row["seed"] in plugin[variant]:
                raise ValueError(f"Duplicate plugin seed in {variant}")
            plugin[variant][row["seed"]] = row["shape"]
    meta = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8"))["results"]
    if set(plugin) != set(meta) or any(set(v) != set(range(128)) for v in plugin.values()):
        raise ValueError("Expected 128 readbacks for every variant")
    results = {}
    for variant, entry in meta.items():
        species, width = variant.split(":")
        width = int(width)
        for mode, filename in entry["bds"].items():
            targets = []
            for event in D["archive"](HERE / filename):
                if (event["group"], event["event"]) != ("structures", "TREE"):
                    continue
                d = event["data"]
                if d["variant"] == [species, width] and d["mode"] == mode:
                    targets.append(list(decode(d["shape"])))
            if len(targets) != 128:
                raise ValueError(f"Expected 128 targets for {variant}/{mode}")
            ids = {}
            def encode(shape):
                if entry["historical_vine_projection"]:
                    shape = [(x, y, z, k, "_" if k == "v" else a) for x, y, z, k, a in shape]
                return D["encode"](shape, width, ids)
            bds = [encode(s) for s in targets]
            generated = [encode(plugin[variant][i]) for i in range(128)]
            order = list(range(128))
            random.Random(f"reference:{variant}:{mode}").shuffle(order)
            folds = []
            for fold in range(2):
                test, reference = order[64*fold:64*(fold+1)], order[64*(1-fold):64*(2-fold)]
                candidates = generated[64*fold:64*(fold+1)]
                folds.append({"bds_vs_bds": D["geometry_summary"]([bds[i] for i in test],
                                                                  [bds[i] for i in reference]),
                              "plugin_vs_bds": D["geometry_summary"]([bds[i] for i in test], candidates)})
            results[f"{variant}:{mode}"] = {"targets": 128, "candidates_per_fold": 64, "folds": folds}
    if len(results) != 26:
        raise ValueError("Expected 26 variant/mode groups")
    report = {"method": "Two disjoint 64-target folds per historical BDS group. Each target is "
              "scored against 64 independent BDS shapes and 64 actual plugin readbacks. "
              "Eight symmetries and historical vine projection follow the original evaluator. "
              "This is a supplemental reference, not the 128-candidate acceptance score. "
              "BDS self-similarity is not an upper bound.", "results": results}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(f"Wrote {len(results)} reference groups")


if __name__ == "__main__":
    main()
