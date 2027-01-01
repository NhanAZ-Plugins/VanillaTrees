"""Compare terrain-dependent mangrove placement rates with controlled BDS probes."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import statistics
import subprocess

from paired_diff import ROOT


def evaluate(path, count):
    with gzip.open(path, 'rt', encoding='utf-8') as f: rows = list(map(json.loads, f))
    groups = defaultdict(list)
    for r in rows: groups[r['feature'],r['case']].append(r)
    requests = [(feature,case,seed) for feature,case in sorted(groups) for seed in range(count)]
    p = subprocess.run(['php','tests/mangrove-terrain-generate.php'], cwd=ROOT,
                       input=''.join(json.dumps(dict(case=c,seed=s,tall=f.startswith('tall_')))+'\n'
                                     for f,c,s in requests), capture_output=True, text=True, encoding='utf-8', check=True)
    predictions = list(map(json.loads, p.stdout.splitlines()))
    if len(predictions) != len(requests): raise ValueError('Incomplete plugin output')
    ours = defaultdict(list)
    for (feature,case,_), row in zip(requests, predictions): ours[feature,case].append(row)
    result = {}
    for (feature,case), bds in sorted(groups.items()):
        plugin = ours[feature,case]
        successes = [r for r in plugin if r['placed']]
        def avg(values): return round(statistics.mean(values),2) if values else None
        result.setdefault(feature,{})[case] = {
            'bds_samples':len(bds), 'bds_placed':sum(r['placed'] for r in bds),
            'plugin_samples':len(plugin), 'plugin_placed':len(successes),
            'bds_mean_logs':avg([r['counts'].get('minecraft:mangrove_log',0) for r in bds if r['placed']]),
            'plugin_mean_logs':avg([r['counts'].get('l',0) for r in successes]),
            'bds_mean_roots':avg([r['counts'].get('minecraft:mangrove_roots',0)+
                                  r['counts'].get('minecraft:muddy_mangrove_roots',0) for r in bds if r['placed']]),
            'plugin_mean_roots':avg([r['counts'].get('r',0)+r['counts'].get('m',0) for r in successes])}
    return {'scope':'Independent RNG samples on controlled terrain. Rates and block counts are diagnostic. '
            'These measurements do not establish matching shapes or random streams.', 'results':result}


if __name__ == '__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('samples',type=Path); p.add_argument('output',type=Path); p.add_argument('--count',type=int,default=256)
    a=p.parse_args()
    if not 1 <= a.count <= 4096: p.error('count must be 1..4096')
    a.output.write_text(json.dumps(evaluate(a.samples,a.count),indent=2)+'\n',encoding='utf-8')
