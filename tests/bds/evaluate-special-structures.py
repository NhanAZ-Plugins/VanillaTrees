"""Measure fungus and chorus geometry separately from ordinary trees."""
import argparse
import collections
import gzip
import json
import runpy
import subprocess
from pathlib import Path

HERE = Path(__file__).resolve().parent
root = HERE.parent.parent
evaluation = runpy.run_path(str(HERE / "evaluate-structure.py"))


def geometry(blocks, turn=0):
    cells = set()
    for x,y,z,name,_ in blocks:
        if turn & 4:
            x = -x
        for _ in range(turn & 3):
            x,z = -z,x
        cells.add((x,y,z,name))
    return frozenset(cells)


def main():
    p = argparse.ArgumentParser()
    p.add_argument("report", type=Path)
    args = p.parse_args()
    proc = subprocess.run(["php", str(root / "tests/special-shapes.php")], check=True,
                          capture_output=True, text=True, encoding="utf8")
    generated = collections.defaultdict(list)
    for row in map(json.loads, proc.stdout.splitlines()):
        generated[row["kind"]].append(row["shape"])
    with gzip.open(root / "resources/models/native-fungal-model.json.gz", "rt", encoding="utf8") as f:
        templates = json.load(f)["templates"]
    stored = {k: {geometry(s) for s in templates[k]} for k in ("crimson_fungus", "warped_fungus")}
    native = collections.defaultdict(list)
    for archive in ("fungi-samples.jsonl.gz", "chorus-samples.jsonl.gz"):
        with gzip.open(HERE / archive, "rt", encoding="utf8") as f:
            for row in map(json.loads, f):
                kind = row["key"]
                if kind not in generated:
                    continue
                # Exclude every geometry retained in the fungal runtime model.
                if kind in stored and geometry(row["blocks"]) in stored[kind]:
                    continue
                native[kind].append(row["blocks"])
    results = {}
    for kind in sorted(generated):
        candidates = list({geometry(s,t) for s in generated[kind] for t in range(8)})
        values = [evaluation["nearest"](geometry(s), candidates) for s in native[kind]]
        results[kind] = {"bds_samples": len(values), "generated_samples": len(generated[kind]),
                         "geometry": evaluation["summarize"](values)}
    report = {"method": "Nearest Jaccard of block positions and names across eight horizontal "
              "symmetries. States are excluded. Fungal samples matching any stored template "
              "are excluded. Chorus is an exploratory comparison against the original capture "
              "set, not an independent holdout. Shapes are not seed-paired.", "results": results}
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf8")
    print(f"Wrote {args.report}")


if __name__ == "__main__":
    main()
