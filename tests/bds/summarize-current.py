"""Combine the latest verified per-variant reports without recomputing scores."""
import argparse
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
RUNS = HERE / "runs"
SOURCES = [
    ("2026-12-31-procedural/report.json", None),
    ("2026-12-31-acacia-grammar/report.json", {"acacia:1"}),
    ("2026-12-31-azalea-wood/report.json", {"azalea:1", "flowering_azalea:1"}),
    ("2026-12-31-mega-spruce/report.json", {"spruce:2"}),
    ("2026-12-31-roofed-oak/report.json", {"pale_oak:2"}),
    ("2026-12-31-roofed-oak-vines/report.json", {"dark_oak:2"}),
    ("2026-12-31-mangrove-vines/report.json", {"mangrove:1"}),
]


def main():
    p = argparse.ArgumentParser()
    p.add_argument("output", type=Path)
    args = p.parse_args()
    variants = {}
    for source, selected in SOURCES:
        report = json.loads((RUNS / source).read_text(encoding="utf-8-sig"))
        for key, result in report["results"].items():
            variant, mode = key.rsplit(":", 1)
            if selected is not None and variant not in selected:
                continue
            modes = variants.setdefault(variant, {})
            modes[mode] = {"geometry": result["geometry"], "bds_samples": result["bds_samples"],
                           "plugin_samples": result["plugin_samples"], "source": source}
    if len(variants) != 14 or sum(map(len, variants.values())) != 26:
        raise ValueError("Expected 14 variants and 26 growth-mode groups")
    for modes in variants.values():
        if any(mode["bds_samples"] != 128 or mode["plugin_samples"] != 128 for mode in modes.values()):
            raise ValueError("Unexpected sample counts")
    summary = {"metric": "Mean nearest geometry Jaccard, 128 BDS trees and 128 plugin shapes per mode, "
               "with eight horizontal symmetries. Independent samples do not establish seed parity.",
               "target": 0.99, "variants_meeting_target_in_all_modes": sum(
                   all(mode["geometry"]["mean"] >= 0.99 for mode in modes.values())
                   for modes in variants.values()), "variants": dict(sorted(variants.items()))}
    args.output.write_text(json.dumps(summary, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
