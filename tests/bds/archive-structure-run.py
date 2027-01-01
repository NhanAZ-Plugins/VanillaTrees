"""Archive complete Suite-managed BDS structure captures for evaluation."""
import argparse
import collections
import gzip
import json
from pathlib import Path

VARIANTS = [("oak",1), ("spruce",1), ("spruce",2), ("birch",1), ("jungle",1),
            ("jungle",2), ("acacia",1), ("dark_oak",2), ("cherry",1),
            ("pale_oak",2), ("poplar",1), ("mangrove",1), ("azalea",1), ("flowering_azalea",1)]


def main():
    p = argparse.ArgumentParser()
    p.add_argument("root", type=Path, help="Root passed to setup-saturation.ps1")
    p.add_argument("output", type=Path)
    p.add_argument("--shards", type=int, default=2)
    p.add_argument("--samples", type=int, default=128)
    selection = p.add_mutually_exclusive_group()
    selection.add_argument("--azalea-only", action="store_true", help="Archive only the two azalea variants")
    selection.add_argument("--only-variant", choices=sorted({s for s, _ in VARIANTS}),
                           help="Archive a run configured for this species only")
    selection.add_argument("--keys", nargs="+", help="Exact species:width:mode keys for a partial run")
    args = p.parse_args()
    rows, counts = [], collections.defaultdict(set)
    for i in range(args.shards):
        log = args.root / f"shard-{i}/instances/oaktest/logs/server.log"
        done = 0
        with log.open(encoding="utf-8-sig", errors="replace") as f:
            for line in f:
                if "NATIVESAT ERROR " in line:
                    raise SystemExit(f"BDS collector error in {log}")
                if "NATIVESAT DONE " in line:
                    done += 1
                if "NATIVESAT TREE " not in line:
                    continue
                data = json.loads(line.split("NATIVESAT TREE ", 1)[1])
                key = (*data["variant"], data["mode"])
                if data["seq"] in counts[key]:
                    raise SystemExit(f"Duplicate {key} sequence {data['seq']}")
                counts[key].add(data["seq"])
                rows.append({"group":"structures", "shard":f"shard-{i}", "event":"TREE", "data":data})
        if done != 1:
            raise SystemExit(f"Incomplete shard {i}")
    variants = ([(s, w) for s, w in VARIANTS if s == args.only_variant] if args.only_variant
                else VARIANTS[-2:] if args.azalea_only else VARIANTS)
    expected = {(*v, mode) for v in variants for mode in
                (("meal",) if v[0] in ("azalea", "flowering_azalea") else ("natural", "meal"))}
    if args.keys:
        expected = {(s, int(w), m) for s, w, m in (key.split(":") for key in args.keys)}
    if set(counts) != expected or any(s != set(range(1, args.samples + 1)) for s in counts.values()):
        raise SystemExit(f"Unexpected capture counts: {dict((k,len(v)) for k,v in counts.items())}")
    with gzip.open(args.output, "wt", encoding="utf8", compresslevel=9) as f:
        for row in rows:
            f.write(json.dumps(row, separators=(",", ":")) + "\n")
    print(f"Archived {len(rows)} BDS trees in {len(counts)} groups")


if __name__ == "__main__":
    main()
