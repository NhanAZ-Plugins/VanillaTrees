"""Verify and extract a wood-only continuation against its original archive."""
import argparse
import gzip
import json
import re
import runpy
from pathlib import Path

audit=runpy.run_path(str(Path(__file__).with_name("audit-saturation.py")))
canonical,digest,js_hash=(audit[k] for k in ("canonical","digest","js_hash"))


def key(r):
    return ":".join(map(str,(*r["variant"],r["mode"])))


def main():
    p=argparse.ArgumentParser()
    p.add_argument("base",type=Path)
    p.add_argument("output",type=Path)
    p.add_argument("logs",nargs="+",type=Path)
    args=p.parse_args()
    rows=[]
    for path in args.logs:
        with path.open(encoding="utf-8-sig",errors="replace") as f:
            for line in f:
                m=re.search(r"NATIVESAT WOOD (\{.*\})",line)
                if m: rows.append(json.loads(m.group(1)))
    if not rows:
        raise SystemExit("No continuation samples")
    wanted={key(r) for r in rows}
    counts={k:0 for k in wanted}
    hashes={k:{} for k in wanted}
    def verify(r):
        k=key(r)
        if r["seq"] != counts[k]+1:
            raise ValueError(f"Out-of-order sample {k}/{r['seq']}")
        _,wood=canonical(r["shape"],r["variant"][1])
        h,exact=r["wood"],digest(wood)
        if js_hash(wood)!=h or (h in hashes[k] and hashes[k][h]!=exact):
            raise ValueError(f"Invalid or colliding hash {k}/{r['seq']}")
        hashes[k][h]=exact
        counts[k]+=1
    with gzip.open(args.base,"rt",encoding="utf-8") as f:
        for line in f:
            r=json.loads(line)
            if key(r) in wanted: verify(r)
    with gzip.GzipFile(filename="",mode="wb",fileobj=args.output.open("wb"),mtime=0) as out:
        for r in rows:
            verify(r)
            out.write((json.dumps(r,separators=(",",":"))+"\n").encode())
    print(json.dumps({"jobs":len(wanted),"continuationSamples":len(rows),"totalByJob":counts}))


if __name__=="__main__":
    main()
