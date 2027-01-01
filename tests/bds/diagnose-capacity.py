"""Check whether the archived 128-candidate design can certify both growth modes.

All calculations use the existing geometry transformations. This is a diagnostic
on fixed BDS samples. It neither selects generators nor modifies their scores.

Assign every target to its nearest candidate. In a cluster of size m > 1,
adding the pairwise triangle inequalities gives

    (m - 1) sum_i distance(i, center) >= sum_{i<j} distance(i, j).

Let a_i(m) be half the average of i's m-1 *closest* other target distances,
and a_i(1) = 0. The cluster's total distance is at least sum_i a_i(m).
Adding lambda/m per member charges lambda per occupied cluster. For any
nonnegative lambda and at most K clusters, the total distance is at least

    sum_i min_m (a_i(m) + lambda/m) - lambda*K.

Jaccard distance on the orbits of a group of isometries obeys the triangle
inequality. The eight horizontal transforms act this way on geometry tokens,
including the evaluator's unchanged treatment of vine masks.
"""
import argparse
import gzip
import json
import runpy
from pathlib import Path


HERE = Path(__file__).resolve().parent
RUNS = HERE / "runs"
METRIC = runpy.run_path(str(HERE / "evaluate-structure.py"))
SCALE = 10**9
K = 128
PROCEDURAL = "2026-12-31-procedural"


def encode(shape, width, ids):
    """Exact set representation. All eight orientations share the token IDs."""
    masks = []
    for turn in range(8):
        mask = 0
        for token in METRIC["transform"](shape, width, turn, "geometry"):
            mask |= 1 << ids.setdefault(token, len(ids))
        masks.append(mask)
    if not masks[0]:
        raise ValueError("Empty geometry")
    return tuple(masks)


def intersection(a, turns):
    # All orientations have the same cardinality. Maximizing intersection
    # therefore also maximizes Jaccard similarity.
    return max((a & b).bit_count() for b in turns)


def distances(targets):
    """Return lower approximations, scaled by SCALE and rounded down."""
    rows = [[] for _ in targets]
    sizes = [turns[0].bit_count() for turns in targets]
    for i, turns in enumerate(targets):
        for j in range(i):
            common = intersection(turns[0], targets[j])
            union = sizes[i] + sizes[j] - common
            loss = (union - common) * SCALE // union
            rows[i].append(loss)
            rows[j].append(loss)
    return rows


