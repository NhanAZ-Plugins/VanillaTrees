"""Check the mangrove canopy scatter rule conditional on observed BDS wood."""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import statistics

from shape_codec import decode


def crown_spots(wood):
    center = {y for x, y, z in wood if x == 0 and z == 0}
    if not center or len(center) != max(center) - min(center) + 1:
        raise ValueError("Non-contiguous central trunk")
    branches = defaultdict(set)
    for x, y, z in wood:
        if x == z == 0:
            continue
        if x and z:
            raise ValueError("Non-cardinal branch")
        distance = abs(x) + abs(z)
        branches[(x // abs(x) if x else 0, z // abs(z) if z else 0, y - distance)].add(distance)
    spots = [(0, max(center) + 1, 0)]
    for (dx, dz, base), distances in branches.items():
        length = max(distances)
        if distances != set(range(1, length + 1)) or base not in center:
            raise ValueError("Non-contiguous diagonal branch")
        spots.extend((dx*d, base+d, dz*d) for d in distances)
        spots.extend(((dx*length, base+length+1, dz*length),
                      (dx*length, base+length-1, dz*length)))
    return spots


def predicted(spots, blocked):
    # A difference of uniform draws produces the triangular offset distribution.
    offsets = [(dx, dy, dz, (3-abs(dx)) * (2-abs(dy)) * (3-abs(dz)) / 324)
               for dx in range(-2, 3) for dy in range(-1, 2) for dz in range(-2, 3)]
    absent = {}
    for cx, cy, cz in spots:
        for dx, dy, dz, chance in offsets:
            pos = cx+dx, cy+dy, cz+dz
            if pos not in blocked:
                absent[pos] = absent.get(pos, 1.0) * (1 - chance) ** 70
    return {pos: 1 - p for pos, p in absent.items()}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("bds", type=Path)
    p.add_argument("output", type=Path)
    args = p.parse_args()
    groups = defaultdict(list)
    with gzip.open(args.bds, "rt", encoding="utf-8-sig") as stream:
        for row in map(json.loads, stream):
            data = row.get("data", row)
            if data["variant"] != ["mangrove", 1]:
                continue
            cells = list(decode(data["shape"]))
            wood = {(x, y, z) for x, y, z, k, a in cells if k == "l"}
            leaves = {(x, y, z) for x, y, z, k, a in cells if k == "f"}
            blocked = {(x, y, z) for x, y, z, k, a in cells if k in "lrmg"}
            spots = crown_spots(wood)
            probabilities = predicted(spots, blocked)
            expected = sum(probabilities.values())
            outside = len(leaves - probabilities.keys())
            error = sum((int(pos in leaves) - chance) ** 2 for pos, chance in probabilities.items())
            form = "tall" if min(y for x, y, z in wood) >= 5 else "regular"
            groups[(data["mode"], form)].append((len(leaves), expected, outside, error, len(probabilities)))
    report = {"method": "Conditional on BDS wood and root blocks, reconstruct the trunk and branch "
              "crown positions. Compute exact per-voxel occupancy probabilities for 70 independent "
              "triangular scatter attempts per position. This is a canopy diagnostic, not the "
              "full-tree acceptance score.",
              "groups": {f"{mode}:{form}": {"samples": len(rows),
                  "observed_leaves": round(statistics.mean(r[0] for r in rows), 4),
                  "expected_leaves": round(statistics.mean(r[1] for r in rows), 4),
                  "leaves_outside_predicted_support": sum(r[2] for r in rows),
                  "mean_voxel_brier": round(sum(r[3] for r in rows) / sum(r[4] for r in rows), 6)}
                  for (mode, form), rows in sorted(groups.items())}}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
