"""Summarize the unchanged historical gate and its finite-target bounds."""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("readback_score", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    score = json.loads(args.readback_score.read_text(encoding="utf-8-sig"))
    capacity = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8-sig"))
    variants = score["results"]
    bounds = capacity["results"]
    if len(variants) != 14 or set(variants) != set(bounds):
        raise ValueError("Expected the same 14 variants in both reports")
    lines = ["# Structure goal status", "",
             "The scores use the historical mean nearest geometry Jaccard metric, "
             "128 plugin readbacks and eight horizontal symmetries. The bound is on "
             "the equally weighted pooled score of all applicable BDS targets using "
             "one shared pool of 128 candidates. It is an upper bound, not a measured "
             "score or a population-level limit.", "",
             "| Variant | Natural | Bone meal | Pooled upper bound | 99% in all modes |",
             "| --- | ---: | ---: | ---: | --- |"]
    passed = ruled_out = 0
    for variant, result in sorted(variants.items()):
        modes = result["geometry"]
        bound = bounds[variant]
        if not bound["geometry_reproduced"]:
            raise ValueError(f"Unverified bound for {variant}")
        meets = all(mode["mean"] >= .99 for mode in modes.values())
        passed += meets
        ruled_out += bound["rules_out_99_percent"]
        def fmt(mode):
            return f"{100 * modes[mode]['mean']:.2f}%" if mode in modes else "—"
        lines.append(f"| {variant} | {fmt('natural')} | {fmt('meal')} | "
                     f"{100 * bound['pooled_similarity_upper_bound']:.4f}% | "
                     f"{'Yes' if meets else 'No'} |")
    if passed != score["variants_at_99_in_all_modes"]:
        raise ValueError("Inconsistent gate count")
    lines += ["", f"{passed}/14 variants meet the gate. The archived bound rules out "
              f"99% in all applicable modes for {ruled_out}/14 variants under the "
              "fixed shared-pool design. Other bounds do not prove feasibility.", ""]
    args.output.write_bytes("\n".join(lines).encode())


if __name__ == "__main__":
    main()
