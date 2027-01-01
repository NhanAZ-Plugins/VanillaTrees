"""Extract layered mega-spruce radius profiles from BDS training trees."""
import argparse
import collections
import gzip
import json
from pathlib import Path


def decode(shape):
    for token in shape.split("."):
        if token:
            n = int(token[:-2], 36)
            yield n % 37 - 18, n // 1369 - 8, n // 37 % 37 - 18, token[-2]


def reconstruct(wood, height, profile):
    return {(x, height - depth, z) for depth, radius in enumerate(profile) if height - depth >= 0
            for x in range(-radius, 2 + radius) for z in range(-radius, 2 + radius)
            if max(0, -x, x - 1) ** 2 + max(0, -z, z - 1) ** 2 <= radius ** 2} - wood


def main():
    p = argparse.ArgumentParser()
    p.add_argument("output", type=Path)
    p.add_argument("--training", type=Path, default=Path(__file__).with_name("saturation-samples.jsonl.gz"))
    args = p.parse_args()
    samples, profiles = [], collections.defaultdict(set)
    with gzip.open(args.training, "rt", encoding="utf-8") as f:
        for row in map(json.loads, f):
            if row["variant"] != ["spruce", 2] or row["mode"] != "natural":
                continue
            cells = list(decode(row["shape"]))
            wood = {(x, y, z) for x, y, z, k in cells if k == "l"}
            leaves = {(x, y, z) for x, y, z, k in cells if k == "f"}
            height = max(y for _, y, _ in wood) + 1
            expected = {(x, y, z) for x in (0, 1) for z in (0, 1) for y in range(height - 1)}
            expected.add((0, height - 1, 0))
            if wood != expected:
                raise ValueError("Unexpected mega-spruce trunk")
            bottom = min(y for _, y, _ in leaves)
            h = height - bottom
            if bottom > 0 and 13 <= h <= 17:
                radii = collections.defaultdict(int)
                for x, y, z in leaves:
                    radii[y] = max(radii[y], -x, -z, x - 1, z - 1)
                profile = tuple(radii[height - d] for d in range(h + 1))
                if reconstruct(wood, height, profile) != leaves:
                    raise ValueError("Unexpected crown geometry")
                profiles[h].add(profile)
            samples.append((wood, leaves, height))
    if set(profiles) != set(range(13, 18)) or any(len(v) != 2 for v in profiles.values()):
        raise ValueError("Expected two profiles for each canopy height")
    for wood, leaves, height in samples:
        if sum(reconstruct(wood, height, profile) == leaves
               for group in profiles.values() for profile in group) != 1:
            raise ValueError("Training tree does not have a unique profile")
        if not any(reconstruct(wood, height, sorted(group)[height & 1]) == leaves
                   for group in profiles.values()):
            raise ValueError("Training tree does not match the phase at base Y=100")
    lines = ["<?php", "", "declare(strict_types=1);", "", "namespace VanillaTrees;", "",
             "/** Layer radii inferred from 821 natural BDS mega-spruce trees. */",
             "final class SpruceCrownProfiles{", "    public const MEGA = ["]
    for h, group in sorted(profiles.items()):
        encoded = ["".join(map(str, profile)) for profile in sorted(group)]
        lines.append(f"        {h} => ['{encoded[0]}', '{encoded[1]}'],")
    lines.extend(["    ];", "}", ""])
    args.output.write_text("\n".join(lines), encoding="utf-8")
    print(f"Wrote {len(profiles)} canopy heights from {len(samples)} BDS trees")


if __name__ == "__main__":
    main()
