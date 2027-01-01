"""Add development-only poplar foliage sections to the coherent model."""
import argparse
import base64
from collections import defaultdict
import gzip
import hashlib
import json
from pathlib import Path
import runpy

from shape_codec import decode

HERE = Path(__file__).resolve().parent
HELD = runpy.run_path(str(HERE / "train-native-model.py"))["held_out"]


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("model", type=Path, help="Existing coherent model gzip, updated in place")
    args = p.parse_args()
    source = HERE / "saturation-samples.jsonl.gz"
    samples = []
    with gzip.open(source, "rt", encoding="utf-8-sig") as f:
        for event in map(json.loads, f):
            d = event.get("data", event)
            if d.get("variant") != ["poplar", 1] or HELD(dict(
                    d, source="saturation-full", cell=d["seq"], batch=0)):
                continue
            cells = list(decode(d["shape"]))
            wood = {(x, y, z) for x, y, z, k, _ in cells if k == "l"}
            layers = defaultdict(set)
            for x, y, z, k, _ in cells:
                if k in "fabcoy":
                    layers[y].add((x, z))
            ys = sorted(layers)
            if not ys or ys != list(range(ys[0], ys[-1] + 1)):
                raise ValueError("Noncontiguous poplar canopy")
            sample = []
            for y in ys:
                points = layers[y]
                r = max(max(abs(x), abs(z)) for x, z in points)
                if r > 7:
                    raise ValueError(f"Unsupported radius {r}")
                points |= {(x, z) for x, yy, z in wood if yy == y and max(abs(x), abs(z)) <= r}
                packed = bytes(sorted((x + 8) * 16 + z + 8 for x, z in points))
                sample.append([r, base64.b64encode(packed).decode("ascii")])
            samples.append(sample)
    if not samples:
        raise ValueError("No development samples")
    with gzip.open(args.model, "rt", encoding="utf-8-sig") as f:
        model = json.load(f)
    if model.get("schema") != 1:
        raise ValueError("Unsupported coherent model")
    model["poplarLayers"] = samples
    model["poplarLayersSourceSha256"] = hashlib.sha256(source.read_bytes()).hexdigest()
    data = json.dumps(model, separators=(",", ":"), ensure_ascii=True).encode()
    args.model.write_bytes(gzip.compress(data, compresslevel=9, mtime=0))
    print(f"Stored {len(samples)} development poplar canopies")


if __name__ == "__main__":
    main()
