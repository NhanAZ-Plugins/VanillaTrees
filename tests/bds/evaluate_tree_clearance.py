"""Compare explicit feature clearance predictions with independent BDS placements."""
import argparse
import json
from pathlib import Path
import subprocess

from paired_diff import ROOT

FEATURES = {'oak_tree_feature':('oak',1), 'birch_tree_feature':('birch',1),
            'spruce_tree_feature':('spruce',1), 'jungle_tree_feature':('jungle',1),
            'mega_jungle_tree_feature':('jungle',2), 'mega_spruce_tree_feature':('spruce',2),
            'mega_pine_tree_feature':('spruce',2), 'cherry_tree_feature':('cherry',1),
            'pale_oak_tree_feature':('pale_oak',2)}


def evaluate(path, count):
    bds = json.loads(path.read_text(encoding='utf-8'))['results']
    groups = [(f,c) for f,cases in sorted(bds.items()) if f in FEATURES for c in sorted(cases)]
    req = [dict(species=FEATURES[f][0],width=FEATURES[f][1],case=c,seed=i)
           for f,c in groups for i in range(count)]
    p = subprocess.run(['php','tests/feature-clearance.php'],cwd=ROOT,
                       input=''.join(json.dumps(r)+'\n' for r in req),capture_output=True,
                       text=True,encoding='utf-8',check=True)
    rows = list(map(json.loads,p.stdout.splitlines()))
    if len(rows) != len(req): raise ValueError('Incomplete clearance predictions')
    result = {}
    for n,(f,c) in enumerate(groups):
        pred = rows[n*count:(n+1)*count]
        result.setdefault(f,{})[c] = {'bds_samples':bds[f][c]['samples'],
            'bds_placed':bds[f][c]['place_returned_true'], 'plugin_samples':count,
            'clearance_allowed':sum(r['allowed'] for r in pred)}
    return {'scope':'BDS RNG is uncontrolled. Plugin counts cover the clearance check and soil only. '
            'Other placement failures may still occur. These are independent samples.', 'results':result}


if __name__ == '__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('capture',type=Path);p.add_argument('output',type=Path);p.add_argument('--count',type=int,default=256)
    a=p.parse_args()
    if not 1 <= a.count <= 4096: p.error('count must be 1..4096')
    a.output.write_text(json.dumps(evaluate(a.capture,a.count),indent=2)+'\n',encoding='utf-8')
