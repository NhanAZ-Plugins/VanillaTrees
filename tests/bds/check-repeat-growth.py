"""Check same-plot BDS repeatability. Never compare against the plugin here."""
import argparse
from collections import Counter, defaultdict
import gzip
import hashlib
import json
from pathlib import Path
import re
import runpy
import statistics
import struct

from shape_codec import decode

HERE = Path(__file__).resolve().parent
METRIC = runpy.run_path(str(HERE / "evaluate-structure.py"))
VARIANTS = runpy.run_path(str(HERE / "archive-structure-run.py"))["VARIANTS"]


def seed(path):
    data = path.read_bytes()
    tag = b"\x04\x0a\x00RandomSeed"
    if data.count(tag) != 1:
        raise ValueError(f"Expected a unique RandomSeed long in {path}")
    return str(struct.unpack_from("<q", data, data.index(tag) + len(tag))[0])


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def extract(root, i):
    instance = root / f"shard-{i}/instances/oaktest"
    server = instance / "server"
    scripts = server / "behavior_packs/OakVerify/scripts"
    hashes = {key: sha(scripts / name) for key, name in
              [("repeat-growth.js", "main.js"), ("native-capture.js", "native-capture.js")]}
    records = defaultdict(list)
    with (instance / "logs/server.log").open(encoding="utf-8-sig") as stream:
        for line in stream:
            if "NATIVESAT " in line:
                event, payload = line.split("NATIVESAT ", 1)[1].split(" ", 1)
                records[event].append(json.loads(payload))
            version = re.search(r"\bVersion: ([\d.]+)", line)
            if version:
                records["version"].append(version[1])
    if records["ERROR"] or any(len(records[k]) != 1 for k in ("BEGIN", "DONE", "version")):
        raise ValueError(f"Shard {i} failed, incomplete, or used more than once")
    return {"version": records["version"][0], "world_seed": seed(server / "worlds/world/level.dat"),
            "bds_sha256": sha(server / "bedrock_server.exe"), "scripts_sha256": hashes,
            "begin": records["BEGIN"][0], "done": records["DONE"][0],
            "waves": records["WAVE"], "events": records["REPEAT"]}


