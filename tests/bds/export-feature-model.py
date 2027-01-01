"""Export BDS feature samples and a deterministic reservoir of runtime templates."""
import argparse
import collections
import gzip
import hashlib
import json
import random
from pathlib import Path

KEYS = ("oak_vines", "spruce_vines", "jungle_vines", "dark_oak_vines", "fallen_oak",
        "fallen_spruce", "fallen_birch", "fallen_super_birch", "fallen_jungle", "fallen_poplar",
        "poplar_red", "poplar_orange", "poplar_yellow")
WORLD_KEYS = ("super_birch", "swamp_oak", "jungle_bush", "tall_mangrove")
BITS = {1: (0, 1), 2: (-1, 0), 4: (0, -1), 8: (1, 0)}
FACES = {(0, 1): "south", (-1, 0): "west", (0, -1): "north", (1, 0): "east"}


def samples(paths):
    expected = collections.Counter()
    for path in paths:
        opener = gzip.open if path.suffix == ".gz" else open
        with opener(path, "rt", encoding="utf-8", errors="replace") as stream:
            for line in stream:
                if path.suffix in (".gz", ".jsonl"):
                    item = json.loads(line)
                elif "NATIVESAT SAMPLE " in line:
                    item = json.loads(line.split("NATIVESAT SAMPLE ", 1)[1])
                else:
                    continue
                key = item["key"]
                expected[key] += 1
                if key not in KEYS or item["seq"] != expected[key]:
                    raise ValueError(f"Invalid sample sequence {key} {item['seq']}")
                yield item


def shape(blocks, key):
    logs = {(x, y, z) for x, y, z, name, _ in blocks if name.endswith("_log")}
    out = []
    for x, y, z, name, states in blocks:
        axis = "_"
        if name.endswith("_log"):
            kind, axis = "l", states["pillar_axis"]
        elif name == "vine":
            kind, axis = "v", str(states.get("vine_direction_bits", 0))
        elif name in ("mangrove_roots", "muddy_mangrove_roots", "moss_carpet", "mangrove_propagule"):
            kind = {"mangrove_roots": "r", "muddy_mangrove_roots": "m", "moss_carpet": "g",
                    "mangrove_propagule": "s"}[name]
        elif key == "jungle_bush" and name == "oak_leaves":
            kind = "O"
        elif name in ("red_poplar_leaves", "orange_poplar_leaves", "yellow_poplar_leaves"):
            kind = {"red": "c", "orange": "o", "yellow": "y"}[name.split("_")[0]]
        elif name.endswith("_leaves"):
            kind = "f"
        elif name in ("red_mushroom", "brown_mushroom"):
            kind = "R" if name == "red_mushroom" else "B"
        elif name == "shelf_mushroom":
            kind, axis = "S", states.get("minecraft:cardinal_direction", "south")
            if "minecraft:cardinal_direction" not in states:
                for (dx, dz), face in FACES.items():
                    if (x - dx, y, z - dz) in logs:
                        axis = face
                        break
            axis += ":" + str(states.get("growth", 0))
        else:
            raise ValueError(f"Unexpected block {name}")
        out.append([x, y, z, kind, axis])
    return out


def main():
    global KEYS
    p = argparse.ArgumentParser()
    p.add_argument("--archive", type=Path, required=True)
    p.add_argument("--model", type=Path, required=True)
    p.add_argument("--report", type=Path, required=True)
    p.add_argument("--templates", type=int, default=256)
    p.add_argument("--world", action="store_true", help="Export additional standing world features")
    p.add_argument("logs", type=Path, nargs="+")
    args = p.parse_args()
    if args.world:
        KEYS = WORLD_KEYS
    if args.templates < 1:
        raise ValueError("templates must be positive")
    pools = {k: [] for k in KEYS}
    counts = collections.Counter()
    heights = collections.Counter()
    unique = {k: set() for k in KEYS}
    rng = random.Random(20261231)
    with gzip.open(args.archive, "wt", encoding="utf-8", compresslevel=9) as out:
        for item in samples(args.logs):
            key, blocks = item["key"], item["blocks"]
            counts[key] += 1
            if args.world and key == "super_birch":
                heights[max(y for x, y, z, name, _ in blocks if name == "birch_log") + 1] += 1
            encoded = json.dumps(item, separators=(",", ":"), ensure_ascii=True)
            out.write(encoded + "\n")
            unique[key].add(hashlib.sha256(json.dumps(blocks, separators=(",", ":")).encode()).digest())
            template = shape(blocks, key)
            if len(pools[key]) < args.templates:
                pools[key].append(template)
            else:
                index = rng.randrange(counts[key])
                if index < args.templates:
                    pools[key][index] = template
    model = {"schema": 1, "templates": pools}
    if args.world:
        model["superBirchHeights"] = dict(sorted(heights.items()))
    with gzip.open(args.model, "wt", encoding="utf-8", compresslevel=9) as out:
        json.dump(model, out, separators=(",", ":"))
    report = {"samples": dict(counts), "uniqueOriented": {k: len(v) for k, v in unique.items()},
              "runtimeTemplates": {k: len(v) for k, v in pools.items()},
              "note": "BDS feature placement on flat ground. Shelf orientation is read when available and otherwise inferred from adjacent logs."}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
