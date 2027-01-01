"""Break down errors of the unchanged nearest-geometry evaluator by block kind."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("readbacks", type=Path, help="Full 128-per-variant actual world export")
    p.add_argument("output", type=Path)
    args = p.parse_args()
    opener = gzip.open if args.readbacks.suffix == ".gz" else open
    plugin = defaultdict(dict)
    with opener(args.readbacks, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            variant = ":".join(map(str, row["variant"]))
            if row["seed"] in plugin[variant]:
                raise ValueError(f"Duplicate seed in {variant}")
            plugin[variant][row["seed"]] = row["shape"]
    meta = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8"))["results"]
    if set(plugin) != set(meta) or any(set(v) != set(range(128)) for v in plugin.values()):
        raise ValueError("Expected 128 world readbacks per variant")
    results = {}
    for variant, entry in meta.items():
        species, width = variant.split(":")
        width = int(width)
        ids = {}
        def encode(shape):
            if entry["historical_vine_projection"]:
                shape = [(x, y, z, k, "_" if k == "v" else a) for x, y, z, k, a in shape]
            return D["encode"](shape, width, ids)
        pool = [mask for i in range(128) for mask in encode(plugin[variant][i])]
        targets = {}
        for mode, path in entry["bds"].items():
            targets[mode] = []
            for event in D["archive"](HERE / path):
                if (event["group"], event["event"]) != ("structures", "TREE"):
                    continue
                d = event["data"]
                if d["variant"] == [species, width] and d["mode"] == mode:
                    targets[mode].append(encode(list(decode(d["shape"])))[0])
            if len(targets[mode]) != 128:
                raise ValueError(f"Expected 128 targets for {variant}/{mode}")
        kind_masks = defaultdict(int)
        for token, index in ids.items():
            kind_masks[token[3]] |= 1 << index
        sizes = [mask.bit_count() for mask in pool]
        for mode, shapes in targets.items():
            missing, extra = Counter(), Counter()
            scores = []
            for target in shapes:
                n = target.bit_count()
                best_score, best = -1.0, 0
                for candidate, size in zip(pool, sizes):
                    common = (target & candidate).bit_count()
                    score = common / (n + size - common)
                    if score > best_score:
                        best_score, best = score, candidate
                scores.append(best_score)
                for kind, mask in kind_masks.items():
                    missing[kind] += (target & ~best & mask).bit_count()
                    extra[kind] += (best & ~target & mask).bit_count()
            kinds = sorted(k for k in kind_masks if missing[k] or extra[k])
            results[f"{variant}:{mode}"] = {
                "mean": round(sum(scores) / len(scores), 4),
                "missing_per_tree": {k: round(missing[k] / len(shapes), 3) for k in kinds},
                "extra_per_tree": {k: round(extra[k] / len(shapes), 3) for k in kinds}}
    report = {"method": "For each historical BDS target, use the same 128 world readbacks and "
              "eight symmetries as the original geometry evaluator. Count missing and extra "
              "tokens by kind at the nearest match. Ties use the first candidate. "
              "Historical vine projection is preserved. This is an error diagnostic.",
              "results": results}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
