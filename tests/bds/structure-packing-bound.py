"""Bound the existing mean nearest Jaccard score on a fixed BDS sample.

The same plugin candidate pool is used for every growth mode of a variant.
Jaccard distance with the eight allowed symmetries satisfies the triangle
inequality. A candidate can therefore be within epsilon of at most one member
of a set whose pairwise distances exceed twice epsilon.
"""
import argparse
import collections
import gzip
import json
import runpy
from pathlib import Path

METRIC = runpy.run_path(str(Path(__file__).with_name("evaluate-structure.py")))


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds", type=Path)
    p.add_argument("output", type=Path)
    p.add_argument("--candidates", type=int, default=128)
    args = p.parse_args()
    if args.candidates < 1:
        p.error("Candidate count must be positive")
    groups = collections.defaultdict(list)
    with gzip.open(args.bds, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            if row["group"] != "structures" or row["event"] != "TREE":
                continue
            d = row["data"]
            groups[tuple(d["variant"])].append(d["shape"])
    result = {}
    for (species, width), shapes in sorted(groups.items()):
        turns = [[METRIC["transform"](list(METRIC["decode"](s)), width, t, "geometry")
                  for t in range(8)] for s in shapes]
        distances = {}
        for i in range(len(turns)):
            a = turns[i][0]
            for j in range(i):
                best = max(len(a & b) / len(a | b) if a or b else 1.0 for b in turns[j])
                distances[i, j] = 1.0 - best
        bounds = []
        for epsilon in (0.02, 0.05, 0.10, 0.15, 0.20):
            # A deterministic greedy packing is sufficient for a valid bound.
            adjacent = [set() for _ in turns]
            for (i, j), d in distances.items():
                if d <= 2 * epsilon:
                    adjacent[i].add(j)
                    adjacent[j].add(i)
            chosen = []
            for i in sorted(range(len(turns)), key=lambda j: (len(adjacent[j]), j)):
                if not any(j in adjacent[i] for j in chosen):
                    chosen.append(i)
            upper = 1 - epsilon * max(0, len(chosen) - args.candidates) / len(turns)
            bounds.append({"epsilon": epsilon, "packed_targets": len(chosen),
                           "mean_similarity_upper_bound": round(upper, 6)})
        result[f"{species}:{width}"] = {"targets": len(turns),
            "minimum_pairwise_distance": round(min(distances.values()), 6) if distances else None,
            "bounds": bounds}
    report = {"method": "Finite-sample upper bound for one shared pool of candidates, using "
              "the existing geometry Jaccard and eight symmetries. Modes are pooled with "
              "equal weight per tree. This is not a population bound or a replacement score.",
              "candidates": args.candidates, "results": result}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
