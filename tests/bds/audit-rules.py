"""Measure coverage of reusable wood/root edges and three-voxel junctions."""
import argparse
import collections
import functools
import gzip
import itertools
import json
import math
import runpy
from pathlib import Path

decode = runpy.run_path(str(Path(__file__).with_name("train-native-model.py")))["decode"]
OFFSETS = tuple((x,y,z) for x in (-1,0,1) for y in (-1,0,1)
                for z in (-1,0,1) if x or y or z)
WOOD = set("lrmdh")


def transform(x,y,z,label,turn):
    if turn & 4:
        x = -x
    for _ in range(turn & 3):
        x,z = -z,x
    if turn & 1 and label in ("lx", "lz"):
        label = "lz" if label == "lx" else "lx"
    return x,y,z,label


@functools.lru_cache(maxsize=200000)
def rule(center, neighbors):
    candidates = []
    for turn in range(8):
        c = transform(0,0,0,center,turn)[3]
        ns = tuple(sorted(transform(*n,turn) for n in neighbors))
        candidates.append((c,ns))
    return min(candidates)


@functools.lru_cache(maxsize=30000)
def local_rules(center, neighbors):
    edges = frozenset(rule(center,(n,)) for n in neighbors)
    forks = frozenset(rule(center,tuple(sorted(pair))) for pair in itertools.combinations(neighbors,2))
    return edges, forks


def tree_rules(shape):
    vox = {p: ("l"+axis if kind=="l" else kind) for p,(kind,axis) in decode(shape).items() if kind in WOOD}
    edges, forks = set(), set()
    for (x,y,z), center in vox.items():
        neighbors = tuple((dx,dy,dz,vox[x+dx,y+dy,z+dz]) for dx,dy,dz in OFFSETS
                          if (x+dx,y+dy,z+dz) in vox)
        e,f = local_rules(center,neighbors)
        edges.update(e)
        forks.update(f)
    return {"edges":edges, "junctions":forks}


def target(round_number, confidence, mass):
    return math.ceil(math.log((1-confidence)/(50*round_number*(round_number+1))) / math.log(1-mass))


def main():
    p = argparse.ArgumentParser()
    p.add_argument("archives", nargs="+", type=Path)
    p.add_argument("--report", type=Path, required=True)
    p.add_argument("--confidence", type=float, default=.95)
    p.add_argument("--mass", type=float, default=.01)
    p.add_argument("--rules-output", type=Path, help="Write observed rules as compressed JSON")
    p.add_argument("--expected-jobs", type=int, default=25)
    args = p.parse_args()
    states = {}
    for archive in args.archives:
      with gzip.open(archive,"rt",encoding="utf-8") as f:
        for line in f:
            r = json.loads(line)
            species,width = r["variant"]
            key = f"{species}:{width}:{r['mode']}"
            s = states.setdefault(key, {"n":0, "metrics":{name:{"seen":set(),"round":1,"window":0,
                "new":0,"status":"collecting"} for name in ("edges","junctions")}})
            if r["seq"] != s["n"] + 1:
                raise ValueError(f"Out-of-order sample {key}/{r['seq']}")
            s["n"] += 1
            for name, values in tree_rules(r["shape"]).items():
                m = s["metrics"][name]
                fresh = bool(values - m["seen"])
                m["seen"].update(values)
                if s["n"] <= 64 or m["status"] == "saturated":
                    continue
                m["window"] += 1
                m["new"] += int(fresh)
                if m["window"] >= target(m["round"],args.confidence,args.mass):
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
                "uniqueRules":len(m["seen"]),"windowTarget":target(m["round"],args.confidence,args.mass)}
    report = {"definition":"Directed wood/root edges and unordered pairs of adjacent wood/root neighbors at a center, modulo horizontal rotations and reflections. This measures local rules, not complete trees.",
        "confidenceFamilywise":args.confidence,"unseenTreeMass":args.mass,"discoverySamples":64,
        "jobs":jobs,"allSaturated":len(jobs)==args.expected_jobs and all(m["status"]=="saturated"
            for s in jobs.values() for m in s["metrics"].values())}
    args.report.write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")
    if args.rules_output:
        rules = {key:{name:sorted(m["seen"]) for name,m in s["metrics"].items()} for key,s in sorted(states.items())}
        args.rules_output.write_bytes(gzip.compress(json.dumps(rules,separators=(",",":")).encode(),mtime=0))
    print(json.dumps({"jobs":len(jobs),"samples":sum(s["n"] for s in jobs.values()),
        "saturatedEndpoints":sum(m["status"]=="saturated" for s in jobs.values() for m in s["metrics"].values()),
        "allSaturated":report["allSaturated"]}))


if __name__ == "__main__":
    main()
