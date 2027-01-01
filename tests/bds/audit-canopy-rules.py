"""Audit local canopy edges and three-voxel junctions in full BDS samples."""
import argparse
import functools
import gzip
import itertools
import json
import math
import runpy
from pathlib import Path

rules = runpy.run_path(str(Path(__file__).with_name("audit-rules.py")))
decode, rule = rules["decode"], rules["rule"]
LEAF, WOOD = set("fabcoy"), set("lrmdh")
FACES = ((1,0,0),(-1,0,0),(0,1,0),(0,-1,0),(0,0,1),(0,0,-1))


@functools.lru_cache(maxsize=20000)
def local(center, neighbors):
    return (frozenset(rule(center,(n,)) for n in neighbors),
            frozenset(rule(center,tuple(sorted(p))) for p in itertools.combinations(neighbors,2)))


def tree_rules(shape):
    vox = {p:("l"+a if k=="l" else k) for p,(k,a) in decode(shape).items() if k in LEAF or k in WOOD}
    edges, junctions = set(), set()
    for (x,y,z), center in vox.items():
        if center not in LEAF:
            continue
        ns = tuple((dx,dy,dz,vox[x+dx,y+dy,z+dz]) for dx,dy,dz in FACES if (x+dx,y+dy,z+dz) in vox)
        e,j = local(center,ns)
        edges.update(e)
        junctions.update(j)
    return {"edges":edges,"junctions":junctions}


def main():
    p = argparse.ArgumentParser()
    p.add_argument("archives",nargs="+",type=Path)
    p.add_argument("--report",required=True,type=Path)
    p.add_argument("--rules-output",type=Path)
    p.add_argument("--expected-jobs",type=int,default=25)
    args = p.parse_args()
    states = {}
    for path in args.archives:
        with gzip.open(path,"rt",encoding="utf-8") as f:
            for line in f:
                r = json.loads(line)
                if "full" not in r:
                    continue
                species,width = r["variant"]
                key = f"{species}:{width}:{r['mode']}"
                s = states.setdefault(key,{"n":0,"metrics":{name:{"seen":set(),"round":1,"window":0,
                    "new":0,"status":"collecting"} for name in ("edges","junctions")}})
                if r["seq"] != s["n"] + 1:
                    raise ValueError(f"Out-of-order full sample {key}/{r['seq']}")
                s["n"] += 1
                for name, values in tree_rules(r["shape"]).items():
                    m = s["metrics"][name]
                    fresh = bool(values - m["seen"])
                    m["seen"].update(values)
                    if s["n"] <= 64 or m["status"] == "saturated":
                        continue
                    m["window"] += 1
                    m["new"] += int(fresh)
                    target = math.ceil(math.log(.05/(50*m["round"]*(m["round"]+1))) / math.log(.99))
                    if m["window"] >= target:
                        if not m["new"]:
                            m["status"] = "saturated"
                        else:
                            m["round"] += 1
                            m["window"] = m["new"] = 0
    jobs = {}
    for key,s in sorted(states.items()):
        jobs[key] = {"n":s["n"],"metrics":{}}
        for name,m in s["metrics"].items():
            jobs[key]["metrics"][name] = {**{k:v for k,v in m.items() if k!="seen"},
                "uniqueRules":len(m["seen"]), "windowTarget":math.ceil(math.log(.05/(50*m["round"]*(m["round"]+1))) / math.log(.99))}
    report = {"definition":"Leaf-centered face-adjacent edges and three-voxel junctions, modulo horizontal rotations and reflections. Local coverage does not imply whole-canopy saturation.",
        "confidenceFamilywise":.95,"unseenTreeMass":.01,"discoverySamples":64,"jobs":jobs,
        "allSaturated":len(jobs)==args.expected_jobs and all(m["status"]=="saturated" for s in jobs.values() for m in s["metrics"].values())}
    args.report.write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")
    if args.rules_output:
        observed = {key:{name:sorted(m["seen"]) for name,m in s["metrics"].items()} for key,s in sorted(states.items())}
        args.rules_output.write_bytes(gzip.compress(json.dumps(observed,separators=(",",":")).encode(),mtime=0))
    print(json.dumps({"jobs":len(jobs),"samples":sum(s["n"] for s in jobs.values()),
        "saturatedEndpoints":sum(m["status"]=="saturated" for s in jobs.values() for m in s["metrics"].values()),
        "allSaturated":report["allSaturated"]}))


if __name__ == "__main__":
    main()
