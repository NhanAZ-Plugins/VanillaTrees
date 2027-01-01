"""Build a joint wood/foliage model from BDS samples, excluding the existing holdout."""
import argparse
import collections
import gzip
import hashlib
import json
import random
import runpy
from pathlib import Path

HERE = Path(__file__).resolve().parent
native = runpy.run_path(str(HERE / "train-native-model.py"))
WOOD = set("lrmdh")
DIGITS = "0123456789abcdefghijklmnopqrstuvwxyz"


def transform(cell, width, turn):
    x, y, z, kind, axis = cell
    if turn & 4:
        x = width - 1 - x
    for _ in range(turn & 3):
        x, z = width - 1 - z, x
    if turn & 1 and axis in ("x", "z"):
        axis = "z" if axis == "x" else "x"
    if kind == "v" and axis.isdigit():
        directions = {1: (0, 1), 2: (-1, 0), 4: (0, -1), 8: (1, 0)}
        bits = 0
        for bit, (dx, dz) in directions.items():
            if not int(axis) & bit:
                continue
            if turn & 4:
                dx = -dx
            for _ in range(turn & 3):
                dx, dz = -dz, dx
            bits |= next(b for b, direction in directions.items() if direction == (dx, dz))
        axis = str(bits)
    return x, y, z, kind, axis


def base36(n):
    out = ""
    while n:
        n, d = divmod(n, 36)
        out = DIGITS[d] + out
    return out or "0"


def encode(cells):
    tokens = []
    for x, y, z, kind, axis in sorted(cells):
        if not (-21 <= x <= 21 and -21 <= z <= 21 and -8 <= y <= 50):
            raise ValueError((x, y, z))
        n = ((y + 8) * 43 + z + 21) * 43 + x + 21
        tokens.append(base36(n) + kind + axis)
    return ".".join(tokens)


def main():
    p = argparse.ArgumentParser()
    p.add_argument("output", type=Path)
    p.add_argument("--limit", type=int, default=1024)
    p.add_argument("--exclude-legacy-dispenser", action="store_true",
                   help="Exclude legacy meal samples for trees whose leaves can reach the device")
    p.add_argument("--clean-meal", type=Path,
                   help="Independent training archive from the simulated-player collector")
    args = p.parse_args()
    groups = collections.defaultdict(list)
    for name in ("saturation-samples", "flowering-azalea-samples"):
        with gzip.open(HERE / (name + ".jsonl.gz"), "rt", encoding="utf-8") as f:
            for line in f:
                r = json.loads(line)
                species, width = r["variant"]
                if (args.exclude_legacy_dispenser or args.clean_meal) and r["mode"] == "meal" and \
                        (species, width) in {("spruce", 2), ("jungle", 1), ("jungle", 2), ("mangrove", 1)}:
                    continue
                record = dict(r, source="saturation-full", batch=0, cell=r["seq"])
                if native["held_out"](record):
                    continue
                groups[species, width].append(r)
    if args.clean_meal:
        allowed = {("spruce", 2), ("jungle", 1), ("jungle", 2), ("mangrove", 1)}
        seen = set()
        with gzip.open(args.clean_meal, "rt", encoding="utf-8") as f:
            for line in f:
                event = json.loads(line)
                r = event["data"]
                key = tuple(r["variant"])
                identity = (*key, r["seq"])
                if event["event"] != "TREE" or r["mode"] != "meal" or key not in allowed or identity in seen:
                    raise ValueError(f"Invalid clean training sample {identity}")
                seen.add(identity)
                groups[key].append(r)
        if {item[:2] for item in seen} != allowed:
            raise ValueError("Clean training archive does not cover all required variants")
    model = {"schema": 1, "variants": {}}
    for (species, width), rows in sorted(groups.items()):
        rng = random.Random(f"VanillaTrees:joint:1:{species}:{width}")
        selected = rng.sample(rows, min(args.limit, len(rows)))
        shapes, group_of, siblings, signatures = [], [], [], {}
        for row in selected:
            cells = [(x,y,z,k,a) for (x,y,z),(k,a) in native["decode"](row["shape"]).items()]
            # Canonicalize by wood and roots, keeping the foliage in the same frame.
            options = []
            for turn in range(8):
                signature = tuple(sorted(transform(c, width, turn) for c in cells if c[3] in WOOD))
                options.append(signature)
            turn = min(range(8), key=lambda t: options[t])
            signature = options[turn]
            group = signatures.get(signature)
            if group is None:
                group = len(siblings)
                signatures[signature] = group
                siblings.append([])
            index = len(shapes)
            siblings[group].append(index)
            group_of.append(group)
            canonical = [transform(c, width, turn) for c in cells]
            shapes.append(encode(canonical))
        model["variants"][f"{species}:{width}"] = {
            "samples": shapes, "groupOf": group_of, "groups": siblings
        }
        print(f"{species}:{width} samples={len(shapes)} wood_groups={len(siblings)}")
    raw = json.dumps(model, separators=(",", ":")).encode()
    args.output.write_bytes(gzip.compress(raw, mtime=0))
    print(f"Written {args.output.stat().st_size} bytes")


if __name__ == "__main__":
    main()
