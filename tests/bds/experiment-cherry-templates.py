"""Compare cherry crown regeneration with unmodified development templates."""
import argparse
import gzip
import json
from pathlib import Path
import random
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
D = runpy.run_path(str(HERE / "diagnose-capacity.py"))
DIGITS = "0123456789abcdefghijklmnopqrstuvwxyz"


def decode_model(shape):
    for token in shape.split("."):
        multi = len(token) >= 3 and token[-3] == "v" and token[-2:] in {"10", "11", "12", "13", "14", "15"}
        suffix = 3 if multi else 2
        n = int(token[:-suffix], 36)
        yield n % 43 - 21, n // 1849 - 8, n // 43 % 43 - 21, token[-suffix], token[-(suffix-1):]


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("readbacks", type=Path)
    p.add_argument("output", type=Path)
    args = p.parse_args()
    meta = json.loads((HERE / "capacity-report.json").read_text(encoding="utf-8"))["results"]["cherry:1"]
    with gzip.open(HERE.parents[1] / "resources/models/native-coherent-model.json.gz", "rt", encoding="utf-8") as f:
        templates = json.load(f)["variants"]["cherry:1"]["samples"]
    opener = gzip.open if args.readbacks.suffix == ".gz" else open
    with opener(args.readbacks, "rt", encoding="utf-8-sig") as f:
        baseline = [r["shape"] for r in map(json.loads, f) if r["variant"] == ["cherry", 1]]
    if len(baseline) != 128 or len(templates) < 128:
        raise ValueError("Expected 128 actual readbacks and development templates")
    targets = {}
    for mode, path in meta["bds"].items():
        targets[mode] = [list(decode(r["data"]["shape"])) for r in D["archive"](HERE / path)
                         if (r["group"], r["event"]) == ("structures", "TREE") and
                         r["data"]["variant"] == ["cherry", 1] and r["data"]["mode"] == mode]
        if len(targets[mode]) != 128:
            raise ValueError("Expected 128 BDS targets")
    results = {}
    for seed in (20261231, 20261232, 20261233):
        rng = random.Random(seed)
        sampled = [list(decode_model(rng.choice(templates))) for _ in range(128)]
        ids = {}
        pools = {name: [D["encode"](s, 1, ids) for s in shapes]
                 for name, shapes in (("runtime", baseline), ("templates", sampled))}
        results[str(seed)] = {}
        for mode, shapes in targets.items():
            encoded = [D["encode"](s, 1, ids) for s in shapes]
            results[str(seed)][mode] = {name: D["geometry_summary"](encoded, pool)
                                       for name, pool in pools.items()}
    report = {"method": "Compare 128 actual runtime trees with 128 independently sampled "
              "unmodified development templates. Three sampling seeds, historical BDS targets, "
              "unchanged nearest geometry metric. Templates are not a procedural generator or "
              "fresh validation. Sampling uses replacement as in the runtime.", "results": results}
    args.output.write_bytes((json.dumps(report, indent=2) + "\n").encode())


if __name__ == "__main__":
    main()
