"""Diagnose first-attempt mangrove shapes using a fixed trunk-base alignment."""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import statistics
import subprocess

from paired_diff import ROOT, compare


def normalized(shape, dy=0):
    return [(x,y+dy,z,'r' if k == 'm' else k, '_') for x,y,z,k,_ in shape if k in ('l','f','r','m')]


def evaluate(path):
    with gzip.open(path, 'rt', encoding='utf-8') as stream:
        rows = [r for r in map(json.loads, stream) if r['variant'][0] == 'mangrove']
    requests = [dict(world_seed=r['world_seed'], chunk_x=r['plot'][0]//16,
                     chunk_z=r['plot'][2]//16, x=r['plot'][0], z=r['plot'][2]) for r in rows]
    p = subprocess.run(['php','tests/mangrove-first-prediction.php'], cwd=ROOT,
                       input=''.join(json.dumps(r)+'\n' for r in requests), capture_output=True,
                       text=True, encoding='utf-8', check=True)
    predictions = list(map(json.loads, p.stdout.splitlines()))
    if len(predictions) != len(rows): raise ValueError('Incomplete prediction')
    results, groups = [], defaultdict(list)
    for row, matches in zip(rows, predictions):
        first = [m for m in matches if m['index'] == 0]
        item = {'world_seed':row['world_seed'], 'plot':row['plot'],
                'candidate_rules':[{k:v for k,v in m.items() if k != 'shape'} for m in matches]}
        if len(first) == 1:
            m = first[0]
            target = normalized(row['shape'])
            shape = m.get('shape')
            if shape and any(c[3] == 'l' for c in shape):
                # The inferred root minimum is unreliable on slopes. Align the lowest wood,
                # a single deterministic translation applied to the entire predicted tree.
                dy = min(c[1] for c in target if c[3] == 'l') - min(c[1] for c in shape if c[3] == 'l')
                score = compare(target, normalized(shape, dy), row['plot'])
                item.update(rule=m['rule'], tall=m['tall'], vertical_alignment=dy, **score)
                groups[m['rule']].append(score)
            else: item['prediction_failed'] = True
        results.append(item)
    summary = {rule:{'samples':len(scores), 'mean_jaccard':round(statistics.mean(s['jaccard'] for s in scores),4),
                     'category_mean':{c:round(statistics.mean(s['categories'][c] for s in scores if c in s['categories']),4)
                                      for c in sorted({c for s in scores for c in s['categories']})}}
               for rule,scores in sorted(groups.items())}
    return {'scope':'Inferred isolated BDS trees at first candidate only. Lowest wood is aligned vertically. '
            'Root material is merged, decorations excluded. This is a geometry diagnostic, not seed parity.',
            'anchors':len(rows), 'summary':summary, 'results':results}


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('components', type=Path); p.add_argument('output', type=Path)
    args = p.parse_args()
    args.output.write_text(json.dumps(evaluate(args.components), indent=2)+'\n', encoding='utf-8')
