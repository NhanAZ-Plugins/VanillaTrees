"""Learn reusable trunk, branch and foliage distributions from NATIVETRAIN logs."""
import argparse
import collections
import gzip
import hashlib
import heapq
import json
import math
import random
import re
from functools import lru_cache
from pathlib import Path
from shape_codec import decode as decode_capture

NEIGHBORS = [(x, y, z) for x in (-1, 0, 1) for y in (-1, 0, 1)
             for z in (-1, 0, 1) if x or y or z]
KINDS = set("lfabc oyrmdhvpgs".replace(" ", ""))


@lru_cache(maxsize=None)
def heldout_cells(species, width, mode, batch):
    rng = random.Random(f"vanillatrees:{species}:{width}:{mode}:{batch}")
    return frozenset(rng.sample(range(16), 4))


def held_out(record):
    if record.get("source") in ("saturation-full", "saturation-wood"):
        species, width = record["variant"]
        key = f"vanillatrees:{record['source']}:{species}:{width}:{record['mode']}:{record['cell']}"
        return int.from_bytes(hashlib.sha256(key.encode()).digest()[:4], "big") % 4 == 0
    if record.get("source") == "oak-structure":
        rng = random.Random(f"vanillatrees:oak-structure:{record['mode']}:{record['batch']}")
        return record["cell"] in rng.sample(range(25), 5)
    species, width = record["variant"]
    return record["cell"] in heldout_cells(species, width, record["mode"], record["batch"])


