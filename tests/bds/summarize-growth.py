"""Summarize BDS growth probes without treating forced placement as a placement test."""
import argparse
import json
import statistics
from pathlib import Path


def events(path, kind):
    with path.open(encoding="utf-8", errors="replace") as stream:
        for line in stream:
            marker = f"NATIVESAT {kind} "
            if marker in line:
                yield json.loads(line.split(marker, 1)[1])


def main():
    p = argparse.ArgumentParser()
    p.add_argument("growth", type=Path)
    p.add_argument("mangrove", type=Path)
    p.add_argument("neighbors", type=Path)
    p.add_argument("timing", type=Path)
    p.add_argument("output", type=Path)
    p.add_argument("--extra-timing", type=Path, action="append", default=[])
    p.add_argument("--normal-log", type=Path)
    p.add_argument("--propagule-log", type=Path)
    p.add_argument("--stage-log", type=Path)
    p.add_argument("--carpet-log", type=Path)
    args = p.parse_args()
    growth = [r for r in events(args.growth, "GROWTH") if r["s"] != "mangrove"]
    growth.extend(events(args.mangrove, "GROWTH"))
    neighbors = list(events(args.neighbors, "GROWTH"))
    times = {}
    for path in [args.timing, *args.extra_timing]:
        for wave in events(path, "TIME"):
            speed = str(wave["speed"])
            for sample in wave["results"]:
                times.setdefault(speed, {}).setdefault(sample["s"], []).append(sample["elapsed"])
    stats = {}
    for speed, species_times in times.items():
        stats[speed] = {}
        for species, values in species_times.items():
            observed = [v for v in values if v is not None]
            stats[speed][species] = {"ticks": values, "medianTicks": statistics.median(observed) if observed else None,
                                    "censored": len(values) - len(observed)}
    report = {"bds": "1.26.71.1", "growth": growth, "neighbors": neighbors,
              "timing": {"pollIntervalTicks": 20, "resultsByRandomTickSpeed": stats},
              "notes": ["Blocks were placed by script. valid records the initial block type, not legal player placement.",
                        "Bone meal was dispensed with random ticks disabled. grown counts observed tree growth.",
                        "Mangrove growth may leave air at the original position. Its results were checked with meal consumption.",
                        "Neighbor tests used one adjacent block at the specified horizontal distance.",
                        "Timing is accelerated and sampled every 20 server ticks. Normal-speed duration is not measured."]}
    if args.normal_log:
        checkpoints = list(events(args.normal_log, "HEARTBEAT"))
        if checkpoints:
            report["timing"]["normalSpeedStopped"] = {
                "lastCheckpoint": checkpoints[-1], "plots": 20,
                "note": "Stopped before all plots grew. Counts are from the last checkpoint, not the stop time."}
    for label, path, event in [("propagule", args.propagule_log, "PROPAGULE"),
                               ("saplingStage", args.stage_log, "SAPLING_STAGE"),
                               ("paleMossCarpet", args.carpet_log, "CARPET")]:
        if path:
            report[label] = list(events(path, event))
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