def index(run):
    begin = run["begin"]
    rounds = begin["rounds"]
    expected = {(s, w, mode, r) for s, w in VARIANTS for r in range(rounds)
                for mode in (["meal"] if s.endswith("azalea") else ["meal", "natural"])}
    if rounds != 8 or [tuple(v) for v in begin["species"]] != VARIANTS:
        raise ValueError("Unexpected variant list or too few rounds")
    if run["done"]["wave"] != rounds * 2 or [w["wave"] for w in run["waves"]] != list(range(rounds * 2)):
        raise ValueError("Missing wave")
    result = {}
    for e in run["events"]:
        s, width = e["variant"]
        key = s, width, e["mode"], e["round"]
        i = VARIANTS.index((s, width))
        if (e["slot"], e["x"], e["y"], e["z"]) != (i, -60+40*(i//4), 100, -60+40*(i%4)):
            raise ValueError(f"Unexpected plot for {key}")
        if key in result or key not in expected or e["status"] not in ("tree", "rejected", "timeout"):
            raise ValueError(f"Unexpected or repeated observation {key}")
        if not begin["tick"] <= e["planted"] <= e["enabled"] < e["tick"] <= run["done"]["tick"]:
            raise ValueError(f"Invalid timing for {key}")
        if (e["mode"] == "natural" and e["attempts"]) or any(
                t <= e["enabled"] or t > e["tick"] for t in e["attempts"]):
            raise ValueError(f"Invalid pulse timing for {key}")
        if e["status"] == "tree":
            cells = list(decode(e["shape"]))
            if e["boundary"] or not e["logs"] or sum(c[3] == "l" for c in cells) != e["logs"]:
                raise ValueError(f"Invalid capture for {key}")
            if len({c[:3] for c in cells}) != len(cells):
                raise ValueError(f"Duplicate coordinate for {key}")
            if any(not (-18 < x < 18 and -8 < y < 51 and -18 < z < 18) for x,y,z,_,_ in cells):
                raise ValueError(f"Out of bounds capture for {key}")
        result[key] = e
    if set(result) != expected:
        raise ValueError("Incomplete set of attempted plots")
    return result


def compare(runs):
    if len(runs) != 2 or any(runs[0][k] != runs[1][k] for k in
                            ("world_seed", "version", "bds_sha256", "scripts_sha256", "begin")):
        raise ValueError("Two matching BDS installations and starting conditions required")
    left, right = map(index, runs)
    counts = defaultdict(Counter)
    paired = defaultdict(list)
    draws = defaultdict(lambda: [set(), set()])
    for key, a in sorted(left.items()):
        b = right[key]
        group = ":".join(map(str, key[:3]))
        row = counts[group]
        row["scheduled"] += 1
        row["same_plant_and_enable_tick"] += int(all(a[k] == b[k] for k in ("planted", "enabled")))
        for i, e in enumerate((a,b)):
            row[f"{'AB'[i]}_{e['status']}"] += 1
            if e["status"] == "tree":
                draws[group][i].add(METRIC["transform"](list(decode(e["shape"])), key[1], 0, "geometry"))
        if a["status"] != "tree" or b["status"] != "tree":
            continue
        same = all(a[k] == b[k] for k in ("planted", "enabled", "attempts", "tick"))
        row["paired_growth"] += 1
        row["same_observed_timing"] += int(same)
        for metric in ("wood", "geometry", "full"):
            x, y = [METRIC["transform"](list(decode(e["shape"])), key[1], 0, metric) for e in (a,b)]
            row[metric + "_exact"] += int(x == y)
            if metric == "geometry":
                row["same_timing_geometry_exact"] += int(same and x == y)
                other = list(decode(b["shape"]))
                turns = [METRIC["transform"](other, key[1], t, "geometry") for t in range(8)]
                score = METRIC["nearest"](x, turns)
                row["geometry_exact_with_symmetry"] += int(score == 1.0)
                paired[group].append(score)
    total = Counter()
    for group, row in counts.items():
        total.update(row)
        row["A_distinct_geometry"], row["B_distinct_geometry"] = map(len, draws[group])
        if paired[group]:
            row["paired_geometry_mean_with_symmetry"] = round(statistics.mean(paired[group]), 6)
    if paired:
        total["paired_geometry_mean_with_symmetry"] = round(
            statistics.mean(score for scores in paired.values() for score in scores), 6)
    return {"bds": runs[0]["version"], "seed": runs[0]["world_seed"],
            "method": "Two Suite servers initialized from the same GameTest level.dat. One fixed plot "
                      "per variant, 8 rounds per mode. Compare equal plot, round and mode in the original "
                      "orientation unless marked with_symmetry. Symmetries compare only the same pair. "
                      "Full retains captured kinds and axes, not every Minecraft state. "
                      "Timing includes plant, enable, attempted pulses and first observed growth, "
                      "not internal random draws or successful item consumption. Natural uses speed 400. "
                      "This is a development replay diagnostic, not a plugin score or a holdout.",
            "totals": total, "groups": counts}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("archive", type=Path)
    p.add_argument("report", type=Path)
    p.add_argument("--capture", type=Path, help="Read two finished Suite shards and create a new archive")
    args = p.parse_args()
    if args.archive.resolve() == args.report.resolve():
        p.error("Use separate archive and report files")
    if args.capture:
        if args.archive.exists():
            p.error("Choose a new archive")
        runs = [extract(args.capture, i) for i in range(2)]
        template = HERE / "gametest-level.dat"
        if any(r["world_seed"] != seed(template) for r in runs):
            raise ValueError("Saved seed differs from the template")
        record = {"template_sha256": sha(template), "runner_sha256": sha(args.capture / "oakverify.exe"),
                  "runs": runs}
    else:
        record = json.loads(gzip.decompress(args.archive.read_bytes()))
    result = compare(record["runs"])
    if args.capture:
        data = json.dumps(record, separators=(",", ":")).encode()
        args.archive.write_bytes(gzip.compress(data, mtime=0))
    result["archive_sha256"] = sha(args.archive)
    args.report.write_text(json.dumps(result, indent=2, sort_keys=True) + "\n", encoding="utf-8")
    print(json.dumps(result["totals"], sort_keys=True))


if __name__ == "__main__":
    main()
