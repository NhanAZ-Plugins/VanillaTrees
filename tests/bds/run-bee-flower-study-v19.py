"""Run three isolated BDS flower-placement experiments with independent seeds."""
import argparse
import collections
import gzip
import hashlib
import json
import math
from pathlib import Path
import subprocess
import sys

ROOT=Path(__file__).resolve().parents[2]

def sha(p):
    return hashlib.sha256(p.read_bytes()).hexdigest()

def interval(k,n):
    if not n:return [None,None]
    z=1.95996398454; p=k/n; d=1+z*z/n
    c=(p+z*z/(2*n))/d
    h=z*math.sqrt(p*(1-p)/n+z*z/(4*n*n))/d
    return [round(max(0,c-h),5),round(min(1,c+h),5)]

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--source",type=Path,required=True)
    p.add_argument("--output",type=Path,required=True)
    a=p.parse_args();out=a.output.resolve();out.mkdir(parents=True,exist_ok=True)
    if (out/"frozen.json").exists():raise RuntimeError("Use a new output directory")
    names=["run-bee-flower-study-v19.py","run-bds-growth-v19.py","probe-bee-flowers-v19.js","native-capture.js","gametest-level.dat"]
    files=[ROOT/"tests/bds"/n for n in names]+[a.source/"bedrock_server.exe"]
    def snapshot():return {str(f):sha(f) for f in files}
    frozen=snapshot()
    (out/"frozen.json").write_text(json.dumps(frozen,indent=2)+"\n",encoding="utf-8")
    jobs=[]
    try:
        for i in range(3):
            log=(out/f"shard-{i}.log").open("w",encoding="utf-8")
            proc=subprocess.Popen([sys.executable,"-B","-u","tests/bds/run-bds-growth-v19.py",
                "--source",str(a.source),"--output",str(out/f"shard-{i}.json.gz"),
                "--seed",str(783410925604112400+i),"--port",str(50510+2*i),"--bee-flowers-v19"],
                cwd=ROOT,stdout=log,stderr=subprocess.STDOUT)
            jobs.append((proc,log))
        for proc,log in jobs:
            if proc.wait()!=0:raise RuntimeError("A BDS shard failed; inspect shard logs")
    finally:
        for proc,log in jobs:
            if proc.poll() is None:proc.terminate();proc.wait()
            log.close()
    if snapshot()!=frozen:raise RuntimeError("Inputs changed")
    groups=collections.defaultdict(list)
    for i in range(3):
        with gzip.open(out/f"shard-{i}.json.gz","rt",encoding="utf-8") as f:data=json.load(f)
        for run in data["runs"]:
            for e in run["events"]:groups[e["mode"]].append(e)
    results={}
    for name,rows in sorted(groups.items()):
        valid=[r for r in rows if r["status"]=="tree" and
            (not r["flower"] or r.get("flowerAtGrowth")==r.get("flowerPlaced")=="minecraft:"+r["flower"])]
        k=sum(bool(r["nests"]) for r in valid);n=len(valid)
        results[name]={"attempts":len(rows),"valid_trees":n,"nests":k,
            "rate":round(k/n,5) if n else None,"wilson_95":interval(k,n),
            "outcomes":dict(collections.Counter(r["status"] for r in rows)),
            "flower_at_growth":dict(collections.Counter(r.get("flowerAtGrowth","none") for r in rows))}
    report={"scope":"BDS birch grown by player bone meal. Flower at horizontal offset (2,2). "
        "Only trees with the intended flower still present are counted. Confidence intervals are descriptive.",
        "results":results}
    (out/"comparison.json").write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")
    print("Frozen inputs verified; report saved",out,flush=True)

if __name__=="__main__":main()
