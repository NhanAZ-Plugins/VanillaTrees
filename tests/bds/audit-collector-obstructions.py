"""Audit the old dispenser's two occupied cells against reflected control cells."""
import argparse
import collections
import gzip
import json
import runpy
from pathlib import Path

decode = runpy.run_path(str(Path(__file__).with_name("evaluate-structure.py")))["decode"]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("events", type=Path)
    parser.add_argument("report", type=Path)
    args = parser.parse_args()
    groups = collections.defaultdict(lambda: collections.Counter())
    with gzip.open(args.events, "rt", encoding="utf8") as f:
        for row in map(json.loads, f):
            if row["group"] != "structures" or row["event"] != "TREE":
                continue
            data = row["data"]
            species, width = data["variant"]
            cells = {(x,y,z) for x,y,z,_,_ in decode(data["shape"])}
            counts = groups[f'{species}:{width}:{data["mode"]}']
            counts["samples"] += 1
            for label, positions in {
                "device": [(width,0,0),(width+1,0,0)],
                "reflected": [(-1,0,0),(-2,0,0)],
                "side": [(0,0,-1),(0,0,-2)],
            }.items():
                counts[label] += sum(p in cells for p in positions)
    report = {"method": "Counts of captured blocks at the old dispenser and redstone positions "
              "and reflected controls. The old meal collector occupied device cells during growth "
              "and cleared them before capture. Counts are per cell, not per tree.",
              "results": dict(sorted(groups.items()))}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf8")
    print("Wrote", args.report)


if __name__ == "__main__":
    main()
