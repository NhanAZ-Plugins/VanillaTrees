"""Compare descriptive BDS and generated standing-feature measurements."""
import argparse
import collections
import gzip
import json
import statistics
import subprocess
from pathlib import Path


def measures(cells):
    wood = [(x,y,z) for x,y,z,k in cells if k == "l"]
    leaves = [(x,y,z) for x,y,z,k in cells if k in ("f","O")]
    if not wood or not leaves:
        raise ValueError("Missing wood or foliage")
    kinds = collections.Counter(k for x,y,z,k in cells)
    return {"height": max(y for x,y,z in wood) + 1, "wood": len(wood), "leaves": len(leaves),
            "roots": kinds["r"] + kinds["m"], "vines": kinds["v"], "propagules": kinds["s"],
            "canopyX": max(x for x,y,z in leaves) - min(x for x,y,z in leaves) + 1,
            "canopyZ": max(z for x,y,z in leaves) - min(z for x,y,z in leaves) + 1}


def summarize(groups):
    return {key: {"samples": len(rows), "metrics": {
        metric: {"mean": round(statistics.mean(r[metric] for r in rows), 3),
                 "sd": round(statistics.pstdev(r[metric] for r in rows), 3)}
        for metric in rows[0]}} for key, rows in groups.items()}


def archive_parts(path):
    if path.suffix == ".json":
        manifest = json.loads(path.read_text(encoding="utf-8"))
        return [path.parent / part["file"] for part in manifest["parts"]]
    return [path]


def main():
    p = argparse.ArgumentParser()
    p.add_argument("archive", type=Path)
    p.add_argument("generator", type=Path)
    p.add_argument("output", type=Path)
    args = p.parse_args()
    native, generated = collections.defaultdict(list), collections.defaultdict(list)
    for part in archive_parts(args.archive):
        with gzip.open(part, "rt", encoding="utf-8") as f:
            for line in f:
                r = json.loads(line)
                cells = [(x,y,z,"l" if name.endswith("_log") else "f" if name.endswith("_leaves") else
                          {"vine":"v", "mangrove_roots":"r", "muddy_mangrove_roots":"m",
                           "moss_carpet":"g", "mangrove_propagule":"s"}[name])
                         for x,y,z,name,_ in r["blocks"]]
                native[r["key"]].append(measures(cells))
    proc = subprocess.Popen(["php", str(args.generator)], stdout=subprocess.PIPE, text=True, encoding="utf-8")
    for line in proc.stdout:
        r = json.loads(line)
        generated[r["key"]].append(measures([cell[:4] for cell in r["shape"]]))
    if proc.wait() != 0:
        raise RuntimeError("PHP generator failed")
    report = {"note": "Descriptive comparison against the collection used to build the model. This is not a held-out parity test.",
              "bds": summarize(native), "generated": summarize(generated)}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
