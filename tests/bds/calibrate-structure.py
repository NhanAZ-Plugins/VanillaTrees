"""Calibrate nearest-shape scores against disjoint BDS samples of equal size."""
import argparse
import collections
import gzip
import json
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
ev = runpy.run_path(str(HERE / "evaluate-structure.py"))


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds_events", type=Path)
    p.add_argument("plugin_shapes", type=Path)
    p.add_argument("report", type=Path)
    args = p.parse_args()
    native, generated = collections.defaultdict(list), collections.defaultdict(list)
    with gzip.open(args.bds_events, "rt", encoding="utf8") as f:
        for r in map(json.loads, f):
            if r["group"] == "structures" and r["event"] == "TREE":
                d = r["data"]
                native[(*d["variant"], d["mode"])].append(list(ev["decode"](d["shape"])))
    with gzip.open(args.plugin_shapes, "rt", encoding="utf8") as f:
        for r in map(json.loads, f):
            generated[tuple(r["variant"])].append(r["shape"])
    results = {}
    for (species, width, mode), samples in sorted(native.items()):
        count = min(len(samples) // 2, len(generated[species, width]))
        if not count:
            continue
        result = {"candidates_each": count, "targets": count}
        for metric in ("geometry", "wood"):
            transform = ev["transform"]
            reference = list({transform(s, width, t, metric) for s in samples[:count] for t in range(8)})
            plugin = list({transform(s, width, t, metric) for s in generated[species, width][:count] for t in range(8)})
            targets = [transform(s, width, 0, metric) for s in samples[count:2*count]]
            result[metric] = {
                "bds_vs_bds": ev["summarize"]([ev["nearest"](s, reference) for s in targets]),
                "plugin_vs_bds": ev["summarize"]([ev["nearest"](s, plugin) for s in targets])}
        results[f"{species}:{width}:{mode}"] = result
    report = {"method": "First half of each BDS mode supplies reference candidates, second half "
              "supplies targets. Plugin and BDS use equal candidate counts and the same targets. "
              "Eight horizontal symmetries are allowed. BDS versus BDS is an empirical reference, "
              "not a theoretical upper bound. No samples are seed-paired.", "results": results}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf8")
    print(f"Wrote {len(results)} calibrated groups to {args.report}")


if __name__ == "__main__":
    main()
