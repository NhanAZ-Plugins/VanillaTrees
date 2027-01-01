"""Test the current mega jungle crown rule conditional on observed wood."""
import argparse
from collections import Counter, defaultdict
import gzip
import itertools
import json
from pathlib import Path

from shape_codec import decode


def inspect(cells):
    wood = {(x, y, z) for x, y, z, k, _ in cells if k == "l"}
    leaves = {(x, y, z) for x, y, z, k, _ in cells if k == "f"}
    height = 0
    while all((x, height, z) in wood for x in range(2) for z in range(2)):
        height += 1
    if height < 4:
        raise ValueError("Missing 2x2 trunk")
    main = set()
    for dy, radius in ((-1, 5), (0, 4), (1, 3)):
        for x in range(-radius, radius + 2):
            for z in range(-radius, radius + 2):
                dx, dz = max(0, -x, x - 1), max(0, -z, z - 1)
                if dx * dx + dz * dz <= radius * radius:
                    main.add((x, height + dy, z))
    main -= wood
    tips = []
    for cx, cy, cz in sorted(wood):
        if (cx in (0, 1) and cz in (0, 1)) or cy < 2:
            continue
        distance = (2 * cx - 1) ** 2 + (2 * cz - 1) ** 2
        if any((cx + dx, cy + dy, cz + dz) in wood and
               ((2 * (cx + dx) - 1) ** 2 + (2 * (cz + dz) - 1) ** 2 > distance or
                (dx == dz == 0 and dy == 1))
               for dx in range(-1, 2) for dz in range(-1, 2) for dy in range(2)):
            continue
        tips.append((cx, cy, cz))
    if len(tips) > 12:
        raise ValueError("Too many tips to enumerate")
    options = []
    for cx, cy, cz in tips:
        options.append([{(cx + dx, cy + 1 - layer, cz + dz)
                         for layer in range(depth)
                         for dx in range(-layer - 1, layer + 2)
                         for dz in range(-layer - 1, layer + 2)
                         if dx * dx + dz * dz <= (layer + 1) ** 2} - wood
                        for depth in (2, 3)])
    best, solutions = None, []
    for choices in itertools.product((0, 1), repeat=len(tips)):
        predicted = main.union(*(options[i][v] for i, v in enumerate(choices)))
        error = len(predicted ^ leaves)
        if best is None or error < best:
            best, solutions = error, [choices]
        elif error == best:
            solutions.append(choices)
    depths = [(cy - height, 2 + solutions[0][i])
              for i, (_, cy, _) in enumerate(tips)
              if all(s[i] == solutions[0][i] for s in solutions)]
    return best, len(main - leaves), len(tips), depths, len(solutions)


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("source", type=Path, help="BDS event archive or plugin readbacks")
    p.add_argument("output", type=Path)
    args = p.parse_args()
    opener = gzip.open if args.source.suffix == ".gz" else open
    groups = defaultdict(list)
    failures = defaultdict(list)
    with opener(args.source, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            d = row.get("data", row)
            if d.get("variant") != ["jungle", 2]:
                continue
            if isinstance(d["shape"], str):
                mode, cells = d["mode"], list(decode(d["shape"]))
                identity = d["seq"]
            else:
                mode, cells = "runtime", d["shape"]
                identity = d["seed"]
            result = inspect(cells)
            groups[mode].append(result)
            if result[0] and len(failures[mode]) < 10:
                failures[mode].append({"identity": identity, "different_leaf_blocks": result[0]})
    if not groups:
        p.error("No mega jungle samples")
    result = {"method": "Uses target wood and selects the best of depths 2 and 3 per tip. "
              "This measures conditional representability, not independently generated similarity.",
        "groups": {}, "first_failures": failures}
    for mode, rows in groups.items():
        result["groups"][mode] = {
            "trees": len(rows), "exact_crowns": sum(r[0] == 0 for r in rows),
            "error_histogram": dict(sorted(Counter(r[0] for r in rows).items())),
            "missing_main_blocks": sum(r[1] for r in rows),
            "tip_counts": dict(sorted(Counter(r[2] for r in rows).items())),
            "unambiguous_depths_by_tip_height": dict(sorted(Counter(
                f"{height},{depth}" for r in rows for height, depth in r[3]).items())),
            "ambiguous_trees": sum(r[4] > 1 for r in rows)}
    args.output.write_text(json.dumps(result, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
