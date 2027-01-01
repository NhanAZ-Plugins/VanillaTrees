"""Audit saturation using exact canonical voxel strings and optionally make a resume baseline."""
import argparse
import gzip
import hashlib
import json
import math
import re
from pathlib import Path


def canonical(shape, width):
    voxels = []
    for token in shape.split("."):
        if not token:
            continue
        n = int(token[:-2], 36)
        voxels.append((n % 37 - 18, n // 1369 - 8, (n // 37) % 37 - 18, token[-2], token[-1]))
    full, wood = [], []
    for turn in range(8):
        a, b = [], []
        for ox, y, oz, kind, axis in voxels:
            x, z = 2 * ox - (width - 1), 2 * oz - (width - 1)
            if turn & 4:
                x = -x
            for _ in range(turn & 3):
                x, z = -z, x
            if turn & 1 and axis in ("x", "z"):
                axis = "z" if axis == "x" else "x"
            value = f"{x},{y},{z},{kind},{axis}"
            a.append(value)
            if kind in "lrmdh":
                b.append(value)
        full.append(";".join(sorted(a)))
        wood.append(";".join(sorted(b)))
    return min(full), min(wood)


def digest(s):
    return hashlib.sha256(s.encode("ascii")).hexdigest()


def js_hash(s):
    a, b = 2166136261, 5381
    for c in s:
        a = ((a ^ ord(c)) * 16777619) & 0xffffffff
        b = ((b * 33) ^ ord(c)) & 0xffffffff
    return f"{a:08x}{b:08x}"


def target(round_number, confidence, mass):
    return math.ceil(math.log((1-confidence)/(50*round_number*(round_number+1))) / math.log(1-mass))


def initial_metric():
    return {"round": 1, "window": 0, "new": 0, "status": "collecting"}


def main():
    p = argparse.ArgumentParser()
    p.add_argument("logs", nargs="+", type=Path)
    p.add_argument("--report", type=Path, required=True)
    p.add_argument("--baseline", type=Path)
    p.add_argument("--archive", type=Path, help="Write the observed samples as compressed JSONL")
    p.add_argument("--confidence", type=float, default=0.95)
    p.add_argument("--mass", type=float, default=0.01)
    p.add_argument("--max-samples", type=int, default=2048)
    p.add_argument("--verify-hashes", action="store_true", help="Verify both JS hashes for every tree")
    p.add_argument("--finished", action="store_true", help="Mark unfinished exact metrics after a different stopping criterion")
    p.add_argument("--expected-jobs", type=int, default=25)
    args = p.parse_args()
    if not 0 < args.mass < 1 or not 0 < args.confidence < 1:
        p.error("mass and confidence must be between zero and one")
    states = {}
    archive = gzip.GzipFile(filename="", mode="wb", fileobj=args.archive.open("wb"), mtime=0) if args.archive else None
    for path in args.logs:
        opener = gzip.open if path.suffix == ".gz" else open
        with opener(path, "rt", encoding="utf-8-sig", errors="replace") as f:
            for line in f:
                match = re.search(r"NATIVESAT TREE (\{.*\})", line)
                if not match:
                    continue
                r = json.loads(match.group(1))
                if archive:
                    archive.write((json.dumps(r, separators=(",", ":")) + "\n").encode("ascii"))
                species, width = r["variant"]
                key = f"{species}:{width}:{r['mode']}"
                s = states.setdefault(key, {"n": 0, "full": {}, "wood": {},
                    "metrics": {"full": initial_metric(), "wood": initial_metric()}, "status": "collecting"})
                if r["seq"] != s["n"] + 1 or s["status"] != "collecting":
                    raise ValueError(f"Out-of-order sample for {key}: {r['seq']}")
                full, wood = canonical(r["shape"], width)
                fresh = {}
                for name, value in (("full", full), ("wood", wood)):
                    h, exact = r[name], digest(value)
                    if args.verify_hashes and js_hash(value) != h:
                        raise ValueError(f"JS hash mismatch for {key}/{r['seq']}/{name}")
                    if h in s[name] and s[name][h] != exact:
                        raise ValueError(f"Fingerprint collision for {key}/{name}")
                    fresh[name] = h not in s[name]
                    s[name][h] = exact
                s["n"] += 1
                if s["n"] > 64:
                    for name in ("full", "wood"):
                        m = s["metrics"][name]
                        if m["status"] == "saturated":
                            continue
                        m["window"] += 1
                        m["new"] += int(fresh[name])
                        if m["window"] >= target(m["round"], args.confidence, args.mass):
                            if not m["new"]:
                                m["status"] = "saturated"
                            else:
                                m["round"] += 1
                                m["window"] = m["new"] = 0
                    if all(m["status"] == "saturated" for m in s["metrics"].values()):
                        s["status"] = "saturated"
                if s["status"] == "collecting" and s["n"] >= args.max_samples:
                    s["status"] = "sample_limit"
    if archive:
        archive.close()
    report = {"criterion": {"familywiseConfidence": args.confidence, "unseenMass": args.mass,
        "discoverySamples": 64, "maxSamples": args.max_samples,
        "validation": "Two metrics x 25 jobs; independent windows with alpha spending 1/(50*round*(round+1))"},
        "jobs": {}}
    baseline = {}
    for key, s in sorted(states.items()):
        report["jobs"][key] = {k: v for k, v in s.items() if k not in ("full", "wood")}
        if args.finished and report["jobs"][key]["status"] == "collecting":
            report["jobs"][key]["status"] = "not_saturated"
        report["jobs"][key].update(uniqueFull=len(s["full"]), uniqueWood=len(s["wood"]))
        for m in report["jobs"][key]["metrics"].values():
            m["windowTarget"] = target(m["round"], args.confidence, args.mass)
        baseline[key] = {**s, "full": list(s["full"]), "wood": list(s["wood"])}
    report["allSaturated"] = len(states) == args.expected_jobs and all(s["status"] == "saturated" for s in states.values())
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    if args.baseline:
        args.baseline.write_text("export const baseline = " + json.dumps(baseline, separators=(",", ":")) + ";\n",
                                 encoding="utf-8")
    print(json.dumps({"jobs": len(states), "samples": sum(s["n"] for s in states.values()),
        "saturated": sum(s["status"] == "saturated" for s in states.values()),
        "allSaturated": report["allSaturated"]}))


if __name__ == "__main__":
    main()
