"""Compare mega-spruce height and crown profile distributions."""
import argparse
import collections
import gzip
import json
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
TRAIN = runpy.run_path(str(HERE / "train-mega-spruce-profiles.py"))


def load_profiles(path):
    import re
    text = path.read_text(encoding="utf-8-sig")
    return {int(h): [tuple(map(int, s)) for s in re.findall(r"'(\d+)'", values)]
            for h, values in re.findall(r"(\d+)\s*=>\s*\[([^\]]+)\]", text)}


def classify(cells, profiles):
    wood = {(x, y, z) for x, y, z, k in cells if k == "l"}
    leaves = {(x, y, z) for x, y, z, k in cells if k == "f"}
    if not wood or not leaves:
        return None
    height = max(y for _, y, _ in wood) + 1
    tips = [(x, z) for x, y, z in wood if y == height - 1]
    if len(tips) != 1 or any(v not in (0, 1) for v in tips[0]):
        return None
    tx, tz = tips[0]
    turn = lambda p: (1 - p[0] if tx else p[0], p[1], 1 - p[2] if tz else p[2])
    wood, leaves = set(map(turn, wood)), set(map(turn, leaves))
    expected = {(x, y, z) for x in (0, 1) for z in (0, 1) for y in range(height - 1)}
    expected.add((0, height - 1, 0))
    if wood != expected:
        return None
    matches = [(h, i) for h, group in profiles.items() for i, profile in enumerate(group)
               if TRAIN["reconstruct"](wood, height, profile) == leaves]
    if len(matches) != 1:
        return None
    return {"height": str(height), "canopy_height": str(matches[0][0]),
            "profile": f"{matches[0][0]}:{matches[0][1]}"}


def summarize(rows, profiles):
    counts = collections.defaultdict(collections.Counter)
    invalid = 0
    for cells in rows:
        result = classify(cells, profiles)
        if result is None:
            invalid += 1
        else:
            for k, v in result.items():
                counts[k][v] += 1
    return {"samples": len(rows), "unclassified": invalid, "counts": dict(counts)}


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds", type=Path)
    p.add_argument("profiles", type=Path)
    p.add_argument("report", type=Path)
    p.add_argument("--plugin", type=Path, nargs="+", required=True)
    args = p.parse_args()
    profiles = load_profiles(args.profiles)
    if set(profiles) != set(range(13, 18)) or any(len(v) != 2 for v in profiles.values()):
        raise ValueError("Invalid crown profiles")
    native = collections.defaultdict(list)
    with gzip.open(args.bds, "rt", encoding="utf-8") as f:
        for row in map(json.loads, f):
            d = row["data"]
            if d["variant"] == ["spruce", 2]:
                native[d["mode"]].append(list(TRAIN["decode"](d["shape"])))
    if not native:
        raise ValueError("No BDS mega-spruce samples")
    report = {"method": "Height and unique crown-profile counts after aligning the highest trunk corner. "
              "Unclassifiable trees are counted explicitly. This supplements geometry Jaccard.",
              "bds": {mode: summarize(rows, profiles) for mode, rows in native.items()}, "plugins": {}}
    for i, path in enumerate(args.plugin):
        opener = gzip.open if path.suffix == ".gz" else open
        with opener(path, "rt", encoding="utf-8-sig") as f:
            rows = [[(x, y, z, k) for x, y, z, k, _ in r["shape"]]
                    for r in map(json.loads, f) if r["variant"] == ["spruce", 2]]
        if not rows:
            raise ValueError(f"No plugin samples in {path}")
        report["plugins"][f"{i}:{path.name}"] = summarize(rows, profiles)
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
