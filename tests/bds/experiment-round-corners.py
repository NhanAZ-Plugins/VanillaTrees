"""Compare round-crown corner masks in BDS and the actual generator."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
HELD = runpy.run_path(str(HERE / "train-native-model.py"))["held_out"]


def masks(shape):
    wood = {(x, y, z) for x, y, z, k, _ in shape if k == "l"}
    if not wood or any(x or z or y < 0 for x, y, z in wood):
        return None
    height = max(y for x, y, z in wood) + 1
    if len(wood) != height:
        return None
    leaves = {(x, y, z) for x, y, z, k, _ in shape if k in "fabcoy"}
    return tuple(sum(1 << i for i, (x, z) in enumerate(((-r, -r), (-r, r), (r, -r), (r, r)))
                     if (x, height + dy, z) in leaves)
                 for dy, r in ((-3, 2), (-2, 2), (-1, 1)))


def canonical(row):
    corners = ((-1, -1), (-1, 1), (1, -1), (1, 1))
    choices = []
    for swap in (False, True):
        for sx in (-1, 1):
            for sz in (-1, 1):
                perm = []
                for x, z in corners:
                    if swap:
                        x, z = z, x
                    perm.append(corners.index((sx*x, sz*z)))
                choices.append(tuple(sum(1 << perm[i] for i in range(4) if m & (1 << i)) for m in row))
    return min(choices)


def summary(rows):
    return {"samples": len(rows), "distinct_orbits": len(Counter(map(canonical, rows))),
            "corner_counts": [dict(sorted(Counter(row[i].bit_count() for row in rows).items()))
                              for i in range(3)],
            "same_corner_adjacent_layers": [round(sum((r[i] & r[i+1]).bit_count() for r in rows) / len(rows), 4)
                                            for i in range(2)],
            "joint_corner_counts": dict(sorted(Counter(",".join(str(m.bit_count()) for m in r)
                                                         for r in rows).items()))}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("species", choices=["birch", "oak", "jungle"])
    p.add_argument("runtime", type=Path, help="Actual generator JSONL, one species")
    p.add_argument("output", type=Path)
    args = p.parse_args()
    groups = defaultdict(list)
    with gzip.open(HERE / "saturation-samples.jsonl.gz", "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            d = row.get("data", row)
            if d["variant"] != [args.species, 1]:
                continue
            mask = masks(list(decode(d["shape"])))
            if mask is not None:
                split = "heldout" if HELD(dict(d, source="saturation-full", cell=d["seq"], batch=0)) else "development"
                groups[split].append(mask)
    with args.runtime.open(encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            if row.get("variant", [args.species, 1]) != [args.species, 1]:
                raise ValueError("Unexpected runtime variant")
            mask = masks(row["shape"])
            if mask is not None:
                groups["runtime"].append(mask)
    if set(groups) != {"development", "heldout", "runtime"}:
        raise ValueError("Missing straight-trunk samples")
    report = {"method": "Corner occupancy for the three round-crown layers relative to trunk height. "
              "Counts retain layer alignment. Straight trunks only. This is a supplementary diagnostic.",
              "species": args.species, "groups": {k: summary(v) for k, v in groups.items()}}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
