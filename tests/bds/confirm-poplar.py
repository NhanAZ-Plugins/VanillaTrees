"""Compare poplar growth by crown radius and color."""
import argparse
import collections
import gzip
import json
from pathlib import Path
import statistics
import subprocess
import sys

ROOT=Path(__file__).resolve().parents[2]
sys.path.insert(0,str(Path(__file__).resolve().parent))
from shape_codec import decode


def describe(shape):
    leaves=[(x,y,z,k) for x,y,z,k,a in shape if k in "coy"]
    if not leaves:return None
    colors=collections.Counter(k for x,y,z,k in leaves)
    return {"radius":max(max(abs(x),abs(z)) for x,y,z,k in leaves),
            "color":colors.most_common(1)[0][0],"leaves":len(leaves),
            "height":max(y for x,y,z,k,a in shape if k=="l")+1}


def summarize(rows):
    return {"n":len(rows),"radius":dict(sorted(collections.Counter(r["radius"] for r in rows).items())),
            "color":dict(sorted(collections.Counter(r["color"] for r in rows).items())),
            "means":{k:round(statistics.mean(r[k] for r in rows),3) for k in ("leaves","height")},
            "by_radius":{str(rad):{"n":len(g),"leaves":round(statistics.mean(r["leaves"] for r in g),3)}
                         for rad in sorted({r["radius"] for r in rows})
                         if (g:=[r for r in rows if r["radius"]==rad])}}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("capture",type=Path);p.add_argument("report",type=Path)
    a=p.parse_args()
    with gzip.open(a.capture,"rt",encoding="utf-8-sig") as f:data=json.load(f)
    groups=collections.defaultdict(list);outcomes=collections.defaultdict(collections.Counter)
    for run in data["runs"]:
        for e in run["events"]:
            mode=e["mode"];outcomes[mode][e["status"]]+=1
            if e["status"]=="tree" and (r:=describe(list(decode(e["shape"])))):groups[mode].append(r)
    proc=subprocess.Popen(["php","tests/sapling-shapes.php","poplar","1","8192","poplar-confirmation-v16"],
                          cwd=ROOT,stdout=subprocess.PIPE,text=True,encoding="utf-8")
    plugin=[]
    for line in proc.stdout:
        if (s:=json.loads(line)["shape"]) and (r:=describe(s)):plugin.append(r)
    if proc.wait():raise RuntimeError("Plugin generator failed")
    report={"scope":"Independent successful growth samples. Radius is observed maximum leaf distance on either horizontal axis.",
            "plugin":summarize(plugin),"results":{mode:{"outcomes":dict(outcomes[mode]),"bds":summarize(rows)}
                                                    for mode,rows in sorted(groups.items())}}
    a.report.write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")


if __name__=="__main__":main()
