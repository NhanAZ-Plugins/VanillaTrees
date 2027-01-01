"""Prepare legacy-compatible inputs for the unchanged structure evaluator."""
import argparse
import collections
import gzip
import json
from pathlib import Path


def events(path):
    with gzip.open(path, "rt", encoding="utf-8-sig") as f:
        yield from map(json.loads, f)


def key(row):
    d = row["data"]
    return (*d["variant"], d["mode"])


def legacy_event(row):
    # The original collector and runtime exporter recorded only the vine kind.
    # Keep raw directional captures separately for the vine-aware diagnostic.
    d = row["data"]
    d["shape"] = ".".join(t[:-1] + "_" if t and t[-2] == "v" else t for t in d["shape"].split("."))
    return row


def main():
    p = argparse.ArgumentParser()
    p.add_argument("baseline", type=Path)
    p.add_argument("clean_meal", type=Path)
    p.add_argument("mangrove_vines", type=Path)
    p.add_argument("runtime", type=Path)
    p.add_argument("output", type=Path)
    p.add_argument("--acacia", type=Path, help="Independent acacia natural and meal captures")
    args = p.parse_args()
    replacements = {}
    for path in (args.clean_meal, args.mangrove_vines, *([args.acacia] if args.acacia else [])):
        groups = collections.defaultdict(list)
        for row in events(path):
            groups[key(row)].append(row)
        if any(len(rows) != 128 for rows in groups.values()):
            raise ValueError(f"Incomplete replacement groups in {path}")
        replacements.update(groups)
    expected = {("spruce", 2, "meal"), ("jungle", 1, "meal"), ("jungle", 2, "meal"),
                ("mangrove", 1, "meal"), ("mangrove", 1, "natural")}
    if args.acacia:
        expected |= {("acacia", 1, "natural"), ("acacia", 1, "meal")}
    if set(replacements) != expected:
        raise ValueError("Unexpected replacement groups")
    args.output.mkdir(parents=True, exist_ok=True)
    seen = set()
    with gzip.open(args.output / "bds-events.jsonl.gz", "wt", encoding="utf-8", compresslevel=9) as out:
        for row in events(args.baseline):
            k = key(row)
            if k in replacements:
                if k not in seen:
                    for new in replacements[k]:
                        out.write(json.dumps(legacy_event(new), separators=(",", ":")) + "\n")
                    seen.add(k)
            else:
                out.write(json.dumps(legacy_event(row), separators=(",", ":")) + "\n")
    if seen != expected:
        raise ValueError("Baseline is missing replacement groups")
    opener = gzip.open if args.runtime.suffix == ".gz" else open
    with opener(args.runtime, "rt", encoding="utf-8-sig") as f, \
            gzip.open(args.output / "plugin-shapes.jsonl.gz", "wt", encoding="utf-8", compresslevel=9) as out:
        for row in map(json.loads, f):
            for cell in row["shape"]:
                if cell[3] == "v":
                    cell[4] = "_"
            out.write(json.dumps(row, separators=(",", ":")) + "\n")


if __name__ == "__main__":
    main()
