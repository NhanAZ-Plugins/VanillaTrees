"""Estimate an approximate Axolotl-PM tick probability from accelerated BDS runs."""
import argparse
import json
import math
from pathlib import Path


def main():
    p = argparse.ArgumentParser()
    p.add_argument("report", type=Path)
    p.add_argument("output", type=Path)
    args = p.parse_args()
    times = json.loads(args.report.read_text(encoding="utf-8"))["timing"]["resultsByRandomTickSpeed"]

    def fit(species, stages, group):
        intervals = [(max(0, tick - 20) * int(speed) / 20, tick * int(speed) / 20)
                     for speed, rows in times.items() for name in species
                     for tick in rows[name]["ticks"] if tick is not None]

        def survival(seconds, rate):
            x = seconds * rate
            return (math.exp(-x) * (1 + x if stages == 2 else 1)) ** group

        def loss(rate):
            return -sum(math.log(max(1e-300, survival(a, rate) - survival(b, rate))) for a, b in intervals)

        score, rate = min((loss(10 ** (-5 + i / 1000)), 10 ** (-5 + i / 1000)) for i in range(3001))
        return {"samples": len(intervals), "stages": stages, "group": group, "ratePerSecond": rate,
                "approximatePmProbability": rate / (60 / 4096), "negativeLogLikelihood": score}

    singles = ["oak", "spruce", "birch", "jungle", "acacia", "cherry", "poplar"]
    report = {"assumptions": [
        "Random tick speed scales linearly with elapsed time.",
        "Each sapling has independent exponential stage waits; a 2x2 group has four triggers.",
        "Axolotl-PM selects three blocks per nonempty subchunk per tick at its default setting.",
        "Observations are interval censored at 20 ticks. The fit is an approximation, not a BDS implementation."],
        "singleSaplings": fit(singles, 2, 1),
        "twoByTwoGroups": fit(["dark_oak", "pale_oak"], 2, 4),
        "mangrove": fit(["mangrove"], 1, 1)}
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
