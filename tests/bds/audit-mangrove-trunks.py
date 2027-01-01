"""Audit generated mangrove height and branch counts against BDS."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import statistics
import subprocess

from shape_codec import decode

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def summarize(rows):
    groups = defaultdict(list)
    for lift, height, branches in rows:
        groups["tall" if lift >= 5 else "regular"].append((lift, height, branches))
    result = {}
    for form, values in groups.items():
        heights = defaultdict(list)
        for lift, height, branches in values:
            heights[height].append(branches)
        result[form] = {
            "samples": len(values),
            "lifts": dict(sorted(Counter(v[0] for v in values).items())),
            "mean_height": round(statistics.mean(v[1] for v in values), 4),
            "mean_branch_logs": round(statistics.mean(v[2] for v in values), 4),
            "by_height": {h: {"samples": len(v), "mean_branch_logs": round(statistics.mean(v), 4)}
                          for h, v in sorted(heights.items())}}
    return result


def events(path):
    with gzip.open(path, 'rt', encoding='utf-8-sig') as stream:
        try:
            data=json.load(stream)
        except json.JSONDecodeError:
            data=None
    if isinstance(data,dict) and 'runs' in data:
        for run in data['runs']:
            yield from (e for e in run['events'] if e.get('status')=='tree')
    else:
        with gzip.open(path, 'rt', encoding='utf-8-sig') as stream:
            for line in stream:
                row=json.loads(line)
                yield row.get('data',row)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("bds", type=Path)
    parser.add_argument("output", type=Path)
    parser.add_argument("--samples", type=int, default=30000)
    args = parser.parse_args()
    native = {"natural": [], "meal": []}
    for data in events(args.bds):
        if data["variant"] != ["mangrove", 1]:
            continue
        wood = [(x, y, z) for x, y, z, k, a in decode(data["shape"]) if k == "l"]
        height = sum(x == 0 and z == 0 for x, y, z in wood)
        native[data["mode"]].append((min(y for x, y, z in wood), height, len(wood) - height))
    if not all(native.values()):
        raise ValueError("Missing BDS modes")
    with subprocess.Popen(["php", "tests/mangrove-trunk-samples.php", str(args.samples)],
                          cwd=ROOT, stdout=subprocess.PIPE, text=True, encoding="utf-8") as process:
        generated = [json.loads(line) for line in process.stdout]
        if process.wait() != 0 or len(generated) != args.samples:
            raise RuntimeError("PHP trunk sampling failed")
    report = {"method": "Compare central trunk height and off-center log counts, conditional on form. "
              "PHP samples use the production mangrove generator on flat ground with sequential seeds. "
              "This is a wood diagnostic and does not replace full-tree geometry scores.",
              "bds": {mode: summarize(rows) for mode, rows in native.items()},
              "generated": summarize([row for row in generated if row is not None]),
              "generated_failed": sum(row is None for row in generated)}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
