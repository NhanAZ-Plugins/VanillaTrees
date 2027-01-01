"""Compare direct BDS tree-feature placement around obstacles with the plugin."""
import argparse
import collections
import gzip
import json
from pathlib import Path
import statistics
import subprocess

ROOT=Path(__file__).resolve().parents[2]


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("capture",type=Path);p.add_argument("report",type=Path)
    a=p.parse_args()
    with gzip.open(a.capture,"rt",encoding="utf-8-sig") as f:data=json.load(f)
    groups=collections.defaultdict(list)
    for run in data["runs"]:
        for e in run["events"]:groups[":".join([e["variant"][0],e["mode"]])].append(e)
    proc=subprocess.run(["php","tests/tree-obstacle-simulation.php"],cwd=ROOT,
                        capture_output=True,text=True,encoding="utf-8",check=True)
    plugin=json.loads(proc.stdout);results={}
    for key,rows in sorted(groups.items()):
        grown=[r for r in rows if r["status"]=="tree"]
        results[key]={"bds":{"n":len(rows),"grown":len(grown),
                       "mean_logs":round(statistics.mean(r["logs"] for r in grown),3) if grown else 0},
                      "plugin":plugin[key]}
    a.report.write_text(json.dumps({"scope":"Independent direct tree-feature placements. "
        "This does not measure the sapling's choice or growth timing.","results":results},indent=2)+"\n",encoding="utf-8")


if __name__=="__main__":main()
