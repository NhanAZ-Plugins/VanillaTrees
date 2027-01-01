"""Compare captured BDS chorus structures with the seeded placement model."""
import argparse
import gzip
import hashlib
import json
import statistics
import subprocess
from pathlib import Path

p=argparse.ArgumentParser()
p.add_argument("log",type=Path)
p.add_argument("generator",type=Path)
p.add_argument("archive",type=Path)
p.add_argument("report",type=Path)
args=p.parse_args()
native=[]; generated=[]; unique=set()
def metrics(shape):
    return {"height":max(c[1] for c in shape)+1,"blocks":len(shape),
            "flowers":sum(c[3]=="flower" for c in shape),
            "radius":max(max(abs(c[0]),abs(c[2])) for c in shape)}
with gzip.open(args.archive,"wt",encoding="utf8",compresslevel=9) as out:
    for line in args.log.open(encoding="utf8",errors="replace"):
        if "NATIVESAT SAMPLE " not in line: continue
        row=json.loads(line.split("NATIVESAT SAMPLE ",1)[1]); blocks=row["blocks"]
        out.write(json.dumps(row,separators=(",", ":"))+"\n")
        unique.add(hashlib.sha256(json.dumps(blocks,sort_keys=True).encode()).digest())
        native.append(metrics([[x,y,z,"flower" if name=="chorus_flower" else "plant"] for x,y,z,name,_ in blocks]))
proc=subprocess.run(["php",str(args.generator)],check=True,capture_output=True,text=True,encoding="utf8")
for line in proc.stdout.splitlines(): generated.append(metrics(json.loads(line)))
def summarize(rows):
    return {"samples":len(rows),"metrics":{k:{"mean":round(statistics.mean(r[k] for r in rows),3),
            "min":min(r[k] for r in rows),"max":max(r[k] for r in rows)} for k in rows[0]}}
report={"bdsVersion":"1.26.71.1","uniqueOriented":len(unique),"bds":summarize(native),
        "generated":summarize(generated),"note":"BDS flowers grown on end stone at random tick speed 1000. The model is an inferred seeded algorithm."}
args.report.write_text(json.dumps(report,indent=2)+"\n",encoding="utf8")
