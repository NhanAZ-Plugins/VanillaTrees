"""Measure saturation of local structural motifs, separately from complete trees."""
import argparse
import collections
import functools
import gzip
import hashlib
import json
import re
import runpy
from pathlib import Path

training = runpy.run_path(str(Path(__file__).with_name("train-native-model.py")))
decode = training["decode"]

FACES = ((1,0,0),(-1,0,0),(0,1,0),(0,-1,0),(0,0,1),(0,0,-1))
NEAR = tuple((x,y,z) for x in (-1,0,1) for y in (-1,0,1) for z in (-1,0,1) if x or y or z)
WOOD = set("lrmdh")
LEAF = set("fabcoy")


def rotate(x, z, turn):
    if turn & 4:
        x = -x
    for _ in range(turn & 3):
        x, z = -z, x
    return x, z


def permutations(offsets):
    index = {p: i for i, p in enumerate(offsets)}
    result = []
    for turn in range(8):
        inverse = [0] * len(offsets)
        for i, (x,y,z) in enumerate(offsets):
            x,z = rotate(x,z,turn)
            inverse[index[x,y,z]] = i
        result.append(tuple(inverse))
    return result


WOOD_PERMS, LEAF_PERMS = permutations(NEAR), permutations(FACES)


def turn_axis(value, turn):
    if turn & 1 and value in ("lx", "lz"):
        return "lz" if value == "lx" else "lx"
    return value


@functools.lru_cache(maxsize=200000)
def local_signature(center, neighbors, wood):
    perms = WOOD_PERMS if wood else LEAF_PERMS
    return min((turn_axis(center, turn),) + tuple(turn_axis(neighbors[i], turn) for i in perm)
               for turn, perm in enumerate(perms))


def motifs(shape):
    voxels = decode(shape)
    wood, leaves = set(), set()
    for (x,y,z), (kind, axis) in voxels.items():
        if kind in WOOD:
            values = []
            for dx,dy,dz in NEAR:
                k,a = voxels.get((x+dx,y+dy,z+dz), (".","_"))
                values.append(("l"+a if k == "l" else k) if k in WOOD else ".")
            center = "l"+axis if kind == "l" else kind
            wood.add(local_signature(center, tuple(values), True))
        elif kind in LEAF:
            values = []
            for dx,dy,dz in FACES:
                k,_ = voxels.get((x+dx,y+dy,z+dz), (".","_"))
                values.append(k if k in WOOD or k in LEAF else ".")
            leaves.add(local_signature(kind, tuple(values), False))
    return {"woodNeighborhood": wood, "leafNeighborhood": leaves, "layerTopology": {topology(voxels)}}


def topology(voxels):
    """A layered connectivity graph, ignoring horizontal orientation and translation."""
    positions = {p: (k, "h" if a in ("x", "z") else a) for p,(k,a) in voxels.items() if k in WOOD}
    remaining = set(positions)
    nodes, node_at = [], {}
    while remaining:
        start = remaining.pop()
        component, stack = [start], [start]
        while stack:
            x,y,z = stack.pop()
            for dx in (-1,0,1):
                for dz in (-1,0,1):
                    p = x+dx,y,z+dz
                    if p in remaining:
                        remaining.remove(p)
                        component.append(p)
                        stack.append(p)
        i = len(nodes)
        counts = collections.Counter(positions[p] for p in component)
        nodes.append((start[1], tuple(sorted(counts.items()))))
        for p in component:
            node_at[p] = i
    edges = [set() for _ in nodes]
    for (x,y,z), i in node_at.items():
        for dx in (-1,0,1):
            for dz in (-1,0,1):
                j = node_at.get((x+dx,y+1,z+dz))
                if j is not None and i != j:
                    edges[i].add(j)
                    edges[j].add(i)
    # Weisfeiler-Lehman refinement gives an invariant graph fingerprint.
    colors = [hashlib.sha256(repr(n).encode()).hexdigest() for n in nodes]
    for _ in range(8):
        colors = [hashlib.sha256(repr((colors[i], sorted(colors[j] for j in edges[i]))).encode()).hexdigest()
                  for i in range(len(nodes))]
    return hashlib.sha256(repr(sorted(colors)).encode()).hexdigest()


def grammar_target(round_number, confidence, mass):
    # Three metrics across 25 variant/mode jobs.
    import math
    return math.ceil(math.log((1-confidence)/(75*round_number*(round_number+1))) / math.log(1-mass))


def main():
    p = argparse.ArgumentParser()
    p.add_argument("logs", nargs="+", type=Path)
    p.add_argument("--report", type=Path, required=True)
    p.add_argument("--confidence", type=float, default=0.95)
    p.add_argument("--mass", type=float, default=0.01)
    p.add_argument("--wood-only", action="store_true", help="Audit wood/root motifs and topology only")
    args = p.parse_args()
    states = {}
    for path in args.logs:
        opener = gzip.open if path.suffix == ".gz" else open
        with opener(path, "rt", encoding="utf-8-sig", errors="replace") as f:
            for line in f:
                match = re.search(r"NATIVESAT TREE (\{.*\})", line)
                if match:
                    r = json.loads(match.group(1))
                elif line.lstrip().startswith('{"variant"'):
                    r = json.loads(line)
                else:
                    continue
                species, width = r["variant"]
                key = f"{species}:{width}:{r['mode']}"
                names = ("woodNeighborhood", "layerTopology") if args.wood_only else ("woodNeighborhood", "leafNeighborhood", "layerTopology")
                s = states.setdefault(key, {"n": 0, "metrics": {
                    name: {"seen": set(), "round": 1, "window": 0, "new": 0, "status": "collecting"}
                    for name in names}})
                found = motifs(r["shape"])
                s["n"] += 1
                for name, values in found.items():
                    if name not in s["metrics"]:
                        continue
                    m = s["metrics"][name]
                    fresh = bool(values - m["seen"])
                    m["seen"].update(values)
                    if s["n"] <= 64 or m["status"] == "saturated":
                        continue
                    m["window"] += 1
                    m["new"] += int(fresh)
                    if m["window"] >= grammar_target(m["round"], args.confidence, args.mass):
                        if not m["new"]:
                            m["status"] = "saturated"
                        else:
                            m["round"] += 1
                            m["window"] = m["new"] = 0
    result = {"definition": "26-neighbor wood/root and, when enabled, 6-neighbor leaf motifs, plus a layered wood/root connectivity graph. These do not establish exact whole-tree saturation.",
        "confidenceFamilywise": args.confidence, "unseenTreeMass": args.mass, "jobs": {}}
    for key, s in sorted(states.items()):
        result["jobs"][key] = {"n": s["n"], "metrics": {}}
        for name, m in s["metrics"].items():
            result["jobs"][key]["metrics"][name] = {**{k:v for k,v in m.items() if k != "seen"},
                "uniqueMotifs": len(m["seen"]), "windowTarget": grammar_target(m["round"], args.confidence, args.mass)}
    result["allSaturated"] = len(states) == 25 and all(
        m["status"] == "saturated" for s in states.values() for m in s["metrics"].values())
    args.report.write_text(json.dumps(result, indent=2) + "\n", encoding="utf-8")
    print(json.dumps({"jobs": len(states), "samples": sum(s["n"] for s in states.values()),
        "allSaturated": result["allSaturated"]}))


if __name__ == "__main__":
    main()
