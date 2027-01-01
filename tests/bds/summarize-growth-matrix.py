"""Summarize the two-shard BDS soil and obstruction probe."""
import argparse
import json
from pathlib import Path

p = argparse.ArgumentParser()
p.add_argument("root", type=Path)
p.add_argument("output", type=Path)
args = p.parse_args()
rows = []
for log in sorted(args.root.glob("shard-*/instances/oaktest/logs/server.log")):
    for line in log.open(encoding="utf-8", errors="replace"):
        if "NATIVESAT GROWTH " in line:
            rows.append(json.loads(line.split("NATIVESAT GROWTH ", 1)[1]))
if len(rows) != 54:
    raise ValueError(f"Expected 54 observations, got {len(rows)}")
rows.sort(key=lambda r: (r["s"], r["soil"], r["obstacle"]))
report = {"bds": "1.26.71.1", "notes": ["Each row has 16 plots, with at most 12 dispenser bone-meal attempts.",
          "Center and side obstacles are stone at offsets (0,2,0) and (1,2,0).",
          "Dark and pale oak use 2x2 saplings. Blocks were placed by script."], "growth": rows}
args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
