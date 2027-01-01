"""Audit the wood-only continuation after a full-shape saturation run."""
import argparse
import gzip
import json
import re
import runpy
from pathlib import Path

audit = runpy.run_path(str(Path(__file__).with_name("audit-saturation.py")))
canonical, digest, js_hash = (audit[k] for k in ("canonical", "digest", "js_hash"))
initial_metric, target = audit["initial_metric"], audit["target"]


def main():
    p = argparse.ArgumentParser()
    p.add_argument("logs", nargs="+", type=Path, help="Pilot log, then shard logs in chronological order")
    p.add_argument("--report", type=Path, required=True)
    p.add_argument("--baseline", type=Path)
    p.add_argument("--archive", type=Path, help="All observations, including full shapes where available")
    p.add_argument("--verify-hashes", action="store_true")
    args = p.parse_args()
    states = {}
    out = gzip.GzipFile(filename="", mode="wb", fileobj=args.archive.open("wb"), mtime=0) if args.archive else None
    for path in args.logs:
        opener = gzip.open if path.suffix == ".gz" else open
        with opener(path, "rt", encoding="utf-8-sig", errors="replace") as f:
            for line in f:
                match = re.search(r"NATIVESAT (TREE|WOOD) (\{.*\})", line)
                if not match:
                    continue
                event, r = match.group(1), json.loads(match.group(2))
                if out:
                    out.write((json.dumps(r, separators=(",", ":")) + "\n").encode("ascii"))
                species, width = r["variant"]
                key = f"{species}:{width}:{r['mode']}"
                s = states.setdefault(key, {"n": 0, "fullN": 0, "full": {}, "wood": {},
                    "metrics": {"full": initial_metric(), "wood": initial_metric()}, "status": "collecting"})
                if r["seq"] != s["n"] + 1 or s["status"] != "collecting":
                    raise ValueError(f"Out-of-order sample for {key}: {r['seq']}")
                full, wood = canonical(r["shape"], width)
                fresh = {}
                for name, value in (("full", full), ("wood", wood)):
                    if name == "full" and event == "WOOD":
                        continue
                    h, exact = r[name], digest(value)
                    if args.verify_hashes and js_hash(value) != h:
                        raise ValueError(f"JS hash mismatch: {key}/{r['seq']}/{name}")
                    if h in s[name] and s[name][h] != exact:
                        raise ValueError(f"Fingerprint collision: {key}/{name}")
                    fresh[name] = h not in s[name]
                    s[name][h] = exact
                s["n"] += 1
                if event == "TREE":
                    s["fullN"] += 1
                if s["n"] > 64:
                    for name, is_new in fresh.items():
                        m = s["metrics"][name]
                        if m["status"] == "saturated":
                            continue
                        m["window"] += 1
                        m["new"] += int(is_new)
                        if m["window"] >= target(m["round"], .95, .01):
                            if not m["new"]:
                                m["status"] = "saturated"
                            else:
                                m["round"] += 1
                                m["window"] = m["new"] = 0
                if event == "WOOD" and s["metrics"]["wood"]["status"] == "saturated":
                    s["status"] = "wood_saturated"
                elif s["n"] >= 2048:
                    s["status"] = "sample_limit"
    if out:
        out.close()
    report = {"criterion": {"confidence": .95, "unseenMass": .01, "discoverySamples": 64,
        "maxSamples": 2048, "note": "Full shapes are measured only in TREE samples; WOOD samples contain wood and roots only."},
        "jobs": {}}
    baseline = {}
    for key, s in sorted(states.items()):
        report["jobs"][key] = {k:v for k,v in s.items() if k not in ("full", "wood")}
        report["jobs"][key].update(uniqueFull=len(s["full"]), uniqueWood=len(s["wood"]))
        for m in report["jobs"][key]["metrics"].values():
            m["windowTarget"] = target(m["round"], .95, .01)
        baseline[key] = {"n":s["n"], "full":list(s["full"]), "wood":list(s["wood"]),
                         "metrics":s["metrics"], "status":s["status"]}
    report["allWoodSaturated"] = len(states) == 25 and all(s["status"] == "wood_saturated" for s in states.values())
    args.report.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    if args.baseline:
        args.baseline.write_text("export const baseline = " + json.dumps(baseline, separators=(",", ":")) + ";\n",
                                 encoding="utf-8")
    print(json.dumps({"jobs":len(states), "samples":sum(s["n"] for s in states.values()),
        "woodSaturated":sum(s["status"] == "wood_saturated" for s in states.values())}))


if __name__ == "__main__":
    main()
