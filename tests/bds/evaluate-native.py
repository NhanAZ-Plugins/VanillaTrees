"""Compare generated shapes with BDS cells excluded from model training."""
import argparse
import collections
import gzip
import json
import runpy
import statistics
from pathlib import Path
training = runpy.run_path(str(Path(__file__).with_name("train-native-model.py")))
decode, held_out, legacy_oak = training["decode"], training["held_out"], training["legacy_oak"]


def metrics(shape):
    wood = [p for p, (kind, _) in shape.items() if kind == "l"]
    leaf = [p for p, (kind, _) in shape.items() if kind in "fabcoy"]
    if not wood or not leaf:
        raise ValueError("Missing wood or leaves")
    return {
        "height": max(p[1] for p in wood) + 1,
        "wood": len(wood),
        "leaves": len(leaf),
        "canopy_x": max(p[0] for p in leaf) - min(p[0] for p in leaf) + 1,
        "canopy_z": max(p[2] for p in leaf) - min(p[2] for p in leaf) + 1,
        "canopy_depth": max(p[1] for p in leaf) - min(p[1] for p in leaf) + 1,
    }


def describe(rows):
    return {key: {"mean": round(statistics.mean(r[key] for r in rows), 2),
                  "sd": round(statistics.pstdev(r[key] for r in rows), 2)}
            for key in rows[0]}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("bds_archive", type=Path)
    ap.add_argument("generated_jsonl", type=Path)
    ap.add_argument("report", type=Path)
    ap.add_argument("--partial", action="store_true")
    ap.add_argument("--oak-archive", type=Path)
    args = ap.parse_args()
    native, generated = collections.defaultdict(list), collections.defaultdict(list)
    with gzip.open(args.bds_archive, "rt", encoding="utf-8") as f:
        for line in f:
            r = json.loads(line)
            if held_out(r):
                native[tuple(r["variant"])].append(metrics(decode(r["shape"])))
    if args.oak_archive:
        for r in legacy_oak(args.oak_archive):
            if held_out(r):
                native[tuple(r["variant"])].append(metrics(decode(r["shape"])))
    with args.generated_jsonl.open(encoding="utf-8-sig") as f:
        for line in f:
            r = json.loads(line)
            shape = {(x,y,z):(k,a) for x,y,z,k,a in r["shape"]}
            generated[tuple(r["variant"])].append(metrics(shape))
    if args.partial:
        native = {k: v for k, v in native.items() if k in generated}
    if native.keys() != generated.keys():
        raise SystemExit("BDS and generated variants differ")
    report = {}
    for key in sorted(native):
        report[f"{key[0]}:{key[1]}"] = {
            "heldout_samples": len(native[key]), "generated_samples": len(generated[key]),
            "bds": describe(native[key]), "generated": describe(generated[key])}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
