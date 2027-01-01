"""Infer branch parameter frequencies from the BDS training archive.

Only trunk and branch paths are used. The independent evaluation archives are
never read. The output contains parameter frequencies, without tree coordinates.
"""
import argparse
import collections
import gzip
import json
from pathlib import Path


def decode_wood(shape):
    wood = set()
    for token in shape.split("."):
        if not token or token[-2] != "l":
            continue
        n = int(token[:-2], 36)
        if token[-1] != "y":
            raise ValueError("Unexpected acacia log axis")
        wood.add((n % 37 - 18, n // 1369 - 8, n // 37 % 37 - 18))
    return wood


def infer(wood):
    height = max(y for _, y, _ in wood) + 1
    tips = sorted((p for p in wood if p[1] == height - 1),
                  key=lambda p: p[0] ** 2 + p[2] ** 2)
    main = tips[0]
    solutions = []
    for dx, dz in ((1, 0), (-1, 0), (0, 1), (0, -1)):
        for lean in range(1, min(4, height - 1) + 1):
            start = height - lean
            for steps in range(1, min(3, lean) + 1):
                if (dx * steps, height - 1, dz * steps) != main:
                    continue
                trunk = {(dx * min(steps, max(0, y - start + 1)), y,
                          dz * min(steps, max(0, y - start + 1))) for y in range(height)}
                if not trunk <= wood:
                    continue
                branch = sorted(wood - trunk, key=lambda p: p[1])
                offset = length = 0
                if branch:
                    length = len(branch)
                    x, y, z = branch[0]
                    origin_y = y - 1
                    offset = start - origin_y
                    if not (1 <= offset <= 3 and 1 <= length <= 3 and origin_y >= 0):
                        continue
                    origin_x, _, origin_z = next(p for p in trunk if p[1] == origin_y)
                    bx, bz = x - origin_x, z - origin_z
                    if abs(bx) + abs(bz) != 1 or bx * dx + bz * dz == 1:
                        continue
                    if any(p != (origin_x + bx * i, origin_y + i, origin_z + bz * i)
                           for i, p in enumerate(branch, 1)):
                        continue
                solutions.append(((lean, steps, min(start, 3)), (offset, length)))
    if len(solutions) != 1:
        raise ValueError(f"Expected one path decomposition, got {len(solutions)}")
    return solutions[0]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("output", type=Path)
    parser.add_argument("--training", type=Path, default=Path(__file__).with_name("saturation-samples.jsonl.gz"))
    args = parser.parse_args()
    counts = collections.defaultdict(collections.Counter)
    with gzip.open(args.training, "rt", encoding="utf-8") as f:
        for row in map(json.loads, f):
            if row["variant"] != ["acacia", 1]:
                continue
            group, branch = infer(decode_wood(row["shape"]))
            counts[group][branch] += 1
    if sum(sum(c.values()) for c in counts.values()) != 2508:
        raise ValueError("Unexpected training sample count")
    lines = ["<?php", "", "declare(strict_types=1);", "", "namespace VanillaTrees;", "",
             "/** Branch parameter counts inferred from 2,508 BDS training trees. */",
             "final class AcaciaBranchWeights{", "    public const PROFILES = ["]
    for group, counter in sorted(counts.items()):
        key = ":".join(map(str, group))
        entries = ", ".join(f"[{offset}, {length}, {count}]"
                            for (offset, length), count in sorted(counter.items()))
        lines.append(f"        '{key}' => [{entries}],")
    lines.extend(["    ];", "}", ""])
    args.output.write_text("\n".join(lines), encoding="utf-8")
    print(f"Wrote {len(counts)} parameter profiles to {args.output}")


if __name__ == "__main__":
    main()