def legacy_oak(path):
    """Convert the separate, previously measured 21x24x21 BDS oak dataset."""
    indices = collections.Counter()
    with gzip.open(path, "rt", encoding="utf-8") as f:
        for line in f:
            r = json.loads(line)
            if r["boundary"]:
                continue
            tokens, logs = [], 0
            for token in r["voxels"].split("."):
                n, kind = int(token[:-1], 36), token[-1]
                x, z, y = n % 21 - 10, (n // 21) % 21 - 10, n // 441
                if kind in "xyz":
                    kind, axis = "l", kind
                    logs += 1
                elif kind == "l":
                    kind, axis = "f", "_"
                else:
                    raise ValueError("Unexpected oak voxel")
                index = ((y + 8) * 37 + z + 18) * 37 + x + 18
                digits = "0123456789abcdefghijklmnopqrstuvwxyz"
                encoded = ""
                while index:
                    index, digit = divmod(index, 36)
                    encoded = digits[digit] + encoded
                tokens.append((encoded or "0") + kind + axis)
            mode = "meal" if r["mode"] == "dispenser" else "natural"
            key = mode, r["batch"]
            cell = indices[key]
            indices[key] += 1
            yield {"variant": ["oak", 1], "mode": mode, "batch": r["batch"], "cell": cell,
                   "source": "oak-structure", "shape": ".".join(tokens), "logs": logs, "boundary": False}


def decode(shape):
    result = {}
    for x, y, z, kind, axis in decode_capture(shape):
        if kind not in KINDS or (kind == "l" and axis not in "xyz"):
            raise ValueError(f"Invalid block kind or axis {kind}:{axis} at {x}:{y}:{z}")
        result[x, y, z] = (kind, axis)
    return result


def step_cost(a, b):
    dx, dy, dz = (b[i] - a[i] for i in range(3))
    return 10 + 4 * (abs(dx) + abs(dz)) + 2 * max(0, -dy)


def shortest(wood, sources):
    distance, parent = {}, {}
    queue = []
    for p in sources:
        distance[p] = 0
        heapq.heappush(queue, (0, p))
    while queue:
        cost, p = heapq.heappop(queue)
        if cost != distance[p]:
            continue
        for d in NEIGHBORS:
            q = tuple(p[i] + d[i] for i in range(3))
            if q not in wood:
                continue
            c = cost + step_cost(p, q)
            if c < distance.get(q, math.inf):
                distance[q], parent[q] = c, p
                heapq.heappush(queue, (c, q))
    return distance, parent


def band(y, height):
    return min(4, max(0, int(5 * max(0, y) / max(1, height - 1))))


def center_at(wood, y):
    nearest = min(abs(p[1] - y) for p in wood)
    level = [p for p in wood if abs(p[1] - y) == nearest]
    return (math.floor(sum(p[0] for p in level) / len(level) + 0.5),
            math.floor(sum(p[2] for p in level) / len(level) + 0.5))


def analyze(voxels, width):
    wood = {p: axis for p, (kind, axis) in voxels.items() if kind == "l"}
    if not wood:
        raise ValueError("No wood")
    root = min(wood, key=lambda p: (abs(p[1]) * 4 + abs(p[0]) + abs(p[2]), p))
    dist, parent = shortest(wood, [root])
    tip = max(dist, key=lambda p: (p[1], -dist[p]))
    trunk = {root}
    p = tip
    while p != root:
        trunk.add(p)
        p = parent[p]
    if width == 2:
        # Preserve the observed square stem wherever it occurs.
        for y in range(0, tip[1] + 1):
            square = {(x, y, z) for x in range(2) for z in range(2)}
            if square <= wood.keys():
                trunk.update(square)
    distance, branch_parent = shortest(wood, trunk)
    children = collections.Counter(branch_parent.values())
    tips = [p for p in distance if p not in trunk and not children[p]]
    height = max(p[1] for p in wood) + 1
    branches = []
    for tip in tips:
        path, p = [], tip
        while p not in trunk:
            path.append(p)
            p = branch_parent[p]
        path.reverse()
        if path:
            branches.append([band(p[1], height),
                             [[q[0] - p[0], q[1] - p[1], q[2] - p[2], wood[q]]
                              for q in path]])
    counts = [0] * 5
    for b, _ in branches:
        counts[b] += 1
    masks = []
    # Assign each non-wood voxel to its nearest wood block. Masks retain local
    # leaf clusters and decorations without storing a complete tree.
    by_wood = {p: [] for p in wood}
    wood_positions = list(wood)
    leaf_levels = collections.defaultdict(list)
    roots = []
    for q, (kind, _) in voxels.items():
        if kind == "l":
            continue
        if kind in "fabcoy":
            leaf_levels[q[1]].append((q, kind))
            continue
        if kind in "rmdh":
            roots.append([*q, kind])
            continue
        p = min(wood_positions, key=lambda w: ((w[0]-q[0])**2 + (w[1]-q[1])**2 +
                                               (w[2]-q[2])**2, -w[1], w))
        by_wood[p].append([q[0]-p[0], q[1]-p[1], q[2]-p[2], kind])
    for p, mask in by_wood.items():
        masks.append([f"{band(p[1], height)}:{wood[p]}:{int(p in trunk)}", sorted(mask)])
    stem = [[*p, wood[p]] for p in sorted(trunk)]
    layers = {}
    for y, cells in sorted(leaf_levels.items()):
        cx, cz = center_at(wood, y)
        layers[str(y - height)] = [[q[0] - cx, q[2] - cz, kind] for q, kind in cells]
    return stem, branches, counts, masks, {"height": height, "levels": layers}, sorted(roots)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("log", type=Path)
    ap.add_argument("output", type=Path)
    ap.add_argument("--archive", type=Path, help="Save the extracted BDS records as compressed JSONL")
    ap.add_argument("--oak-archive", type=Path, help="Include the earlier BDS oak structure measurements")
    ap.add_argument("--wood-archive", type=Path, help="Augment branch paths with wood-only saturation samples")
    args = ap.parse_args()
    groups = collections.defaultdict(list)
    opener = gzip.open if args.log.suffix == ".gz" else open
    archive = []
    with opener(args.log, "rt", encoding="utf-8-sig", errors="replace") as f:
        for line in f:
            match = re.search(r"NATIVETRAIN TREE (\{.*\})", line)
            if match or line.lstrip().startswith("{"):
                record = json.loads(match.group(1) if match else line)
                if record["boundary"] or not record["logs"]:
                    continue
                archive.append(record)
                species, width = record["variant"]
                groups[f"{species}:{width}"].append((record, decode(record["shape"])))
    if not groups:
        raise SystemExit("No training records")
    if args.archive:
        data = "".join(json.dumps(r, separators=(",", ":")) + "\n" for r in archive).encode()
        args.archive.write_bytes(gzip.compress(data, mtime=0))
    if args.oak_archive:
        for record in legacy_oak(args.oak_archive):
            groups["oak:1"].append((record, decode(record["shape"])))
    wood_groups = collections.defaultdict(list)
    if args.wood_archive:
        with gzip.open(args.wood_archive, "rt", encoding="utf-8") as f:
            for line in f:
                record = json.loads(line)
                species, width = record["variant"]
                wood_groups[f"{species}:{width}"].append(record)
    rng = random.Random(928391)
    model, report = {"schema": 1, "variants": {}}, {}
    for key, records in sorted(groups.items()):
        width = int(key.split(":")[1])
        stems, branches, counts, colors, canopies, roots = [], [[] for _ in range(5)], [], [], [], []
        masks = collections.defaultdict(list)
        heldout = 0
        for record, voxels in records:
            # Keep a quarter of the cells out of the model.
            if held_out(record):
                heldout += 1
                continue
            stem, paths, histogram, patches, canopy, root = analyze(voxels, width)
            stems.append(stem)
            counts.append(histogram)
            canopies.append(canopy)
            roots.append(root)
            color_counts = collections.Counter(k for k, _ in voxels.values() if k in "coy")
            if color_counts:
                colors.append(color_counts.most_common(1)[0][0])
            for b, path in paths:
                branches[b].append(path)
            for bucket, patch in patches:
                masks[bucket].append(patch)
        if not stems:
            continue
        extra = 0
        for record in wood_groups.get(key, []):
            if held_out(record):
                continue
            _, paths, _, _, _, _ = analyze(decode(record["shape"]), width)
            for b, path in paths:
                branches[b].append(path)
            extra += 1
        if args.wood_archive:
            for b, pool in enumerate(branches):
                if len(pool) > 1024:
                    branches[b] = rng.sample(pool, 1024)
        # Bound the resource size with reproducible uniform sampling.
        for bucket, pool in masks.items():
            if len(pool) > 128:
                masks[bucket] = rng.sample(pool, 128)
        model["variants"][key] = {"stems": stems, "branches": branches,
                                   "counts": counts, "masks": dict(masks), "colors": colors,
                                   "canopies": canopies, "roots": roots}
        report[key] = {"training": len(stems), "heldout": heldout,
                       "wood_training": extra, "branch_paths": sum(map(len, branches))}
    raw = json.dumps(model, separators=(",", ":"), ensure_ascii=True).encode()
    args.output.write_bytes(gzip.compress(raw, mtime=0))
    print(json.dumps({"variants": report, "bytes": args.output.stat().st_size}, indent=2))


if __name__ == "__main__":
    main()
