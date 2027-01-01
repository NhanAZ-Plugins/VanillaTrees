"""Score one variant from two world exports against the fixed historical metric."""
import argparse
import gzip
import json
from pathlib import Path
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("variant")
    p.add_argument("bds", type=Path)
    p.add_argument("before", type=Path)
    p.add_argument("after", type=Path)
    p.add_argument("output", type=Path)
    args = p.parse_args()
    species, width = args.variant.split(":")
    width = int(width)
    meta = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8-sig"))
    legacy = meta["results"][args.variant]["historical_vine_projection"]
    ids = {}
    def encode(shape):
        if legacy:
            shape = [(x, y, z, k, "_" if k == "v" else a) for x, y, z, k, a in shape]
        return D["encode"](shape, width, ids)
    targets = {"natural": [], "meal": []}
    with gzip.open(args.bds, "rt", encoding="utf-8-sig") as stream:
        for row in map(json.loads, stream):
            d = row["data"]
            if d["variant"] == [species, width]:
                targets[d["mode"]].append(encode(list(decode(d["shape"]))))
    targets = {mode: rows for mode, rows in targets.items() if rows}
    if not targets or any(len(rows) != 128 for rows in targets.values()):
        raise ValueError("Expected 128 targets per available mode")
    scores = {}
    for label, path in (("before", args.before), ("after", args.after)):
        opener = gzip.open if path.suffix == ".gz" else open
        with opener(path, "rt", encoding="utf-8-sig") as stream:
            rows = [r for r in map(json.loads, stream) if r["variant"] == [species, width]]
        if sorted(r["seed"] for r in rows) != list(range(128)):
            raise ValueError("Expected 128 actual world readbacks")
        candidates = [encode(r["shape"]) for r in rows]
        scores[label] = {mode: D["geometry_summary"](native, candidates) for mode, native in targets.items()}
    report = {"method": "Mean nearest geometry Jaccard, 128 world readbacks and eight horizontal "
              "symmetries, using the historical projection for this variant. The BDS targets "
              "are independent of the plugin seeds and positions.",
              "variant": args.variant, "historical_vine_projection": legacy, "scores": scores}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
