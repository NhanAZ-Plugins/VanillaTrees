"""Check a relaxed geometric model of the Helix fancy oak against voxel trees.

The model allows foliage-node X/Z positions within a conservative reach bound
and the configured number of nodes per layer. It ignores random-number
constraints and obstruction checks. Log axes follow the generator's radial
rule. A match is only a necessary condition for a real seed to produce the tree.
"""
import argparse
import functools
import json
import math
import struct
from pathlib import Path

from analyze_structure import decode, distance_to_simple, read_rows


def f(value):
    return struct.unpack("<f", struct.pack("<f", value))[0]


def reachable(x, z, height, layer):
    half = f(.5 * height)
    adj = f(half - layer)
    if adj == 0:
        dist = half
    elif half <= abs(adj):
        dist = 0.0
    else:
        dist = f(math.sqrt(f(f(half * half) - f(adj * adj))))
    radius = f(dist * .5)
    # The generator truncates (coordinate + 0.5) toward zero. Its negative
    # cells therefore have asymmetric intervals. Use closed intervals and a
    # small margin for the sine table and float rounding.
    def interval(n):
        if n > 0:
            return n - .5, n + .5
        if n < 0:
            return n - 1.5, n - .5
        return -1.5, .5

    intervals = (interval(x), interval(z))
    near = math.sqrt(sum((0 if lo <= 0 <= hi else min(abs(lo), abs(hi))) ** 2
                         for lo, hi in intervals))
    far = math.sqrt(sum(max(abs(lo), abs(hi)) ** 2 for lo, hi in intervals))
    return near <= f(f(1 + f(.328)) * radius) + .01 and far >= f(f(.328) * radius) - .01


def node_shape(x, y, z, branch_y, height):
    leaves = set()
    for dy in range(4):
        radius = 2 if dy in (0, 3) else 3
        for dx in range(-radius, radius + 1):
            for dz in range(-radius, radius + 1):
                if (abs(dx) + .5) ** 2 + (abs(dz) + .5) ** 2 <= radius ** 2:
                    leaves.add((x + dx, y + dy, z + dz))
    logs = set()
    if branch_y >= f(f(.2) * height):
        dx, dy, dz = x, y - branch_y, z
        steps = max(abs(dx), abs(dy), abs(dz))
        if steps:
            rx, ry, rz = (f(d / steps) for d in (dx, dy, dz))
            for i in range(steps + 1):
                ox, oy, oz = (int(f(f(i * r) + .5)) for r in (rx, ry, rz))
                logs.add((ox, branch_y + oy, oz))
    return leaves, logs


