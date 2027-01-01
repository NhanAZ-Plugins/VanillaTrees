"""Audit the runtime shape selector over reproducibly sampled 32-bit seeds."""
import argparse
import collections
import json
import runpy
import statistics
import subprocess
from pathlib import Path

HERE = Path(__file__).resolve().parent
metrics = runpy.run_path(str(HERE / "measure-structure-distributions.py"))
VARIANTS = [("oak",1), ("spruce",1), ("spruce",2), ("birch",1), ("jungle",1),
            ("jungle",2), ("acacia",1), ("dark_oak",2), ("cherry",1),
            ("pale_oak",2), ("poplar",1), ("mangrove",1), ("azalea",1), ("flowering_azalea",1)]


def main():
    p = argparse.ArgumentParser()
    p.add_argument("reference_bds", type=Path)
    p.add_argument("target_bds", type=Path)
    p.add_argument("report", type=Path)
    p.add_argument("--count", type=int, default=2048)
    args = p.parse_args()
    if args.count < 1:
        p.error("count must be positive")
    reference, target = metrics["read_bds"](args.reference_bds), metrics["read_bds"](args.target_bds)
    results = {}
    for species, width in VARIANTS:
        command = ["php", str(HERE.parent / "sample-tree-shapes.php"), species, str(width), str(args.count)]
        generated = []
        with subprocess.Popen(command, stdout=subprocess.PIPE, text=True, encoding="utf8") as proc:
            for line in proc.stdout:
                row = json.loads(line)
                generated.append(metrics["describe"](row["shape"], width))
            if proc.wait() != 0 or len(generated) != args.count:
                raise RuntimeError(f"Shape generation failed for {species}:{width}")
        for mode in ("natural", "meal"):
            key = species,width,mode
            if key not in target:
                continue
            features = {}
            for feature in generated[0]:
                a, b, c = ([r[feature] for r in group] for group in (target[key], reference[key], generated))
                features[feature] = {"bds_mean": round(statistics.mean(a), 3),
                    "plugin_mean": round(statistics.mean(c), 3),
                    "bds_vs_bds_ks": round(metrics["ks"](a,b), 4),
                    "plugin_vs_bds_ks": round(metrics["ks"](a,c), 4)}
            results[f"{species}:{width}:{mode}"] = {"bds_samples": len(target[key]),
                "plugin_samples": len(generated), "features": features}
        print(f"Sampled {species}:{width}", flush=True)
    report = {"method": "Actual runtime shape selection, before world clipping, with uniformly "
              "sampled 32-bit seeds from a fixed test RNG. KS compares individual structural "
              "descriptors. BDS captures are independent. Descriptor agreement is not blockwise parity.",
              "results": results}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf8")


if __name__ == "__main__":
    main()
