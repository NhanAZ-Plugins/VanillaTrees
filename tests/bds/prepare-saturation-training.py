"""Select a reproducible, bounded full-shape training set per variant and mode."""
import argparse
import collections
import gzip
import hashlib
import heapq
import json
from pathlib import Path


def main():
    p=argparse.ArgumentParser()
    p.add_argument("archive",type=Path)
    p.add_argument("output",type=Path)
    p.add_argument("--per-job",type=int,default=128)
    p.add_argument("--wood-only",action="store_true",help="Select only wood-only continuation samples")
    p.add_argument("--extra",type=Path,action="append",default=[],help="Additional continuation archives")
    args=p.parse_args()
    if args.per_job < 1:
        p.error("--per-job must be positive")
    groups=collections.defaultdict(list)
    for archive in [args.archive,*args.extra]:
      with gzip.open(archive,"rt",encoding="utf-8") as f:
        for line in f:
            r=json.loads(line)
            if ("full" not in r) != args.wood_only:
                continue
            key=(*r["variant"],r["mode"])
            priority=int.from_bytes(hashlib.sha256(("reservoir:"+":".join(map(str,(*key,r["seq"])))).encode()).digest(),"big")
            pool=groups[key]
            entry=(-priority,r["seq"],r)
            if len(pool)<args.per_job:
                heapq.heappush(pool,entry)
            elif entry[0]>pool[0][0]:
                heapq.heapreplace(pool,entry)
    with gzip.GzipFile(filename="",mode="wb",fileobj=args.output.open("wb"),mtime=0) as f:
        for key,pool in sorted(groups.items()):
            for _,_,r in sorted(pool,key=lambda item:item[1]):
                logs=sum(token[-2]=="l" for token in r["shape"].split(".") if token)
                record={"variant":r["variant"],"mode":r["mode"],"source":"saturation-wood" if args.wood_only else "saturation-full",
                    "batch":0,"cell":r["seq"],"shape":r["shape"],"logs":logs,"boundary":False}
                f.write((json.dumps(record,separators=(",",":"))+"\n").encode())
    print(json.dumps({"jobs":len(groups),"samples":sum(map(len,groups.values()))}))


if __name__=="__main__":
    main()
