"""Measure held-out novelty against a fixed discovery set of canonical hashes."""
import argparse
import collections
import gzip
import json
import math
import statistics
from pathlib import Path


def wilson(k,n,z):
    p=k/n
    d=1+z*z/n
    center=(p+z*z/(2*n))/d
    radius=z*math.sqrt(p*(1-p)/n+z*z/(4*n*n))/d
    return [round(max(0,center-radius),5),round(min(1,center+radius),5)]


def main():
    p=argparse.ArgumentParser()
    p.add_argument("archive",type=Path)
    p.add_argument("--report",required=True,type=Path)
    args=p.parse_args()
    groups=collections.defaultdict(list)
    with gzip.open(args.archive,"rt",encoding="utf-8") as f:
        for line in f:
            r=json.loads(line)
            groups[":".join(map(str,(*r["variant"],r["mode"])))].append(
                {name:r[name] for name in ("full","wood") if name in r})
    # Approximate simultaneous two-sided 95% Wilson intervals for 50 endpoints.
    z=statistics.NormalDist().inv_cdf(1-.05/(2*50))
    jobs={}
    for key,rows in sorted(groups.items()):
        job={}
        for name in ("full","wood"):
            values=[r[name] for r in rows if name in r]
            if len(values)<4:
                continue
            split=3*len(values)//4
            known=set(values[:split])
            held=values[split:]
            new=sum(v not in known for v in held)
            job[name]={"discovery":split,"heldOut":len(held),"outsideDiscovery":new,
                "fraction":round(new/len(held),5),"wilsonInterval":wilson(new,len(held),z)}
        jobs[key]=job
    report={"definition":"Last quarter compared with the fixed first three quarters. Intervals are approximate simultaneous 95% Wilson intervals over up to 50 endpoints; assumes independent stationary samples.",
            "jobs":jobs}
    args.report.write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")


if __name__=="__main__":
    main()
