"""Summarize BDS birch bee nests by nearby flower type and height."""
import argparse
import collections
import gzip
import json
import math
from pathlib import Path


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("capture",type=Path);p.add_argument("report",type=Path)
    a=p.parse_args()
    with gzip.open(a.capture,"rt",encoding="utf-8-sig") as f:data=json.load(f)
    groups=collections.defaultdict(list)
    for run in data["runs"]:
        for e in run["events"]:groups[e["mode"]].append(e)
    results={}
    for name,rows in sorted(groups.items()):
        trees=[r for r in rows if r["status"]=="tree"]
        n=len(trees);hits=sum(bool(r["nests"]) for r in trees)
        rate=hits/n if n else 0
        results[name]={"outcomes":dict(collections.Counter(r["status"] for r in rows)),
            "nests":hits,"trees":n,"rate":round(rate,5),
            "standard_error":round(math.sqrt(rate*(1-rate)/n),5) if n else None}
    a.report.write_text(json.dumps({"scope":"BDS player bone meal on birch saplings. "
        "A flower is placed two blocks away on both horizontal axes. "
        "Counts are observations, and zero hits do not prove impossibility.","results":results},
        indent=2)+"\n",encoding="utf-8")


if __name__=="__main__":main()
