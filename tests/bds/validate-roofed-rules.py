"""Check roofed crown rules conditional on observed wood and vines.

This is a rule-development check, not the independent plugin similarity test.
Use --dark-vines only for captures that explicitly include dark oak vines.
"""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path


def decode(shape):
    for token in shape.split("."):
        n = int(token[:-2], 36)
        yield n % 37 - 18, n // 1369 - 8, n // 37 % 37 - 18, token[-2], token[-1]


def check(data, dark_vines):
    cells = list(decode(data["shape"]))
    wood = {(x, y, z) for x, y, z, k, _ in cells if k == "l"}
    leaves = {(x, y, z) for x, y, z, k, _ in cells if k in "fabcoy"}
    vines = {(x, y, z) for x, y, z, k, _ in cells if k == "v"}
    h = 0
    while all((x, h, z) in wood for x in (0, 1) for z in (0, 1)):
        h += 1
    assert 6 <= h <= 9
    columns = {}
    for x, y, z in wood:
        if x not in (0, 1) or z not in (0, 1):
            assert -1 <= x <= 2 and -1 <= z <= 2
            columns.setdefault((x, z), []).append(y)
    expected = set()
    for x in range(-2, 6):
        for z in range(-2, 6):
            dx, dz = max(0, 1 - x, x - 2), max(0, 1 - z, z - 2)
            if dx <= 2 and dz <= 2:
                expected.add((x, h - 2, z))
            if not (abs(x - 1) >= 3 and abs(z - 1) >= 3):
                expected.add((x, h - 1, z))
            if dx + dz <= 2:
                expected.add((x, h, z))
    if any(y == h + 1 for _, y, _ in leaves):
        expected.update((x, h + 1, z) for x in (1, 2) for z in (1, 2))
    for (x, z), ys in columns.items():
        assert sorted(ys) in [list(range(h - 1 - n, h - 1)) for n in (2, 3, 4)]
        cx, cy, cz = x + 1, h - 2, z + 1
        for dx in range(-2, 3):
            for dz in range(-2, 3):
                if not (abs(dx) == 2 and abs(dz) == 2):
                    expected.add((cx + dx, cy, cz + dz))
                if abs(dx) <= 1 and abs(dz) <= 1:
                    expected.add((cx + dx, cy + 1, cz + dz))
    if data["variant"][0] == "dark_oak" and not dark_vines:
        return None
    return h, len(columns), expected - wood - vines == leaves


def main():
    p = argparse.ArgumentParser()
    p.add_argument("captures", type=Path)
    p.add_argument("--dark-vines", action="store_true")
    args = p.parse_args()
    counts = Counter()
    with gzip.open(args.captures, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            data = row.get("data", row)
            if data.get("variant") not in (["dark_oak", 2], ["pale_oak", 2]):
                continue
            result = check(data, args.dark_vines)
            if result is None:
                continue
            height, branches, exact = result
            key = tuple(data["variant"]) + (data["mode"],)
            counts[key, "trees"] += 1
            counts[key, "exact"] += exact
            counts[key, "height", height] += 1
            counts[key, "branches", branches] += 1
    for key in sorted({k[0] for k in counts}):
        print(key, "exact crowns", counts[key, "exact"], "/", counts[key, "trees"])
    if not counts or any(counts[key, "exact"] != counts[key, "trees"] for key in {k[0] for k in counts}):
        raise SystemExit(1)


if __name__ == "__main__":
    main()
