"""Evaluate fixed second-candidate offsets on an independent forest trace."""
import argparse
from collections import Counter, defaultdict
import json
from pathlib import Path

HYPOTHESIS = {'birch_forest': 1, 'flower_forest': 0, 'taiga': 0}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('trace', type=Path)
    p.add_argument('output', type=Path)
    a = p.parse_args()
    data = json.loads(a.trace.read_text(encoding='utf8'))
    groups = defaultdict(Counter)
    for row in data['traces']:
        biome, t = row['biome'], row['trace']
        if biome not in HYPOTHESIS or not t['first_wood_match'] or not t['first_leaf_distance']:
            continue
        if t['first_leaf_distance'][0] > 2: continue
        g = groups[biome]
        g['eligible_first_candidates'] += 1
        offsets = {m['offset'] - t['after_shape'] for m in t['next_matches']}
        for d in range(25): g[f'match_at_{d}'] += d in offsets
        g['hypothesis_matches'] += HYPOTHESIS[biome] in offsets
    report = {'scope': 'Conditional on an observed first candidate matching position, species, wood and '
              'at least all but two predicted leaves. Second matches require position, species, wood and '
              'the same leaf criterion. Missing inferred anchors can hide real matches. Other offsets '
              'are controls. This is not a complete placement or RNG proof.',
              'hypothesis': HYPOTHESIS, 'groups': {k: dict(v) for k,v in sorted(groups.items())}}
    a.output.write_text(json.dumps(report, indent=2)+'\n', encoding='utf8')
    print(json.dumps({k: [v['hypothesis_matches'],v['eligible_first_candidates']]
                      for k,v in groups.items()}, sort_keys=True))


if __name__ == '__main__': main()
