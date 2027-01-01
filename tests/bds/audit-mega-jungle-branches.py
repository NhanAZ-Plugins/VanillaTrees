"""Check the inferred radial branch rule against BDS and PHP mega jungle wood."""
import argparse
from collections import Counter, defaultdict
from functools import lru_cache
import gzip
import json
import math
from pathlib import Path
import statistics
import subprocess

from shape_codec import decode

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def branch_templates():
    # Enumerate distinct voxel paths reached by a horizontal angle.
    paths = set()
    for i in range(65536):
        angle = 2 * math.pi * i / 65536
        points = {(int(math.cos(angle)*d + 1.5), -3 + d//2, int(math.sin(angle)*d + 1.5))
                  for d in range(5)}
        paths.add(tuple(sorted((x, y, z) for x, y, z in points if x not in (0, 1) or z not in (0, 1))))
    return paths


def explain(wood, templates):
    height = max(y for x, y, z in wood) + 1
    outside = frozenset((x, y, z) for x, y, z in wood if x not in (0, 1) or z not in (0, 1))
    options = {}
    for level in range(int(height * .5) + 1, height - 1):
        options[level] = [path for template in templates
                          if (path := frozenset((x, y+level, z) for x, y, z in template)) <= outside]

    @lru_cache(None)
    def visit(level, covered):
        if level <= int(height * .5):
            return () if covered == outside else None
        for path in options.get(level, ()):
            if path <= covered:
                continue
            for gap in range(2, 6):
                rest = visit(level-gap, covered | path)
                if rest is not None:
                    return (level,) + rest
        return None

    for gap in range(2, 6):
        result = visit(height-gap, frozenset())
        if result is not None:
            return result
    return None


def summarize(rows, templates):
    heights, branches, by_height = Counter(), Counter(), defaultdict(list)
    supported = 0
    for wood in rows:
        height = max(y for x, y, z in wood) + 1
        outside = sum(x not in (0, 1) or z not in (0, 1) for x, y, z in wood)
        path = explain(wood, templates)
        heights[height] += 1
        if path is not None:
            supported += 1
            branches[len(path)] += 1
        by_height[height].append(outside)
    return {"samples": sum(heights.values()), "exact_wood_support": supported,
            "one_valid_branch_count": dict(sorted(branches.items())),
            "height_histogram": dict(sorted(heights.items())),
            "mean_off_core_logs_by_height": {h: round(statistics.mean(v), 4) for h, v in sorted(by_height.items())}}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("bds", type=Path, nargs="+")
    p.add_argument("--samples", type=int, default=4096)
    p.add_argument("--output", type=Path, required=True)
    args = p.parse_args()
    templates = branch_templates()
    results = {}
    for path in args.bds:
        rows = []
        with gzip.open(path, "rt", encoding="utf-8-sig") as stream:
            for row in map(json.loads, stream):
                d = row.get("data", row)
                if d["variant"] == ["jungle", 2]:
                    rows.append({(x, y, z) for x, y, z, k, a in decode(d["shape"]) if k == "l"})
        if not rows:
            raise ValueError(f"No mega jungle samples in {path}")
        results[path.parent.name] = summarize(rows, templates)
    with subprocess.Popen(["php", "tests/mega-jungle-trunk-samples.php", str(args.samples)],
                          cwd=ROOT, stdout=subprocess.PIPE, text=True, encoding="utf-8") as process:
        rows = [{tuple(c) for c in r["wood"]} for r in map(json.loads, process.stdout)]
        if process.wait() != 0 or len(rows) != args.samples:
            raise RuntimeError("PHP sampling failed")
    report = {"method": "Find a sequence of radial branch paths with lengths, slope and interval "
              "ranges matching the Bedrock feature configuration. Wood is checked in its original "
              "2x2 footprint. Overlapping branches can have more than one explanation. "
              "This conditional support check does not predict the random seed or canopy.",
              "angular_templates": len(templates), "bds": results, "generated": summarize(rows, templates)}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
