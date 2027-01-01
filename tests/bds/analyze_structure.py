"""Compare BDS native oak voxels with transactions produced by VanillaTrees."""
import argparse
import collections
import gzip
import itertools
import json
import statistics
from pathlib import Path


def stream(path, mode="rt"):
    return gzip.open(path, mode, encoding="utf-8") if str(path).endswith(".gz") else open(path, mode, encoding="utf-8")


def decode(value):
    result = {}
    for token in value.split("."):
        if not token:
            continue
        index, kind = int(token[:-1], 36), token[-1]
        if kind not in "xyzl" or not 0 <= index < 21 * 21 * 24:
            raise ValueError(f"Invalid voxel {token}")
        x = index % 21 - 10
        z = (index // 21) % 21 - 10
        y = index // 441
        if (x, y, z) in result:
            raise ValueError("Duplicate voxel")
        result[x, y, z] = kind
    return result


def simple_templates():
    result = []
    for height in (4, 5, 6):
        required = {(0, y, 0): "y" for y in range(height)}
        optional = set()
        for offset in range(-3, 1):
            radius = 1 - int(offset / 2)
            for x in range(-radius, radius + 1):
                for z in range(-radius, radius + 1):
                    pos = (x, height + offset, z)
                    if pos in required:
                        continue
                    if abs(x) == radius and abs(z) == radius:
                        if offset != 0:
                            optional.add(pos)
                    else:
                        required[pos] = "l"
        result.append((required, optional))
    return result


TEMPLATES = simple_templates()
NEIGHBORS = ((1, 0, 0), (-1, 0, 0), (0, 1, 0), (0, -1, 0), (0, 0, 1), (0, 0, -1))


def distance_to_simple(voxels):
    return min(
        sum(voxels.get(p) != kind for p, kind in required.items())
        + sum(p not in required and p not in optional or p in optional and kind != "l"
              for p, kind in voxels.items())
        for required, optional in TEMPLATES
    )


def simple_profile(voxels):
    if distance_to_simple(voxels) != 0:
        return None
    height = 0
    while (0, height, 0) in voxels and voxels[0, height, 0] != "l":
        height += 1
    corners = {}
    for offset in (-3, -2, -1):
        radius = 1 - int(offset / 2)
        corners[str(offset)] = sum(
            voxels.get((x, height + offset, z)) == "l"
            for x in (-radius, radius) for z in (-radius, radius)
        )
    return height, corners


def summarize_simple(profiles):
    if not profiles:
        return {"count": 0}
    return {
        "count": len(profiles),
        "heights": dict(sorted(collections.Counter(h for h, _ in profiles).items())),
        "corner_occupancy": {
            offset: {
                "occupied": sum(c[offset] for _, c in profiles),
                "possible": 4 * len(profiles),
            } for offset in ("-3", "-2", "-1")
        },
    }


def add(p, q):
    return p[0] + q[0], p[1] + q[1], p[2] + q[2]


def measures(v):
    logs = {p for p, k in v.items() if k != "l"}
    leaves = set(v) - logs
    if not logs or not leaves or (0, 0, 0) not in logs:
        raise ValueError("Tree lacks a base log or leaves")
    trunk = 0
    while (0, trunk, 0) in logs:
        trunk += 1
    # Face-connected log components.
    remaining, components = set(logs), 0
    while remaining:
        components += 1
        stack = [remaining.pop()]
        while stack:
            p = stack.pop()
            for d in NEIGHBORS:
                q = add(p, d)
                if q in remaining:
                    remaining.remove(q)
                    stack.append(q)
    # Shortest face-connected path from each leaf to any log.
    seen, frontier = set(logs), set(logs)
    reached_four = set()
    for _ in range(4):
        next_layer = {add(p, d) for p in frontier for d in NEIGHBORS}
        next_layer = (next_layer & leaves) - seen
        reached_four.update(next_layer)
        seen.update(next_layer)
        frontier = next_layer
    def radius(points):
        return max(max(abs(x), abs(z)) for x, _, z in points)
    def width(points):
        return max(max(p[axis] for p in points) - min(p[axis] for p in points) + 1 for axis in (0, 2))
    metrics = {
        "logs": len(logs), "leaves": len(leaves),
        "height": max(y for _, y, _ in v) + 1,
        "log_height": max(y for _, y, _ in logs) + 1,
        "trunk": trunk, "log_radius": radius(logs), "leaf_radius": radius(leaves),
        "leaf_width": width(leaves), "side_logs": sum(x != 0 or z != 0 for x, _, z in logs),
        "horizontal_logs": sum(v[p] in "xz" for p in logs),
        "log_components_6": components, "leaves_beyond_4_faces": len(leaves - reached_four),
        "simple_distance": distance_to_simple(v),
    }
    layers = []
    for y in range(max(p[1] for p in v) + 1):
        layers.append({"logs": sum(p[1] == y for p in logs), "leaves": sum(p[1] == y for p in leaves)})
    return metrics, layers


def read_rows(path):
    with stream(path) as f:
        return [json.loads(line) for line in f if line.strip()]


def quantile(values, fraction):
    values = sorted(values)
    return values[round((len(values) - 1) * fraction)]


def summarize(rows):
    metrics = [m for m, _ in rows]
    out = {}
    for key in metrics[0]:
        vals = [m[key] for m in metrics]
        out[key] = {
            "mean": round(statistics.mean(vals), 4),
            "p10": quantile(vals, .1), "p50": quantile(vals, .5), "p90": quantile(vals, .9),
            "min": min(vals), "max": max(vals),
            "histogram": dict(sorted(collections.Counter(vals).items())),
        }
    profiles = []
    for y in range(max(len(layers) for _, layers in rows)):
        profiles.append({
            k: round(sum(layers[y][k] if y < len(layers) else 0 for _, layers in rows) / len(rows), 4)
            for k in ("logs", "leaves")
        })
    return {"count": len(rows), "metrics": out, "mean_layers": profiles}


def canonical(voxels):
    """Normalize horizontal rotations/reflections, including log axes."""
    kinds = {"x": 0, "y": 1, "z": 2, "l": 3}
    candidates = []
    for swap, sx, sz in itertools.product((False, True), (-1, 1), (-1, 1)):
        codes = []
        for (x, y, z), kind in voxels.items():
            if swap:
                x, z = z, x
                kind = {"x": "z", "z": "x"}.get(kind, kind)
            x, z = x * sx, z * sz
            codes.append((((y * 21 + z + 10) * 21 + x + 10) * 4) + kinds[kind])
        candidates.append(tuple(sorted(codes)))
    return min(candidates)


def comparisons(groups, bds_rows, plugin_rows):
    events = {
        "exact_simple": lambda m: m["simple_distance"] == 0,
        "side_logs": lambda m: m["side_logs"] > 0,
        "wide_leaves": lambda m: m["leaf_radius"] > 2,
        "tall_logs": lambda m: m["log_height"] > 6,
        "disconnected_logs": lambda m: m["log_components_6"] > 1,
        "leaves_beyond_four_faces": lambda m: m["leaves_beyond_4_faces"] > 0,
    }
    rates = {}
    for event, check in events.items():
        rate = {key: sum(check(m) for m, _ in rows) / len(rows) for key, rows in groups.items()}
        rate["plugin_mix_90_10"] = .9 * rate["plugin_simple"] + .1 * rate["plugin_fancy"]
        rates[event] = rate

    targets = collections.defaultdict(list)
    for i, (mode, voxels) in enumerate(bds_rows):
        if distance_to_simple(voxels) != 0:
            targets[canonical(voxels)].append((mode, i))
    matched = set()
    for voxels in plugin_rows["fancy"]:
        matched.update(targets.get(canonical(voxels), ()))
    match_counts = dict(collections.Counter(mode for mode, _ in matched))
    return {"event_rates": rates, "bds_non_simple_exact_match_to_3000_fancy_seeds": match_counts}


def extract(log, dest):
    count = 0
    with open(log, encoding="utf-8-sig", errors="replace") as src, stream(dest, "wt") as dst:
        for line in src:
            marker = "OAKSTRUCT TREE "
            if marker in line:
                row = json.loads(line.split(marker, 1)[1].strip())
                if row["boundary"]:
                    raise ValueError("BDS tree touches the sampling boundary")
                dst.write(json.dumps(row, separators=(",", ":")) + "\n")
                count += 1
    print(f"Extracted {count} trees")


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--extract-log")
    parser.add_argument("--bds", required=True)
    parser.add_argument("--plugin")
    parser.add_argument("--out")
    args = parser.parse_args()
    if args.extract_log:
        extract(args.extract_log, args.bds)
        return
    groups = collections.defaultdict(list)
    profiles = collections.defaultdict(list)
    bds_rows, plugin_rows = [], collections.defaultdict(list)
    for path in (args.bds, args.plugin):
        if not path:
            continue
        for row in read_rows(path):
            if row.get("boundary"):
                raise ValueError("Tree touches the sampling boundary")
            key = ("bds_" if path == args.bds else "plugin_") + row["mode"]
            voxels = decode(row["voxels"])
            groups[key].append(measures(voxels))
            profile = simple_profile(voxels)
            if profile is not None:
                profiles[key].append(profile)
            if path == args.bds:
                bds_rows.append((row["mode"], voxels))
            else:
                plugin_rows[row["mode"]].append(voxels)
    result = {
        "groups": {key: summarize(rows) for key, rows in sorted(groups.items())},
        "simple_profiles": {key: summarize_simple(profiles[key]) for key in sorted(groups)},
    }
    if args.plugin:
        result["comparison"] = comparisons(groups, bds_rows, plugin_rows)
    text = json.dumps(result, indent=2, ensure_ascii=False)
    if args.out:
        Path(args.out).write_text(text, encoding="utf-8")
    else:
        print(text)


if __name__ == "__main__":
    main()
