"""Compare roofed oak distributions in BDS captures and actual plugin transactions."""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path


FACES = {1: (0, 1), 2: (-1, 0), 4: (0, -1), 8: (1, 0)}


def features(cells):
    wood = {(x, y, z) for x, y, z, k, _ in cells if k == "l"}
    leaves = {(x, y, z) for x, y, z, k, _ in cells if k in "fabcoy"}
    vines = {(x, y, z): int(a) for x, y, z, k, a in cells if k == "v"}
    h = 0
    while all((x, h, z) in wood for x in (0, 1) for z in (0, 1)):
        h += 1
    columns = {(x, z) for x, _, z in wood if x not in (0, 1) or z not in (0, 1)}
    result = {"height": h, "branches": len(columns),
              "cap": int(any(y == h + 1 for _, y, _ in leaves)), "vines": len(vines)}
    transitions = Counter()
    for y in range(h):
        for x in (0, 1):
            for z in (0, 1):
                for bit, (dx, dz) in FACES.items():
                    q = x - dx, y, z - dz
                    if q[0] in (0, 1) and q[2] in (0, 1) or q in wood:
                        continue
                    above = vines.get((q[0], y + 1, q[2]))
                    state = "top" if y == h - 1 else "continue" if above == bit else "start"
                    transitions[state, "trials"] += 1
                    transitions[state, "placed"] += vines.get(q) == bit
    return result, transitions


def bds_cells(shape):
    for token in shape.split("."):
        n = int(token[:-2], 36)
        yield n % 37 - 18, n // 1369 - 8, n // 37 % 37 - 18, token[-2], token[-1]


def describe(rows):
    hist, transitions, active = {}, Counter(), Counter()
    for cells in rows:
        values, t = features(cells)
        transitions.update(t)
        if values["vines"]:
            active.update(t)
        for name, value in values.items():
            hist.setdefault(name, Counter())[value] += 1
    return hist, transitions, active


def main():
    p = argparse.ArgumentParser()
    p.add_argument("bds", type=Path)
    p.add_argument("plugin", type=Path)
    p.add_argument("output", type=Path)
    args = p.parse_args()
    native, plugin = {}, {}
    with gzip.open(args.bds, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            d = row.get("data", row)
            species, width = d["variant"]
            native.setdefault((species, d["mode"]), []).append(list(bds_cells(d["shape"])))
    with gzip.open(args.plugin, "rt", encoding="utf-8-sig") as f:
        for row in map(json.loads, f):
            plugin.setdefault(row["variant"][0], []).append(row["shape"])
    report = {}
    for (species, mode), rows in sorted(native.items()):
        actual, at, aa = describe(rows)
        generated, gt, ga = describe(plugin[species])
        measures = {}
        for name, counts in actual.items():
            other = generated[name]
            n, m = sum(counts.values()), sum(other.values())
            tv = sum(abs(counts[k] / n - other[k] / m) for k in counts.keys() | other.keys()) / 2
            measures[name] = {"bds_mean": sum(k*v for k, v in counts.items()) / n,
                              "plugin_mean": sum(k*v for k, v in other.items()) / m,
                              "total_variation": tv}
        rates = {}
        for state in ("top", "continue", "start"):
            rates[state] = {}
            for label, t in (("bds", at), ("plugin", gt)):
                trials = t[state, "trials"]
                rates[state][label] = t[state, "placed"] / trials if trials else None
        active_rates = {}
        for state in ("top", "continue", "start"):
            active_rates[state] = {}
            for label, t in (("bds", aa), ("plugin", ga)):
                trials = t[state, "trials"]
                active_rates[state][label] = t[state, "placed"] / trials if trials else None
        presence = {}
        for label, hist in (("bds", actual), ("plugin", generated)):
            total = sum(hist["vines"].values())
            presence[label] = 1 - hist["vines"][0] / total
        report[f"{species}:{mode}"] = {"bds_samples": len(rows), "plugin_samples": len(plugin[species]),
                                      "distributions": measures, "vine_presence": presence,
                                      "vine_rates": rates, "active_vine_rates": active_rates}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