def fit_height(voxels, height, budget):
    target_logs = {p for p, k in voxels.items() if k != "l"}
    target_leaves = set(voxels) - target_logs
    occupied = set(voxels)
    top = min(height - 1, int(f(f(.618) * height)))
    trunk = {(0, y, 0) for y in range(top + 1)}
    fixed_leaves, fixed_logs = node_shape(0, height - 4, 0, top, height)
    fixed_logs |= trunk
    if not fixed_logs <= target_logs or not fixed_leaves <= occupied:
        return "no", None

    # Encode leaf and log coverage separately, since a leaf cannot supply a log.
    universe = [("l", p) for p in sorted(target_leaves)] + [("w", p) for p in sorted(target_logs)]
    bits = {item: 1 << i for i, item in enumerate(universe)}
    full = (1 << len(universe)) - 1

    def coverage(leaves, logs):
        mask = 0
        for p in leaves & target_leaves:
            mask |= bits["l", p]
        for p in logs:
            mask |= bits["w", p]
        return mask

    initial = coverage(fixed_leaves, fixed_logs)
    d = f(height / 13.0)
    clusters = max(1, int(f(f(d * d) + f(1.382))))
    layers = [layer for layer in range(height - 4, -1, -1) if f(f(.3) * height) <= layer]
    candidates = []
    fillers = {}
    for layer_index, layer in enumerate(layers):
        y = layer - 1
        seen = set()
        # At height <= 16 the maximum horizontal reach is < 6 blocks.
        # The square below deliberately includes extra positions.
        for x in range(-8, 9):
            for z in range(-8, 9):
                if not reachable(x, z, height, layer):
                    continue
                distance = int(math.sqrt(x*x + z*z))
                branch_y = min(top, int(f(y - f(distance * f(.381)))))
                leaves, logs = node_shape(x, y, z, branch_y, height)
                if not logs <= target_logs or not leaves <= occupied:
                    continue
                fillers.setdefault(layer_index, (x, z))
                mask = coverage(leaves, logs) & ~initial
                if mask and mask not in seen:
                    seen.add(mask)
                    candidates.append((layer_index, mask, x, z))
    if len(fillers) != len(layers):
        return "no", None
    by_bit = [[] for _ in universe]
    for index, (layer, mask, _, _) in enumerate(candidates):
        rest = mask
        while rest:
            bit = rest & -rest
            by_bit[bit.bit_length() - 1].append(index)
            rest ^= bit
    visits = 0

    @functools.lru_cache(maxsize=100000)
    def search(covered, capacity):
        nonlocal visits
        visits += 1
        if visits > budget:
            return None
        missing = full & ~covered
        if not missing:
            return ()
        choices = None
        while missing:
            bit = missing & -missing
            options = [i for i in by_bit[bit.bit_length() - 1] if capacity[candidates[i][0]]]
            if not options:
                return False
            if choices is None or len(options) < len(choices):
                choices = options
                if len(choices) == 1:
                    break
            missing ^= bit
        unknown = False
        for index in choices:
            layer, mask, _, _ = candidates[index]
            remaining = list(capacity)
            remaining[layer] -= 1
            result = search(covered | mask, tuple(remaining))
            if result is not False and result is not None:
                return (index,) + result
            unknown |= result is None
            if visits > budget:
                return None
        return None if unknown else False

    result = search(initial, (clusters,) * len(layers))
    if result is None:
        return "unknown", None
    if result is False:
        return "no", None
    nodes = [[] for _ in layers]
    for index in result:
        layer, _, x, z = candidates[index]
        nodes[layer].append((x, z))
    witness = []
    for index, layer in enumerate(layers):
        while len(nodes[index]) < clusters:
            nodes[index].append(fillers[index])
        witness.extend({"layer": layer, "x": x, "z": z} for x, z in nodes[index])
    # Rebuild the full footprint from the returned nodes as a final check.
    leaves, logs = set(fixed_leaves), set(fixed_logs)
    for node in witness:
        y = node["layer"] - 1
        distance = int(math.sqrt(node["x"]**2 + node["z"]**2))
        branch_y = min(top, int(f(y - f(distance * f(.381)))))
        node_leaves, node_logs = node_shape(node["x"], y, node["z"], branch_y, height)
        leaves.update(node_leaves)
        logs.update(node_logs)
    if logs != target_logs or leaves - logs != target_leaves:
        raise AssertionError("Invalid geometric witness")
    return "yes", witness


def fit(voxels, budget):
    for (x, _, z), kind in voxels.items():
        if kind == "l":
            continue
        expected = "y" if x == 0 and z == 0 else "x" if abs(x) >= abs(z) else "z"
        if kind != expected:
            return "no", None, None
    unknown = False
    for height in range(5, 17):
        result, witness = fit_height(voxels, height, budget)
        if result == "yes":
            return "yes", height, witness
        unknown |= result == "unknown"
    return ("unknown" if unknown else "no"), None, None


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--bds", required=True)
    parser.add_argument("--plugin", required=True)
    parser.add_argument("--out", required=True)
    parser.add_argument("--budget", type=int, default=20000)
    parser.add_argument("--plugin-check", type=int, default=100)
    args = parser.parse_args()
    results = {"bds": [], "plugin_fancy": []}
    for index, row in enumerate(read_rows(args.bds)):
        voxels = decode(row["voxels"])
        if distance_to_simple(voxels):
            status, height, witness = fit(voxels, args.budget)
            results["bds"].append({"index": index, "mode": row["mode"], "status": status, "height": height, "nodes": witness})
    for row in read_rows(args.plugin):
        if row["mode"] != "fancy":
            continue
        if len(results["plugin_fancy"]) >= args.plugin_check:
            break
        status, height, _ = fit(decode(row["voxels"]), args.budget)
        results["plugin_fancy"].append({"seed": row["seed"], "status": status, "height": height})
    Path(args.out).write_text(json.dumps(results, indent=2), encoding="utf-8")


if __name__ == "__main__":
    main()