def bound(rows, k):
    """Find a valid certificate. The search need not find the optimal lambda."""
    n = len(rows)
    if not n or k < 1 or any(len(row) != n - 1 for row in rows):
        raise ValueError("Invalid candidate count or distance rows")
    if k >= n:
        return 1.0, 0
    costs = []
    for row in rows:
        total = 0
        cost = [0]
        for count, distance in enumerate(sorted(row), 1):
            total += distance
            cost.append(total // (2 * count))
        costs.append(cost)
    best, witness = 0, 0
    lo, hi = 0, SCALE
    for _ in range(24):
        price = (lo + hi) // 2
        penalties = [price // m for m in range(1, n + 1)]
        lower = -k * price
        clusters = 0.0
        for cost in costs:
            choices = [a + b for a, b in zip(cost, penalties)]
            minimum = min(choices)
            lower += minimum
            # Floating point only guides search. The proof uses integers.
            clusters += 1 / (1 + choices.index(minimum))
        if lower > best:
            best, witness = lower, price
        if clusters > k:
            lo = price
        else:
            hi = price
    return (SCALE - best // n) / SCALE, witness


def archive(path):
    with gzip.open(path, "rt", encoding="utf-8-sig") as f:
        yield from map(json.loads, f)


def source(run, variant, mode):
    if run != PROCEDURAL:
        return RUNS / run / "bds.jsonl.gz"
    # Follow prepare-structure-evaluation.py. Acacia, mega spruce, dark oak
    # and mangrove now have separate reports in current-structure-summary.
    if variant in ("jungle:1", "jungle:2") and mode == "meal":
        return RUNS / "2026-12-31-clean-meal/clean-meal.jsonl.gz"
    return RUNS / "2026-12-31-cherry/bds-events.jsonl.gz"


def geometry_summary(targets, candidates):
    """Compute the original geometry summary using bit sets."""
    sizes = [turns[0].bit_count() for turns in candidates]
    values = []
    for turns in targets:
        size = turns[0].bit_count()
        best = 0.0
        for other, other_size in zip(candidates, sizes):
            if min(size, other_size) <= best * max(size, other_size):
                continue
            common = intersection(turns[0], other)
            best = max(best, common / (size + other_size - common))
        values.append(best)
    return METRIC["summarize"](values)


def check_score(targets, candidates, expected):
    """Reproduce mean, lower percentile and exact count before using an archive."""
    actual = geometry_summary(targets, candidates)
    if actual != expected:
        raise ValueError(f"Archive does not reproduce geometry. Got {actual}, expected {expected}")


def audit(variant, modes):
    species, width_text = variant.split(":")
    width = int(width_text)
    reports = {m["source"] for m in modes.values()}
    if len(reports) != 1:
        raise ValueError(f"No shared plugin source for {variant}")
    report = RUNS / reports.pop()
    recorded = json.loads(report.read_text(encoding="utf-8-sig"))["results"]
    run = report.parent.name
    plugin = report.with_name("plugin-shapes.jsonl.gz")
    if not plugin.exists():
        plugin = report.with_name("plugin.jsonl.gz")
    ids = {}
    candidates = []
    for row in archive(plugin):
        if row["variant"] != [species, width]:
            continue
        shape = row["shape"]
        if run == PROCEDURAL:
            for cell in shape:
                if cell[3] == "v":
                    cell[4] = "_"
        candidates.append(encode(shape, width, ids))
    if len(candidates) != K:
        raise ValueError(f"Unexpected plugin count for {variant}")
    targets = []
    sources = {}
    for mode, info in sorted(modes.items()):
        path = source(run, variant, mode)
        sources[mode] = path.relative_to(HERE).as_posix()
        group = []
        for row in archive(path):
            if row["group"] != "structures" or row["event"] != "TREE":
                continue
            d = row["data"]
            if d["variant"] != [species, width] or d["mode"] != mode:
                continue
            cells = list(METRIC["decode"](d["shape"]))
            if run == PROCEDURAL and any(k == "v" and a != "_" for _, _, _, k, a in cells):
                raise ValueError(f"Expected historical vine representation in {path}")
            group.append(encode(cells, width, ids))
        if len(group) != K or info["bds_samples"] != K or info["plugin_samples"] != K:
            raise ValueError(f"Unexpected counts for {variant} {mode}")
        if recorded[f"{variant}:{mode}"]["geometry"] != info["geometry"]:
            raise ValueError(f"Stale summary for {variant} {mode}")
        check_score(group, candidates, info["geometry"])
        targets.extend(group)
    upper, price = bound(distances(targets), K)
    distinct = len({min(turns) for turns in targets})
    return {
        "bds": sources, "runtime": plugin.relative_to(HERE).as_posix(),
        "historical_vine_projection": run == PROCEDURAL,
        "geometry_reproduced": True, "targets": len(targets),
        "distinct_target_geometries": distinct,
        "lambda_scaled": price, "pooled_similarity_upper_bound": upper,
        "rules_out_99_percent": upper < 0.99,
        "rules_out_exact_match_for_all": distinct > K,
    }


def main():
    p = argparse.ArgumentParser()
    p.add_argument("output", type=Path)
    args = p.parse_args()
    summary = json.loads((HERE / "current-structure-summary.json").read_text(encoding="utf-8-sig"))
    variants = summary["variants"]
    if len(variants) != 14 or sum(map(len, variants.values())) != 26:
        raise ValueError("Expected 14 variants and 26 groups")
    results = {v: audit(v, modes) for v, modes in sorted(variants.items())}
    report = {
        "scope": "Fixed archived BDS targets, one shared pool of 128 candidate geometries per variant. "
                 "Modes weighted equally. Each source reproduces the archived geometry mean, p05 and "
                 "exact count. Historical procedural inputs are reconstructed following "
                 "prepare-structure-evaluation.py. Paths are relative to tests/bds.",
        "interpretation": "An upper bound below 0.99 rules out both modes reaching 0.99 together "
                          "on these targets. Other bounds do not prove feasibility. Single-mode "
                          "azaleas have as many targets as candidates. These are not population "
                          "limits, plugin scores or seed-paired results.",
        "shared_candidates": K, "scale": SCALE,
        "results": results,
    }
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
