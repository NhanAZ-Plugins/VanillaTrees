"""Compare procedural cherry wood with archived BDS wood and its distributions."""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path
import subprocess
import sys

from shape_codec import decode

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def signature(wood):
    # Cherry branches occupy a vertical plane. Normalize its direction and reflection.
    if all(z == 0 for x, y, z, axis in wood):
        points = [(x, y, axis) for x, y, z, axis in wood]
    elif all(x == 0 for x, y, z, axis in wood):
        points = [(z, y, "x" if axis == "z" else "z" if axis == "x" else axis)
                  for x, y, z, axis in wood]
    else:
        return None
    return min(tuple(sorted((sign * x, y, axis) for x, y, axis in points)) for sign in (-1, 1))


def descriptors(wood):
    return (max(y for x, y, z, a in wood) + 1, len(wood),
            sum(a != "y" for x, y, z, a in wood), max(abs(x) + abs(z) for x, y, z, a in wood))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path)
    parser.add_argument("--samples", type=int, default=30000)
    args = parser.parse_args()
    native, native_hist = Counter(), [Counter() for _ in range(4)]
    with gzip.open(HERE / "saturation-samples.jsonl.gz", "rt", encoding="utf-8-sig") as stream:
        for row in map(json.loads, stream):
            data = row.get("data", row)
            if data["variant"] != ["cherry", 1]:
                continue
            wood = [(x, y, z, a) for x, y, z, k, a in decode(data["shape"]) if k == "l"]
            native[signature(wood)] += 1
            for hist, value in zip(native_hist, descriptors(wood)):
                hist[value] += 1
    if not native or None in native:
        raise ValueError("Expected planar BDS cherry trunks")
    generated, generated_hist = Counter(), [Counter() for _ in range(4)]
    command = ["php", "tests/sample-tree-shapes.php", "cherry", "1", str(args.samples), "--sequential"]
    with subprocess.Popen(command, cwd=ROOT, stdout=subprocess.PIPE, text=True, encoding="utf-8") as process:
        for row in map(json.loads, process.stdout):
            wood = [(x, y, z, a) for x, y, z, k, a in row["shape"] if k == "l"]
            generated[signature(wood)] += 1
            for hist, value in zip(generated_hist, descriptors(wood)):
                hist[value] += 1
        if process.wait() != 0:
            raise RuntimeError("PHP generator failed")
    if sum(generated.values()) != args.samples or None in generated:
        raise ValueError("Invalid generated trunks")
    report = {
        "method": "Compare PHP-generated wood with all archived BDS cherry wood, allowing horizontal "
                  "reflection and rotation. Exact support is conditional on sample size and ignores leaves. "
                  "This diagnostic does not replace the geometry acceptance metric.",
        "generated_samples": args.samples, "bds_samples": sum(native.values()),
        "generated_distinct": len(generated), "bds_distinct": len(native),
        "bds_exact_wood_support": round(sum(n for shape, n in native.items() if shape in generated) /
                                        sum(native.values()), 6),
        "histograms": {name: {"bds": dict(sorted(a.items())), "generated": dict(sorted(b.items()))}
                       for name, a, b in zip(("height", "logs", "horizontal_logs", "reach"),
                                             native_hist, generated_hist)}
    }
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
