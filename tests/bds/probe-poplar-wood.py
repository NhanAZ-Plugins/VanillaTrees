"""Test a poplar wood grammar and its implied outer leaf radii.

By default only the development split of saturation-samples is read for analysis.
Use --trial with a separate BDS event archive or VTExport transactions. The
caller must freeze the hypothesis before collecting an independent trial.
"""
import argparse
from collections import Counter, defaultdict
import gzip
import hashlib
import json
from pathlib import Path
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
DEVELOPMENT = HERE / "saturation-samples.jsonl.gz"
HELD_OUT = runpy.run_path(str(HERE / "train-native-model.py"))["held_out"]
DIRECTIONS = ((1, 0), (0, 1), (-1, 0), (0, -1))


def check(cells, stats):
    stats["totals"]["analyzed"] += 1
    if len({(x, y, z) for x, y, z, _, _ in cells}) != len(cells):
        stats["unsupported"]["duplicate_coordinate"] += 1
        return
    logs = {(x, y, z, a) for x, y, z, k, a in cells if k == "l"}
    h = 1 + max((y for x, y, z, _ in logs if x == z == 0), default=-1)
    stem = {(0, y, 0, "y") for y in range(h)}
    if h not in range(7, 11) or not stem <= logs:
        stats["unsupported"]["stem_height_continuity_or_axis"] += 1
        return
    lower = {(dx, h - 5, dz, "x" if dx else "z") for dx, dz in DIRECTIONS}
    mask = "".join("1" if (dx, h - 5, dz, "x" if dx else "z") in logs else "0"
                   for dx, dz in DIRECTIONS)
    if not lower & logs:
        stats["unsupported"]["missing_lower_tier"] += 1
        return
    upper = logs - stem - lower
    offset = length = 0
    if upper:
        offset = max(y for _, y, _, _ in upper) - h
        length = max(abs(x) + abs(z) for x, _, z, _ in upper)
        if offset not in (-3, -2) or length not in (1, 2, 3) or upper != {
            (dx * d, h + offset, dz * d, "x" if dx else "z")
            for dx, dz in DIRECTIONS for d in range(1, length + 1)
        }:
            stats["unsupported"]["extra_logs_or_invalid_upper_tier"] += 1
            return
    stats["totals"]["wood_supported"] += 1
    stats["lower_masks"][mask] += 1
    stats["height_lower_count_upper_offset_length"][f"{h},{mask.count('1')},{offset},{length}"] += 1
    stats["upper_offset_length"][f"{offset},{length}"] += 1
    radii = {}
    for x, y, z, k, _ in cells:
        if k in "coyf":
            radii[y] = max(radii.get(y, 0), abs(x), abs(z))
    # With no upper logs, both crown lengths remain possible. Test support
    # only, without predicting the hidden choice from target leaves.
    for long in ((False, True) if not upper else (offset == -2,)):
        profile = [2, 3 + length, 4 + length] + ([4 + length] if long else [])
        profile += [3 + length, 2 + length, 1 + length]
        if radii == dict(enumerate(profile, h - 5)):
            stats["totals"]["envelope_supported"] += 1
            stats["length_and_envelope_layers"][f"{length},{len(profile)}"] += 1
            return
    stats["unsupported"]["leaf_envelope"] += 1


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("output", type=Path)
    p.add_argument("--trial", type=Path, help="Separate BDS events or VTExport JSONL, optionally gzipped")
    args = p.parse_args()
    source = args.trial or DEVELOPMENT
    if args.output.resolve() in (source.resolve(), DEVELOPMENT.resolve()):
        p.error("Choose an output separate from the captures")
    groups = defaultdict(lambda: defaultdict(Counter))
    failures = defaultdict(list)
    seen = set()
    opener = gzip.open if source.suffix == ".gz" else open
    with opener(source, "rt", encoding="utf-8-sig") as f:
        for event in map(json.loads, f):
            row = event.get("data", event)
            if row.get("variant") != ["poplar", 1]:
                continue
            if args.trial and (event.get("group"), event.get("event")) == ("structures", "TREE"):
                mode, identity = row["mode"], row["seq"]
            elif args.trial and "seed" in row and isinstance(row["shape"], list):
                mode, identity = "runtime", row["seed"]
            elif not args.trial:
                mode, identity = row["mode"], row["seq"]
            else:
                p.error("Trial must contain BDS structure events or VTExport transactions")
            if mode not in ("natural", "meal", "runtime") or (mode, identity) in seen:
                p.error(f"Unexpected or duplicate identity {mode} {identity}")
            seen.add((mode, identity))
            stats = groups[mode]
            if not args.trial and HELD_OUT(dict(row, source="saturation-full", cell=identity, batch=0)):
                stats["totals"]["excluded_holdout"] += 1
                continue
            cells = row["shape"] if mode == "runtime" else list(decode(row["shape"]))
            previous = stats["unsupported"].copy()
            check(cells, stats)
            if previous != stats["unsupported"] and len(failures[mode]) < 10:
                failures[mode].append({"seed" if mode == "runtime" else "seq": identity,
                                       "reason": next(iter(stats["unsupported"] - previous))})
    if not seen or ("runtime" in groups and len(groups) > 1):
        p.error("Expected poplar samples from a single source type")
    for stats in groups.values():
        stats["totals"]["unsupported"] = sum(stats["unsupported"].values())
    report = {
        "scope": "trial supplied by caller" if args.trial else "development, excluding saturation-full holdout",
        "source": source.name,
        "sha256": hashlib.sha256(source.read_bytes()).hexdigest(),
        "method": "Support of observed wood and outer leaf radii only. This does not test interior "
                  "foliage, predict random draws or measure independent geometry Jaccard.",
        "keys": "h counts center logs. Lower rays start at h-5 with mask order +X,+Z,-X,-Z. "
                "Upper offsets are relative to h. A zero offset and length mean no upper rays. "
                "Unsupported counts record the first failed check per tree.",
        "groups": groups,
        "first_ten_failures_per_group": failures,
    }
    args.output.write_text(json.dumps(report, indent=2, sort_keys=True) + "\n", encoding="utf-8")
    for mode, stats in sorted(groups.items()):
        print(mode, dict(stats["totals"]))


if __name__ == "__main__":
    main()
