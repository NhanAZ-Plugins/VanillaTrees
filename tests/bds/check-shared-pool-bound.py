"""Bound the unchanged nearest-geometry score for a fixed BDS capture."""
import argparse
import gzip
import json
from pathlib import Path
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("variant", help="Species and width, for example mangrove:1")
    p.add_argument("bds", type=Path)
    p.add_argument("output", type=Path)
    p.add_argument("--candidates", type=int, default=128)
    args = p.parse_args()
    species, width = args.variant.split(":")
    width = int(width)
    # The historical gate uses this projection for some variants.
    metadata = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8-sig"))
    legacy = metadata["results"][args.variant]["historical_vine_projection"]
    targets, counts, ids = [], {}, {}
    with gzip.open(args.bds, "rt", encoding="utf-8-sig") as stream:
        for row in map(json.loads, stream):
            if (row["group"], row["event"]) != ("structures", "TREE"):
                continue
            data = row["data"]
            if data["variant"] != [species, width]:
                continue
            cells = list(decode(data["shape"]))
            if legacy:
                cells = [(x, y, z, k, "_" if k == "v" else a) for x, y, z, k, a in cells]
            targets.append(D["encode"](cells, width, ids))
            counts[data["mode"]] = counts.get(data["mode"], 0) + 1
    if not targets or args.candidates < 1:
        raise ValueError("Missing targets or invalid candidate count")
    upper, price = D["bound"](D["distances"](targets), args.candidates)
    report = {"variant": args.variant, "capture": str(args.bds), "targets_by_mode": counts,
              "shared_candidates": args.candidates, "historical_vine_projection": legacy,
              "pooled_similarity_upper_bound": upper, "lambda_scaled": price,
              "scale": D["SCALE"], "rules_out_99_percent_in_all_modes": upper < .99,
              "method": "Finite-target Jaccard distance bound from diagnose-capacity.py. "
                        "Modes have equal weight per target. The bound applies to any shared "
                        "candidate pool on these targets and is not a population bound."}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
