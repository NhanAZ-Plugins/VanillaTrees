"""Score an isolated full world readback against the fixed historical diagnostic."""
import argparse
from collections import Counter, defaultdict
import hashlib
import json
from pathlib import Path
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))


def encode(cells, width, ids, legacy):
    if legacy:
        cells = [(x, y, z, k, "_" if k == "v" else a) for x,y,z,k,a in cells]
    return D["encode"](cells, width, ids)


def group(rows):
    groups = defaultdict(dict)
    for row in rows:
        variant = ":".join(map(str, row["variant"]))
        if row["seed"] in groups[variant] or not row["shape"]:
            raise ValueError(f"Duplicate seed or empty tree in {variant}")
        cells = frozenset(map(tuple, row["shape"]))
        if len({c[:3] for c in cells}) != len(row["shape"]):
            raise ValueError(f"Duplicate coordinate for {variant}")
        groups[variant][row["seed"]] = cells
    return groups


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("folder", type=Path, help="Isolated folder printed by roundtrip/run.ps1 -Full")
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    source = args.folder / "generated.jsonl"
    report_file = args.folder / "report.json"
    if args.output.resolve() in {source.resolve(), report_file.resolve()}:
        parser.error("Choose a separate destination")
    report = json.loads(report_file.read_text(encoding="utf-8-sig"))
    if report["planned"] != 1792 or report["passed"] != 1792 or report["mismatched_blocks"] or report["errors"]:
        raise ValueError("Require 128 successful world readbacks per variant")
    if hashlib.sha256(source.read_bytes()).hexdigest() != report["export_sha256"]:
        raise ValueError("Export digest differs from the runtime report")
    with source.open(encoding="utf-8-sig") as f:
        current = group(map(json.loads, f))
    meta = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8"))["results"]
    if set(current) != set(meta) or len(meta) != 14 or report["origin"] != [264,100,264]:
        raise ValueError("Unexpected variant set or origin")
    results = {}
    for variant, entry in meta.items():
        species, width = variant.split(":")
        width = int(width)
        previous = group(D["archive"](HERE / entry["runtime"]))[variant]
        now = current[variant]
        if set(now) != set(range(128)) or set(previous) != set(now):
            raise ValueError(f"Incorrect seed coverage for {variant}")
        diff = [k for k in now if previous[k] != now[k]]
        added = Counter(c[:3] for k in diff for c in now[k] - previous[k])
        removed = sum(len(previous[k] - now[k]) for k in diff)
        ids = {}
        legacy = entry["historical_vine_projection"]
        pool = [encode(cells, width, ids, legacy) for cells in now.values()]
        modes = {}
        for mode, filename in entry["bds"].items():
            targets = []
            for row in D["archive"](HERE / filename):
                if (row["group"], row["event"]) != ("structures", "TREE"):
                    continue
                d = row["data"]
                if d["variant"] == [species, width] and d["mode"] == mode:
                    targets.append(encode(list(decode(d["shape"])), width, ids, legacy))
            if len(targets) != 128:
                raise ValueError(f"Unexpected BDS count for {variant}/{mode}")
            modes[mode] = D["geometry_summary"](targets, pool)
        results[variant] = {
            "geometry": modes, "changed_seeds": len(diff),
            "added_tokens": sum(added.values()), "removed_tokens": removed,
            "top_added_coordinates": added.most_common(5),
            "trees_with_vines": sum(any(c[3] == "v" for c in cells) for cells in now.values()),
        }
    if sum(len(v["geometry"]) for v in results.values()) != 26:
        raise ValueError("Expected all 26 modes")
    output = {
        "method": "Immediate Axolotl world readback at transaction coordinates. Seeds 0..127, Y=100. "
                  "Historical BDS sources and vine projections follow capacity-report.json. "
                  "Mean nearest geometry Jaccard over eight symmetries. Differences use unprojected "
                  "tokens against the prior transaction exports. Reused samples are development "
                  "diagnostics only. This is not fresh validation.",
        "readback": report,
        "variants_at_99_in_all_modes": sum(all(m["mean"] >= .99 for m in v["geometry"].values())
                                            for v in results.values()),
        "results": results,
    }
    args.output.write_text(json.dumps(output, indent=2) + "\n", encoding="utf-8")
    print("Variants meeting the archived threshold:", output["variants_at_99_in_all_modes"])


if __name__ == "__main__":
    main()
