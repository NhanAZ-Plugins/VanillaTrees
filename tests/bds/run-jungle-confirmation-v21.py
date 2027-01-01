"""Confirm actual 2x2 jungle growth distributions against the plugin."""
import argparse
import collections
import gzip
import hashlib
import json
import math
from pathlib import Path
import statistics
import subprocess
import sys

ROOT=Path(__file__).resolve().parents[2]
HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE))
from shape_codec import decode

def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()

def describe(shape):
    wood=[(x,y,z,a) for x,y,z,k,a in shape if k=="l"]
    leaves=[(x,y,z) for x,y,z,k,a in shape if k in "fabcoy"]
    top=max(y for x,y,z,a in wood)
    radius=lambda x,z:max(abs(x-0.5),abs(z-0.5))
    return {"wood_height":top+1,"wood_count":len(wood),"leaf_count":len(leaves),
        "horizontal_logs":sum(a in ("x","z") for x,y,z,a in wood),
        "wood_radius":max(radius(x,z) for x,y,z,a in wood),
        "leaf_radius":max((radius(x,z) for x,y,z in leaves),default=0),
        "leaf_top":max((y for x,y,z in leaves),default=top),
        "vines":sum(k=="v" for x,y,z,k,a in shape),
        "leaf_mean_y":statistics.mean(y for x,y,z in leaves) if leaves else 0}

def metrics(a,b):
    out={}
    for k in a[0]:
        x=[r[k] for r in a];y=[r[k] for r in b]
        se=math.sqrt(statistics.variance(x)/len(x)+statistics.variance(y)/len(y)) if min(len(x),len(y))>1 else 0
        out[k]={"bds":round(statistics.mean(x),4),"plugin":round(statistics.mean(y),4),
            "difference_se":round((statistics.mean(y)-statistics.mean(x))/se,3) if se else None}
    return out

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--source",type=Path,required=True);p.add_argument("--output",type=Path,required=True)
    p.add_argument("--seed",type=int,required=True)
    a=p.parse_args();out=a.output.resolve();out.mkdir(parents=True,exist_ok=True)
    if (out/"frozen.json").exists():raise RuntimeError("Use a new output directory")
    # Bee decoration is not invoked by the shape sampler or the captured tree geometry.
    files=[f for f in (ROOT/"src").rglob("*.php") if f.name!="BeeNestDecoration.php"]
    files += [HERE/n for n in ("run-jungle-confirmation-v21.py","run-bds-growth-v21.py",
        "probe-sapling-jungle-v21.js","native-capture.js","gametest-level.dat","shape_codec.py")]
    files += [ROOT/"tests/sapling-shapes.php",a.source/"bedrock_server.exe"]
    def snapshot():return {str(f):sha(f) for f in files}
    frozen={"seed":str(a.seed),"files":snapshot(),"scope":"Independent actual saplings, 512 per mode. Bee decoration excluded."}
    (out/"frozen.json").write_text(json.dumps(frozen,indent=2)+"\n",encoding="utf-8")
    capture=out/"saplings.json.gz"
    subprocess.run([sys.executable,"-B","-u",str(HERE/"run-bds-growth-v21.py"),"--source",str(a.source),
        "--output",str(capture),"--seed",str(a.seed),"--sapling-jungle-v21"],cwd=ROOT,check=True)
    if snapshot()!=frozen["files"]:raise RuntimeError("Inputs changed during capture")
    with gzip.open(capture,"rt",encoding="utf-8") as f:data=json.load(f)
    groups=collections.defaultdict(list);outcomes=collections.defaultdict(collections.Counter)
    for run in data["runs"]:
        for e in run["events"]:
            outcomes[e["mode"]][e["status"]]+=1
            if e["status"]=="tree":groups[e["mode"]].append(describe(list(decode(e["shape"]))))
    proc=subprocess.Popen(["php","tests/sapling-shapes.php","jungle","2","8192","jungle-confirm-v21"],
        cwd=ROOT,stdout=subprocess.PIPE,text=True,encoding="utf-8")
    plugin=[]
    for line in proc.stdout:
        s=json.loads(line)["shape"]
        if s:plugin.append(describe(s))
    if proc.wait():raise RuntimeError("Plugin sampler failed")
    results={}
    for mode,rows in sorted(groups.items()):
        conditional={}
        for h in sorted({r["wood_height"] for r in rows}):
            left=[r for r in rows if r["wood_height"]==h];right=[r for r in plugin if r["wood_height"]==h]
            if len(left)>1 and len(right)>1:
                conditional[str(h)]={"bds_n":len(left),"plugin_n":len(right),"metrics":metrics(left,right)}
        results[mode]={"outcomes":dict(outcomes[mode]),"bds_n":len(rows),"plugin_n":len(plugin),
            "bds_heights":dict(sorted(collections.Counter(r["wood_height"] for r in rows).items())),
            "plugin_heights":dict(sorted(collections.Counter(r["wood_height"] for r in plugin).items())),
            "metrics":metrics(rows,plugin),"conditional_by_height":conditional}
    report={"scope":"Independent actual 2x2 jungle growth. Standard errors are descriptive. No seed pairing.",
        "capture_sha256":sha(capture),"results":results}
    (out/"comparison.json").write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")
    print("Frozen inputs verified; report saved",flush=True)

if __name__=="__main__":main()
