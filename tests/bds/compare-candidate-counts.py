"""Explore candidate-pool size without changing the historical acceptance score."""
import argparse
import json
from pathlib import Path
import runpy
import subprocess

from shape_codec import decode

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("output", type=Path)
    p.add_argument("--sizes", type=int, nargs="+", default=[128, 512, 1024])
    p.add_argument("--variant", help="Optional species:width for a partial experiment")
    p.add_argument("--readback-score", type=Path, help="Verify the 128-pool summaries against a world readback score")
    args = p.parse_args()
    sizes = sorted(set(args.sizes))
    if not sizes or sizes[0] < 1:
        p.error("Pool sizes must be positive")
    if args.readback_score and 128 not in sizes:
        p.error("Readback verification requires a 128-candidate pool")
    readback = json.loads(args.readback_score.read_text(encoding="utf-8-sig"))["results"] if args.readback_score else None
    meta = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8"))["results"]
    if args.variant:
        if args.variant not in meta:
            p.error("Unknown variant")
        meta = {args.variant: meta[args.variant]}
    results = {}
    for variant, entry in meta.items():
        species, width = variant.split(":")
        width = int(width)
        command = ["php", "tests/sample-tree-shapes.php", species, str(width),
                   str(max(sizes)), "--sequential", "100"]
        ids = {}
        def encode(shape):
            if entry["historical_vine_projection"]:
                shape = [(x, y, z, k, "_" if k == "v" else a) for x, y, z, k, a in shape]
            return D["encode"](shape, width, ids)
        candidates = []
        with subprocess.Popen(command, cwd=ROOT, stdout=subprocess.PIPE,
                              text=True, encoding="utf-8") as proc:
            for line in proc.stdout:
                row = json.loads(line)
                if row["seed"] != len(candidates) or not row["shape"]:
                    raise ValueError(f"Invalid generated shape for {variant}")
                candidates.append(encode(row["shape"]))
            if proc.wait() or len(candidates) != max(sizes):
                raise RuntimeError(f"Generator failed for {variant}")
        modes = {}
        for mode, filename in entry["bds"].items():
            targets = []
            for event in D["archive"](HERE / filename):
                if (event["group"], event["event"]) != ("structures", "TREE"):
                    continue
                data = event["data"]
                if data["variant"] == [species, width] and data["mode"] == mode:
                    targets.append(encode(list(decode(data["shape"]))))
            if len(targets) != 128:
                raise ValueError(f"Unexpected targets for {variant}/{mode}")
            modes[mode] = {str(n): D["geometry_summary"](targets, candidates[:n]) for n in sizes}
            if readback is not None and modes[mode]["128"] != readback[variant]["geometry"][mode]:
                raise ValueError(f"128-pool summary differs from world readback for {variant}/{mode}")
        results[variant] = modes
        print(f"Scored {variant}", flush=True)
    report = {"method": "Supplemental pure PHP generator experiment at Y=100, sequential seeds "
              "starting at zero, nested candidate pools. Historical BDS targets and geometry "
              "transforms. No world placement or clipping. Changing pool size changes the "
              "experiment. Reused targets are not fresh validation.", "sizes": sizes,
              "world_readback_summaries_verified": readback is not None, "results": results}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
