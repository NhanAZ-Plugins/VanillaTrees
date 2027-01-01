"""Measure fixed draw offsets for first-candidate cherry and pale oak trees."""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import statistics
import subprocess

from paired_diff import ROOT, compare


def evaluate(path, max_offset):
    with gzip.open(path, 'rt', encoding='utf-8') as f:
        rows = [r for r in map(json.loads, f) if r['variant'][0] in ('cherry', 'pale_oak')]
    requests = []
    for r in rows:
        x, _, z = r['plot']
        for offset in range(max_offset + 1):
            requests.append(dict(species=r['variant'][0], world_seed=r['world_seed'],
                                 chunk_x=x//16, chunk_z=z//16, x=x, z=z, offset=offset))
    p = subprocess.run(['php', 'tests/first-scatter-prediction.php'], cwd=ROOT,
                       input=''.join(json.dumps(r)+'\n' for r in requests), capture_output=True,
                       text=True, encoding='utf-8', check=True)
    predictions = list(map(json.loads, p.stdout.splitlines()))
    if len(predictions) != len(requests): raise ValueError('Incomplete predictions')
    groups = defaultdict(list)
    for request, shape, row in zip(requests, predictions, (r for r in rows for _ in range(max_offset+1))):
        if shape is None: continue
        target = [c for c in row['shape'] if c[3] in ('l','f')]
        score = compare(target, shape, row['plot'])
        groups[request['species'], request['offset']].append(score)
    return {f'{s}:{o}': {'samples':len(v), 'mean_jaccard':round(statistics.mean(x['jaccard'] for x in v), 4),
                         'exact':sum(x['first_difference'] is None for x in v)}
            for (s,o),v in sorted(groups.items())}


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('components', type=Path, nargs='+')
    p.add_argument('--max-offset', type=int, default=8)
    p.add_argument('--output', type=Path, required=True)
    args = p.parse_args()
    if not 0 <= args.max_offset <= 32: p.error('max-offset must be 0..32')
    result = {'scope':'Each offset is fixed across all trees. Only first-candidate anchors are included. '
              'These inferred anchors exclude later candidates and decorations. Compare on separate seeds before adoption.',
              'datasets':{str(path):evaluate(path,args.max_offset) for path in args.components}}
    args.output.write_text(json.dumps(result, indent=2)+'\n', encoding='utf-8')
