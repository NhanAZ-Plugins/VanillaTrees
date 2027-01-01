"""Supplemental vine-aware diagnostics. Does not replace evaluate-structure.py."""
import argparse
import collections
import gzip
import json
import math
import runpy
import statistics
from pathlib import Path

BASE = runpy.run_path(str(Path(__file__).with_name("evaluate-structure.py")))
DIRECTIONS = {1: (0, 1), 2: (-1, 0), 4: (0, -1), 8: (1, 0)}


def turn_bits(bits, turn):
    result = 0
    for bit, (x, z) in DIRECTIONS.items():
        if not bits & bit:
            continue
        if turn & 4:
            x = -x
        for _ in range(turn & 3):
            x, z = -z, x
        result |= next(b for b, direction in DIRECTIONS.items() if direction == (x, z))
    return result


def orient(shape, turn, vines):
    out = set()
    for x, y, z, kind, axis in shape:
        if kind == "v" and not vines:
            continue
        if turn & 4:
            x = -x
        for _ in range(turn & 3):
            x, z = -z, x
        if kind == "l" and turn & 1 and axis in ("x", "z"):
            axis = "z" if axis == "x" else "x"
        if kind == "v":
            axis = str(turn_bits(int(axis), turn)) if axis.isdigit() else "_"
        out.add((x, y, z, kind, axis))
    return frozenset(out)


def distribution(shapes):
    counters = [collections.Counter(c[3] for c in s) for s in shapes]
    result = {}
    for kind in ("l", "f", "r", "m", "s", "v", "g"):
        values = sorted(c[kind] for c in counters)
        result[kind] = {"mean": round(statistics.mean(values), 2),
                        "sd": round(statistics.pstdev(values), 2),
                        "p05": values[math.floor((len(values) - 1) * .05)],
                        "p95": values[math.floor((len(values) - 1) * .95)]}
    return result


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds", type=Path)
    p.add_argument("plugin", type=Path, nargs="+", help="Actual plugin JSONL or gzip exports")
    p.add_argument("--report", type=Path, required=True)
    args = p.parse_args()
    native = collections.defaultdict(list)
    with gzip.open(args.bds, "rt", encoding="utf-8") as f:
        for row in map(json.loads, f):
            d = row["data"]
            if d["variant"] == ["mangrove", 1]:
                native[d["mode"]].append(list(BASE["decode"](d["shape"])))
    if not native or any(not any(c[3] == "v" for s in shapes for c in s) for shapes in native.values()):
        raise ValueError("BDS data must include captured vine states")
    report = {"method": "Supplemental full-block Jaccard with vine directions rotated; "
              "also reports the same metric with vines projected out and block-count distributions. "
              "Independent samples, nearest of all exported shapes over 8 symmetries.",
              "bds": {mode: {"samples": len(shapes), "counts": distribution(shapes)}
                      for mode, shapes in native.items()}, "plugins": {}}
    for index, path in enumerate(args.plugin):
        opener = gzip.open if path.suffix == ".gz" else open
        with opener(path, "rt", encoding="utf-8-sig") as f:
            shapes = [r["shape"] for r in map(json.loads, f) if r["variant"] == ["mangrove", 1]]
        if not shapes:
            raise ValueError(f"No mangrove shapes in {path}")
        entry = {"samples": len(shapes), "counts": distribution(shapes), "scores": {}}
        for vines in (False, True):
            candidates = list({orient(s, t, vines) for s in shapes for t in range(8)})
            entry["scores"]["with_vines" if vines else "without_vines"] = {
                mode: BASE["summarize"]([BASE["nearest"](orient(s, 0, vines), candidates) for s in samples])
                for mode, samples in native.items()}
        report["plugins"][f"{index}:{path.name}"] = entry
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
