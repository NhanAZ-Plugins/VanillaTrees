"""Compare two PHP generators in disjoint batches using the historical metric."""
import argparse
import gzip
import json
from pathlib import Path
import runpy
import statistics

from shape_codec import decode

HERE = Path(__file__).resolve().parent
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("variant", help="Species and width, for example jungle:2")
    p.add_argument("before", type=Path)
    p.add_argument("after", type=Path)
    p.add_argument("bds", type=Path, nargs="+")
    p.add_argument("--output", type=Path, required=True)
    args = p.parse_args()
    species, width = args.variant.split(":")
    width = int(width)
    metadata = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8-sig"))
    legacy = metadata["results"][args.variant]["historical_vine_projection"]
    def encode(shape):
        if legacy:
            shape = [(x, y, z, k, "_" if k == "v" else a) for x, y, z, k, a in shape]
        return D["encode"](shape, width, ids)
    ids, pools = {}, {}
    for name, path in (("before", args.before), ("after", args.after)):
        with path.open(encoding="utf-8-sig") as stream:
            rows = list(map(json.loads, stream))
        if not rows or len(rows) % 128 or [r["seed"] for r in rows] != list(range(len(rows))):
            raise ValueError("Expected sequential seeds in complete batches of 128")
        pools[name] = [encode(r["shape"]) for r in rows]
    if len(pools["before"]) != len(pools["after"]):
        raise ValueError("Unequal candidate counts")
    results = {}
    for path in args.bds:
        targets = {"natural": [], "meal": []}
        with gzip.open(path, "rt", encoding="utf-8-sig") as stream:
            for row in map(json.loads, stream):
                d = row["data"]
                if d["variant"] == [species, width]:
                    targets[d["mode"]].append(encode(list(decode(d["shape"]))))
        targets = {mode: rows for mode, rows in targets.items() if rows}
        if not targets or any(len(rows) != 128 for rows in targets.values()):
            raise ValueError("Expected 128 BDS targets per available mode")
        scores = {}
        for mode, rows in targets.items():
            batches = {name: [D["geometry_summary"](rows, pool[i:i+128])["mean"]
                              for i in range(0, len(pool), 128)] for name, pool in pools.items()}
            delta = [b-a for a, b in zip(batches["before"], batches["after"])]
            scores[mode] = {"before_mean": round(statistics.mean(batches["before"]), 5),
                            "after_mean": round(statistics.mean(batches["after"]), 5),
                            "delta_mean": round(statistics.mean(delta), 5),
                            "delta_sd": round(statistics.pstdev(delta), 5),
                            "improved_batches": sum(d > 0 for d in delta), "batches": batches}
        results[str(path.parent.name)] = scores
    report = {"method": "Direct PHP outputs in disjoint 128-tree batches, using the unchanged "
              "geometry metric. Batch variation is descriptive and does not replace world readback.",
              "variant": args.variant, "historical_vine_projection": legacy, "results": results}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
