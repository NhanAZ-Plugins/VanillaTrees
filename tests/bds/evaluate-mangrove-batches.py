"""Compare independent batches of old and new PHP mangrove shapes."""
import argparse
import gzip
import json
from pathlib import Path
import runpy
import statistics
import subprocess

from shape_codec import decode

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))


def batches(root, count, ids):
    command = ["php", "tests/sample-tree-shapes.php", "mangrove", "1", str(count), "--sequential"]
    with subprocess.Popen(command, cwd=root, stdout=subprocess.PIPE, text=True, encoding="utf-8") as process:
        batch = []
        for row in map(json.loads, process.stdout):
            batch.append(D["encode"](row["shape"], 1, ids))
            if len(batch) == 128:
                yield batch
                batch = []
        if process.wait() != 0 or batch:
            raise RuntimeError("PHP shape sampling failed")


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("before_root", type=Path, help="Extracted baseline revision")
    p.add_argument("bds", type=Path, nargs="+")
    p.add_argument("--batches", type=int, default=8)
    p.add_argument("--output", type=Path, required=True)
    args = p.parse_args()
    ids, targets = {}, {}
    for path in args.bds:
        modes = {"natural": [], "meal": []}
        with gzip.open(path, "rt", encoding="utf-8-sig") as stream:
            for row in map(json.loads, stream):
                d = row["data"]
                if d["variant"] == ["mangrove", 1]:
                    modes[d["mode"]].append(D["encode"](list(decode(d["shape"])), 1, ids))
        if any(len(v) != 128 for v in modes.values()):
            raise ValueError("Expected 128 targets per mode")
        targets[str(path.parent.name)] = modes
    results = {}
    for name, root in (("before", args.before_root), ("after", ROOT)):
        scores = {key: {mode: [] for mode in modes} for key, modes in targets.items()}
        n = 0
        for pool in batches(root, args.batches * 128, ids):
            n += 1
            for key, modes in targets.items():
                for mode, rows in modes.items():
                    scores[key][mode].append(D["geometry_summary"](rows, pool)["mean"])
        if n != args.batches:
            raise RuntimeError("Unexpected number of batches")
        results[name] = scores
    summary = {}
    for key, modes in targets.items():
        summary[key] = {}
        for mode in modes:
            before = results["before"][key][mode]
            after = results["after"][key][mode]
            delta = [b-a for a, b in zip(before, after)]
            summary[key][mode] = {"before_mean": round(statistics.mean(before), 5),
                                  "after_mean": round(statistics.mean(after), 5),
                                  "delta_mean": round(statistics.mean(delta), 5),
                                  "delta_sd": round(statistics.pstdev(delta), 5),
                                  "improved_batches": sum(d > 0 for d in delta),
                                  "before": before, "after": after}
    report = {"method": "Direct PHP outputs in disjoint 128-tree batches. Each batch uses "
              "sequential seeds starting at zero. Scores use the unchanged geometry metric. "
              "Batch variation is descriptive and does not replace world readback.", "results": summary}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
