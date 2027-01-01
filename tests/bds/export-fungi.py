"""Export fungal BDS samples, runtime templates and local-rule coverage."""
import argparse
import collections
import gzip
import hashlib
import json
import math
import random
from pathlib import Path

p = argparse.ArgumentParser()
p.add_argument("--archive", type=Path, required=True)
p.add_argument("--model", type=Path, required=True)
p.add_argument("--report", type=Path, required=True)
p.add_argument("logs", type=Path, nargs="+")
args = p.parse_args()
keys = ("crimson_fungus", "warped_fungus", "red_mushroom", "brown_mushroom")
offsets = ((1,0,0),(-1,0,0),(0,1,0),(0,-1,0),(0,0,1),(0,0,-1))
jobs = {k: {"n":0,"full":set(),"wood":set(),"local":set(),"round":1,"window":0,"new":0,
            "saturated":False,"pool":[]} for k in keys}
rng = random.Random(31821)

def digest(value):
    return hashlib.sha256(json.dumps(value, separators=(",", ":"), sort_keys=True).encode()).digest()

def rules(blocks):
    cells = {(x,y,z):(name,tuple(sorted(states.items()))) for x,y,z,name,states in blocks}
    out = set()
    for (x,y,z), here in cells.items():
        adjacent = []
        for i,(dx,dy,dz) in enumerate(offsets):
            other = cells.get((x+dx,y+dy,z+dz))
            if other is not None:
                out.add((here,i,other)); adjacent.append((i,other))
        for i,a in enumerate(adjacent):
            for b in adjacent[i+1:]: out.add((here,a,b))
    return out

with gzip.open(args.archive, "wt", encoding="utf8", compresslevel=9) as archive:
    for log in args.logs:
        for line in log.open(encoding="utf8", errors="replace"):
            if "NATIVESAT SAMPLE " not in line: continue
            r = json.loads(line.split("NATIVESAT SAMPLE ", 1)[1]); key, blocks = r["key"], r["blocks"]
            j = jobs[key]; j["n"] += 1; r["seq"] = j["n"]
            archive.write(json.dumps(r,separators=(",", ":"))+"\n")
            j["full"].add(digest(blocks)); j["wood"].add(digest([b for b in blocks if b[3].endswith("_stem")]))
            if not j["saturated"]:
                local = rules(blocks); fresh = bool(local-j["local"]); j["local"].update(local)
                if j["n"] > 64:
                    j["window"] += 1; j["new"] += int(fresh)
                    size = math.ceil(math.log(.05/(30*j["round"]*(j["round"]+1)))/math.log(.99))
                    if j["window"] >= size:
                        if not j["new"]: j["saturated"] = True
                        else: j["round"] += 1; j["window"] = j["new"] = 0
            if len(j["pool"]) < 256: j["pool"].append(blocks)
            else:
                i = rng.randrange(j["n"])
                if i < 256: j["pool"][i] = blocks
if any(not j["n"] for j in jobs.values()): raise ValueError("Missing fungal samples")
model = {"schema":1,"templates":{k:([] if k.endswith("_mushroom") else j["pool"]) for k,j in jobs.items()}}
with gzip.open(args.model,"wt",encoding="utf8",compresslevel=9) as f: json.dump(model,f,separators=(",", ":"))
report = {"bds":"1.26.71.1","criterion":{"unseenMass":.01,"familywiseConfidence":.95,
          "assumption":"Independent stationary samples; local rules include oriented neighbors and junctions."},
          "jobs":{k:{"samples":j["n"],"uniqueFull":len(j["full"]),"uniqueWood":len(j["wood"]),
          "localRules":len(j["local"]),"localSaturated":j["saturated"],"round":j["round"],
          "window":j["window"],"newInWindow":j["new"],"runtimeTemplates":0 if k.endswith("_mushroom") else len(j["pool"]),
          "runtimeMode":"procedural" if k.endswith("_mushroom") else "sampled templates"} for k,j in jobs.items()}}
args.report.write_text(json.dumps(report,indent=2)+"\n",encoding="utf8")
