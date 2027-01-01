"""Post-hoc distribution checks on independent BDS growth captures.

These tests compare populations, not corresponding random seeds or trees.
"""
import argparse
import collections
import gzip
import hashlib
import importlib.util
import json
from pathlib import Path
import random
import statistics
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from shape_codec import decode

spec = importlib.util.spec_from_file_location("growth_comparison", Path(__file__).with_name("compare-growth-distributions.py"))
comparison = importlib.util.module_from_spec(spec)
spec.loader.exec_module(comparison)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("report", type=Path)
    parser.add_argument("captures", nargs="+", type=Path)
    parser.add_argument("--permutations", type=int, default=999)
    args = parser.parse_args()
    rng = random.Random(81837914)
    groups = collections.defaultdict(list)
    outcomes = collections.defaultdict(collections.Counter)
    for path in args.captures:
        with gzip.open(path, "rt", encoding="utf-8-sig") as file:
            data = json.load(file)
        for run in data["runs"]:
            for event in run["events"]:
                species, width = event["variant"]
                key = species, width, event["mode"]
                outcomes[key][event["status"]] += 1
                if event["status"] == "tree":
                    groups[key].append(comparison.features(list(decode(event["shape"])), width))
    results = {}
    for species, width in sorted({(s, w) for s, w, _ in groups}):
        modes = sorted(m for s, w, m in groups if (s, w) == (species, width))
        count = max(len(groups[species, width, mode]) for mode in modes)
        proc = subprocess.run(["php", "tests/sapling-shapes.php", species, str(width),
                               str(max(1024, count)), "growth-confirmation-v1"],
                              cwd=ROOT, capture_output=True, text=True, encoding="utf-8", check=True)
        candidate = [comparison.features(r["shape"], width)
                     for r in map(json.loads, proc.stdout.splitlines()) if r["shape"]]
        rng.shuffle(candidate)
        if len(candidate) < count:
            raise RuntimeError("Insufficient successful candidate trees")
        for mode in modes:
            key = species, width, mode
            native = groups[key][:]
            rng.shuffle(native)
            n = len(native)
            if n < 8:
                continue
            half = n // 2
            baseline = comparison.energy_test(native[:half], native[half:2*half], rng, args.permutations)
            test = comparison.energy_test(native, candidate[:n], rng, args.permutations)
            means = {k: {"bds": round(statistics.mean(r[k] for r in native), 4),
                         "plugin": round(statistics.mean(r[k] for r in candidate), 4)}
                     for k in native[0]}
            results[":".join(map(str, key))] = {
                "outcomes": dict(outcomes[key]), "n": n, "baseline": baseline,
                "comparison": test, "means": means}
        print("Confirmed", species, width, flush=True)
    # Benjamini-Hochberg adjustment across the reported comparison tests.
    ordered = sorted(results, key=lambda k: results[k]["comparison"]["permutation_p"])
    q = 1.0
    for rank in range(len(ordered), 0, -1):
        key = ordered[rank-1]
        q = min(q, results[key]["comparison"]["permutation_p"] * len(ordered) / rank)
        results[key]["comparison"]["bh_q"] = round(q, 5)
    report = {"scope": "Post-hoc population diagnostics on successful independent trees. "
                        "Non-significance does not establish equivalence or seed parity.",
              "permutations": args.permutations,
              "captures_sha256": {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in args.captures},
              "results": results}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
