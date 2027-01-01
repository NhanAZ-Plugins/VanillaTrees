"""Verify the procedural mushroom forms against archived BDS samples."""
import argparse
import collections
import gzip
import json
import subprocess
from pathlib import Path

p=argparse.ArgumentParser()
p.add_argument("archive",type=Path)
p.add_argument("generator",type=Path)
p.add_argument("report",type=Path)
args=p.parse_args()

def normalized(blocks):
    return sorted((x,y,z,name,tuple(sorted(state.items()))) for x,y,z,name,state in blocks)

result=subprocess.run(["php",str(args.generator)],check=True,capture_output=True,text=True,encoding="utf8")
forms={(r["kind"],r["height"]):normalized(r["blocks"]) for r in map(json.loads,result.stdout.splitlines())}
counts=collections.defaultdict(collections.Counter)
with gzip.open(args.archive,"rt",encoding="utf8") as f:
    for row in map(json.loads,f):
        kind,blocks=row["key"],row["blocks"]
        if not kind.endswith("_mushroom"):continue
        height=max(b[1] for b in blocks)+1
        if normalized(blocks)!=forms.get((kind,height)):
            raise ValueError(f"Unmatched {kind} sample at height {height}")
        counts[kind][height]+=1
report={"bdsVersion":"1.26.71.1","allObservedFormsMatch":True,
        "heightCounts":{k:dict(sorted(v.items())) for k,v in counts.items()},
        "note":"Exact block and state comparison for observed forms. Height selection uses the wiki's 1-in-12 tall chance."}
args.report.write_text(json.dumps(report,indent=2)+"\n",encoding="utf8")
