"""Compare acacia path parameter distributions without altering the geometry score."""
import argparse
import collections
import gzip
import json
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
GRAMMAR = runpy.run_path(str(HERE / "train-acacia-grammar.py"))


def parameters(wood):
    group, branch = GRAMMAR["infer"](wood)
    lean, steps, _ = group
    offset, length = branch
    return {"height": str(max(y for _, y, _ in wood) + 1),
            "lean": str(lean), "steps": str(steps), "branch_length": str(length),
            "branch_offset": str(offset), "lean_steps_branch_length": f"{lean}:{steps}:{length}"}


def summarize(woods):
    counts = collections.defaultdict(collections.Counter)
    invalid = 0
    for wood in woods:
        try:
            values = parameters(wood)
        except (ValueError, StopIteration):
            invalid += 1
            continue
        for key, value in values.items():
            counts[key][value] += 1
    return {"samples": len(woods), "unclassified": invalid, "counts": dict(counts)}


def variation(a, b):
    return round(sum(abs(a.get(k, 0) / sum(a.values()) - b.get(k, 0) / sum(b.values()))
                     for k in a.keys() | b.keys()) / 2, 4)


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds", type=Path)
    p.add_argument("report", type=Path)
    p.add_argument("--plugin", type=Path, nargs="+", required=True)
    args = p.parse_args()
    native = collections.defaultdict(list)
    with gzip.open(args.bds, "rt", encoding="utf-8") as f:
        for row in map(json.loads, f):
            d = row["data"]
            if d["variant"] == ["acacia", 1]:
                native[d["mode"]].append(GRAMMAR["decode_wood"](d["shape"]))
    if not native:
        raise ValueError("No BDS acacia samples")
    reference = {mode: summarize(woods) for mode, woods in native.items()}
    report = {"method": "Path parameters inferred independently from BDS and plugin blocks. "
              "Total variation is reported per distribution and is supplemental to geometry Jaccard.",
              "bds": reference, "plugins": {}}
    for i, path in enumerate(args.plugin):
        opener = gzip.open if path.suffix == ".gz" else open
        with opener(path, "rt", encoding="utf-8-sig") as f:
            woods = [{(x, y, z) for x, y, z, k, _ in r["shape"] if k == "l"}
                     for r in map(json.loads, f) if r["variant"] == ["acacia", 1]]
        if not woods:
            raise ValueError(f"No plugin acacia samples in {path}")
        result = summarize(woods)
        result["total_variation"] = {
            mode: {key: variation(ref["counts"][key], result["counts"][key])
                   for key in ref["counts"] if key in result["counts"]}
            for mode, ref in reference.items()}
        report["plugins"][f"{i}:{path.name}"] = result
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
