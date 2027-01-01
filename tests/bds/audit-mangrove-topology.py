"""Compare mangrove root, trunk and crown topology across independent draws.

The archived samples have already been inspected and are exploratory evidence.
"""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import statistics
import subprocess

from shape_codec import decode

ROOT = Path(__file__).resolve().parents[2]
DATA = ROOT / 'tests/bds/runs/2026-12-31-feature-streams'


def features(shape):
    if not shape:
        return None
    wood = {(x,y,z) for x,y,z,k,a in shape if k == 'l'}
    if not wood:
        return None
    trunk = {(x,y,z) for x,y,z in wood if x == 0 and z == 0}
    lift = min(y for x,y,z in trunk)
    height = len(trunk)
    roots = {(x,y,z) for x,y,z,k,a in shape if k in 'rm'}
    leaves = {(x,y,z) for x,y,z,k,a in shape if k in 'fabcoy'}
    branch = wood-trunk
    return dict(lift=lift, trunk=height, branch_logs=len(wood-trunk), roots=len(roots),
        diagonal_branch_logs=sum(x != 0 and z != 0 for x,y,z in branch),
        horizontal_logs=sum(k == 'l' and a in ('x','z') for x,y,z,k,a in shape),
        trunk_gaps=max(y for x,y,z in trunk)-lift+1-height,
        branch_below_trunk=sum(y < lift for x,y,z in branch),
        roots_below_origin=sum(y < 0 for x,y,z in roots),
        root_radius=max((max(abs(x),abs(z)) for x,y,z in roots),default=0),
        branch_radius=max((max(abs(x),abs(z)) for x,y,z in wood-trunk),default=0),
        leaves=len(leaves), leaf_below_trunk=sum(y < lift for x,y,z in leaves),
        vines=sum(k == 'v' for x,y,z,k,a in shape), propagules=sum(k == 's' for x,y,z,k,a in shape))


def summarize(rows):
    groups = defaultdict(list)
    for row in rows:
        groups['tall' if row['lift'] >= 5 else 'regular'].append(row)
    return {form:{'n':len(values), 'means':{k:round(statistics.mean(r[k] for r in values),3)
              for k in values[0]}, 'lifts':dict(sorted(Counter(r['lift'] for r in values).items()))}
            for form,values in sorted(groups.items())}


def main():
    p = argparse.ArgumentParser(description=__doc__); p.add_argument('output',type=Path)
    p.add_argument('--count',type=int,default=1024)
    p.add_argument('--reference',type=Path,default=ROOT/'tests/bds/saturation-samples.jsonl.gz')
    a = p.parse_args()
    if not 2 <= a.count <= 4096:
        p.error('count must be 2..4096')
    with gzip.open(DATA/'sapling-holdout-v5.json.gz','rt',encoding='utf-8-sig') as f:
        bds = [features(list(decode(e['shape']))) for run in json.load(f)['runs'] for e in run['events']
               if e.get('status') == 'tree' and e['variant'] == ['mangrove',1]]
    reference = []
    with gzip.open(a.reference,'rt',encoding='utf-8-sig') as f:
        for line in f:
            row = json.loads(line)
            e = row.get('data',row)
            if e['variant'] == ['mangrove',1]:
                reference.append(features(list(decode(e['shape']))))
    proc = subprocess.Popen(['php','tests/sapling-shapes.php','mangrove','1',str(a.count),
                             'mangrove-topology-audit-v1'],cwd=ROOT,stdout=subprocess.PIPE,
                            text=True,encoding='utf-8')
    plugin = [features(json.loads(line)['shape']) for line in proc.stdout]
    if proc.wait():
        raise RuntimeError('Plugin generator failed')
    result = {'scope':__doc__, 'bds_v5':summarize([r for r in bds if r]),
              'bds_reference':summarize([r for r in reference if r]),
              'plugin':summarize([r for r in plugin if r]), 'plugin_failed':sum(r is None for r in plugin)}
    a.output.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8'); print(json.dumps(result))


if __name__ == '__main__':
    main()
