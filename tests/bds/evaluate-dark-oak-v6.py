"""Evaluate the frozen dark-oak vine hypotheses on a BDS capture."""
import argparse
import collections
import gzip
import json
import math
from pathlib import Path
import random
from shape_codec import decode


def wilson(k, n):
    if not n:
        return None
    z = 1.959963984540054
    p = k / n
    center = (p + z*z/(2*n)) / (1 + z*z/n)
    margin = z * math.sqrt(p*(1-p)/n + z*z/(4*n*n)) / (1 + z*z/n)
    return [round(center-margin, 5), round(center+margin, 5)]


def summarize(events):
    statuses = collections.Counter(e['status'] for e in events)
    trees = [e for e in events if e['status'] == 'tree']
    vines = [sum(kind == 'v' for _, _, _, kind, _ in decode(e['shape'])) for e in trees]
    n, k = len(vines), sum(v > 0 for v in vines)
    def ll(p):
        return k*math.log(p) + (n-k)*math.log1p(-p)
    # Plot reuse within a round can correlate samples. Resample whole rounds as a sensitivity check.
    rounds = collections.defaultdict(list)
    for e, v in zip(trees, vines):
        rounds[e['round']].append(v > 0)
    groups = list(rounds.values())
    rng = random.Random(936135)
    boot = []
    if groups:
        for _ in range(5000):
            sample = [v for _ in groups for v in rng.choice(groups)]
            boot.append(sum(sample)/len(sample))
        boot.sort()
    return {'attempts': len(events), 'statuses': dict(statuses), 'trees': n, 'with_vines': k,
            'fraction': round(k/n, 5) if n else None, 'wilson_95': wilson(k, n),
            'round_bootstrap_95': [round(boot[124], 5), round(boot[4874], 5)] if boot else None,
            'mean_vine_blocks_if_present': round(sum(vines)/k, 3) if k else None,
            'log_likelihood_candidate_minus_baseline': round(ll(1/6)-ll(1/12), 4) if n else None}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('capture', type=Path)
    parser.add_argument('report', type=Path)
    args = parser.parse_args()
    with gzip.open(args.capture, 'rt', encoding='utf-8') as f:
        events = [json.loads(line) for line in f]
    if len(events) != 512 or len({(e['mode'], e['round'], e['slot']) for e in events}) != 512:
        raise ValueError('Incomplete or duplicated capture')
    report = {'scope': 'Independent BDS growth on flat grass. Vine presence is a proxy for the selected feature, '
                       'conditional on successful capture; feature probability and attachment success can differ.',
              'hypotheses': {'baseline': '1/12', 'candidate': '1/6'},
              'pooled': summarize(events),
              'by_mode': {mode: summarize([e for e in events if e['mode'] == mode]) for mode in ('natural', 'meal')}}
    args.report.write_text(json.dumps(report, indent=2) + '\n', encoding='utf-8')
    print(json.dumps(report, indent=2))


if __name__ == '__main__':
    main()
