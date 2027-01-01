"""Compare independent BDS runs using the same nearest-shape metric as the plugin audit."""
import argparse
import collections
import gzip
import json
import runpy
from pathlib import Path

ev = runpy.run_path(str(Path(__file__).with_name("evaluate-structure.py")))


def read_events(path):
    groups = collections.defaultdict(list)
    with gzip.open(path, "rt", encoding="utf8") as f:
        for row in map(json.loads, f):
            if row["group"] == "structures" and row["event"] == "TREE":
                d = row["data"]
                groups[(*d["variant"], d["mode"])].append(list(ev["decode"](d["shape"])))
    return groups


def main():
    p = argparse.ArgumentParser()
    p.add_argument("reference", type=Path, help="Independent BDS capture")
    p.add_argument("targets", type=Path, help="Second BDS capture")
    p.add_argument("report", type=Path)
    args = p.parse_args()
    reference, targets = read_events(args.reference), read_events(args.targets)
    if reference.keys() != targets.keys():
        raise SystemExit("BDS runs have different variant/mode groups")
    results = {}
    for key in sorted(targets):
        species, width, mode = key
        row = {"reference_samples": len(reference[key]), "target_samples": len(targets[key])}
        for metric in ("geometry", "wood"):
            candidates = list({ev["transform"](s, width, t, metric) for s in reference[key] for t in range(8)})
            values = [ev["nearest"](ev["transform"](s, width, 0, metric), candidates) for s in targets[key]]
            row[metric] = dict(ev["summarize"](values), at_least_99=sum(v >= .99 for v in values))
        results[f"{species}:{width}:{mode}"] = row
    report = {"method": "Two independent BDS captures compared with the same nearest Jaccard "
              "metric and eight symmetries used for plugin evaluation. This is an empirical "
              "reference, not a bound. Samples are not paired by seed or position.", "results": results}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf8")
    print(f"Wrote {len(results)} BDS reference groups to {args.report}")


if __name__ == "__main__":
    main()
