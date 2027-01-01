"""Measure the existing nearest-geometry metric between separate BDS runs.

This is a sampling diagnostic, not an upper bound or a plugin score.
"""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import random
import runpy

METRIC = runpy.run_path(str(Path(__file__).with_name("evaluate-structure.py")))


def read(path, archive):
    groups = defaultdict(list)
    with gzip.open(path, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            if archive and (row["group"] != "structures" or row["event"] != "TREE"):
                continue
            data = row["data"] if archive or "group" in row else row
            groups[(*data["variant"], data["mode"])].append(data["shape"])
    return groups


def main():
    p = argparse.ArgumentParser()
    p.add_argument("reference", nargs="+", type=Path, help="Separate BDS development captures")
    p.add_argument("--targets", required=True, type=Path, help="BDS event archive")
    p.add_argument("--output", required=True, type=Path)
    args = p.parse_args()
    reference = defaultdict(list)
    for path in args.reference:
        for key, shapes in read(path, False).items():
            reference[key].extend(shapes)
    targets = read(args.targets, True)
    rng = random.Random(0)
    decode, transform, nearest = (METRIC[k] for k in ("decode", "transform", "nearest"))
    results = {}
    for (species, width, mode), shapes in sorted(targets.items()):
        pool = reference[species, width, mode]
        if len(pool) < 128 or len(shapes) != 128:
            raise ValueError(f"Expected at least 128 reference and 128 target samples for {species}")
        selected = rng.sample(pool, 128)
        candidates = list({transform(list(decode(s)), width, turn, "geometry")
                           for s in selected for turn in range(8)})
        values = [nearest(transform(list(decode(s)), width, 0, "geometry"), candidates) for s in shapes]
        results[f"{species}:{width}:{mode}"] = METRIC["summarize"](values)
    report = {"method": "Existing nearest geometry Jaccard, 128 separate BDS reference shapes "
              "and 128 BDS targets per mode, eight symmetries. Reference selection uses fixed "
              "random seed 0. Capture scope depends on the supplied files. Historical captures "
              "can omit vines. This measures "
              "sample variability and is not a mathematical ceiling.", "results": results}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
