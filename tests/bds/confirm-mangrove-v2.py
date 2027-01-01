"""Check mangrove growth by root lift using independent BDS samples."""
import argparse
import collections
import gzip
import json
import math
from pathlib import Path
import statistics
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from shape_codec import decode


def describe(shape):
    center = [y for x,y,z,k,_ in shape if k=="l" and x==z==0]
    if not center:
        return None
    return {"lift": min(center), "center_height": max(center)-min(center)+1,
            "wood": sum(k=="l" for x,y,z,k,a in shape),
            "leaves": sum(k=="f" for x,y,z,k,a in shape),
            "roots": sum(k in "rm" for x,y,z,k,a in shape),
            "vines": sum(k=="v" for x,y,z,k,a in shape)}


def compare(a,b):
    x,y=statistics.mean(a),statistics.mean(b)
    se=math.sqrt(statistics.variance(a)/len(a)+statistics.variance(b)/len(b)) if min(len(a),len(b))>1 else 0
    return {"bds":round(x,3),"plugin":round(y,3),"difference_se":round((y-x)/se,3) if se else None}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("capture",type=Path);p.add_argument("report",type=Path)
    a=p.parse_args()
    with gzip.open(a.capture,"rt",encoding="utf-8-sig") as f:data=json.load(f)
    groups=collections.defaultdict(list);outcomes=collections.defaultdict(collections.Counter)
    for run in data["runs"]:
        for e in run["events"]:
            mode=e["mode"];outcomes[mode][e["status"]]+=1
            if e["status"]=="tree":
                row=describe(list(decode(e["shape"])))
                if row:groups[mode].append(row)
    proc=subprocess.Popen(["php","tests/sapling-shapes.php","mangrove","1","8192","mangrove-confirmation-v15"],
                          cwd=ROOT,stdout=subprocess.PIPE,text=True,encoding="utf-8")
    plugin=[]
    for line in proc.stdout:
        shape=json.loads(line)["shape"]
        if shape and (row:=describe(shape)):plugin.append(row)
    if proc.wait():raise RuntimeError("Plugin generator failed")
    if not plugin:raise RuntimeError("No plugin samples")
    def summary(rows):
        lifts=collections.Counter(r["lift"] for r in rows)
        return {"n":len(rows),"lifts":dict(sorted(lifts.items())),
                "means":{k:round(statistics.mean(r[k] for r in rows),3) for k in rows[0] if k!="lift"}}
    result={}
    for mode,rows in sorted(groups.items()):
        conditional={}
        for lift in sorted({r["lift"] for r in rows+plugin}):
            b=[r for r in rows if r["lift"]==lift];c=[r for r in plugin if r["lift"]==lift]
            if min(len(b),len(c))<2:continue
            conditional[str(lift)]={"bds_n":len(b),"plugin_n":len(c),
                "metrics":{k:compare([r[k] for r in b],[r[k] for r in c]) for k in b[0] if k!="lift"}}
        result[mode]={"outcomes":dict(outcomes[mode]),"bds":summary(rows),"plugin":summary(plugin),
                      "conditional":conditional}
    a.report.write_text(json.dumps({"scope":"Independent successful growth samples, conditional on first center log height. "
        "Standard errors are descriptive and do not account for multiple comparisons.","results":result},indent=2)+"\n",encoding="utf-8")


if __name__=="__main__":main()
