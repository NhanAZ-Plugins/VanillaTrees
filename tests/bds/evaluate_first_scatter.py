"""Measure first-candidate predictions against inferred BDS anchors without offset search."""
import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import statistics
import subprocess

from paired_diff import ROOT,compare


def evaluate(paths):
    rows=[]
    for path in paths:
        with gzip.open(path,'rt',encoding='utf-8') as f:
            rows.extend(r for r in map(json.loads,f) if r['variant'][0] in ('cherry','pale_oak'))
    req=[{'species':r['variant'][0],'world_seed':r['world_seed'],'x':r['plot'][0],'z':r['plot'][2],
          'chunk_x':r['plot'][0]//16,'chunk_z':r['plot'][2]//16} for r in rows]
    p=subprocess.run(['php','tests/first-scatter-prediction.php'],cwd=ROOT,
                     input=''.join(json.dumps(r)+'\n' for r in req),text=True,encoding='utf-8',
                     capture_output=True,check=True)
    shapes=[json.loads(l) for l in p.stdout.splitlines()]
    if len(shapes)!=len(rows):raise ValueError('Incomplete predictions')
    results=[];groups=defaultdict(list)
    for r,shape in zip(rows,shapes):
        if shape is None: continue
        target=[c for c in r['shape'] if c[3] in ('l','f')]
        score=compare(target,shape,r['plot'])
        result={'species':r['variant'][0],'world_seed':r['world_seed'],'plot':r['plot'],**score}
        results.append(result);groups[r['variant'][0]].append(score)
    summary={s:{'first_candidates':len(v),'mean_jaccard':round(statistics.mean(r['jaccard'] for r in v),4),
                'wood_mean':round(statistics.mean(r['categories'].get('wood',0) for r in v),4),
                'exact':sum(r['first_difference'] is None for r in v)} for s,v in sorted(groups.items())}
    return {'scope':'Only extracted BDS trees at candidate index zero. The offset is fixed at one '
            'weighted-selection draw. No offset or rotation is fitted to the target. This conditional '
            'subset does not measure detection, later attempts, decorations or whole-world parity. '
            'Shared foliage and inferred anchors may affect scores.',
            'extracted_trees':len(rows),'summary':summary,'results':results}


if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('components',type=Path,nargs='+');p.add_argument('--output',type=Path,required=True)
    args=p.parse_args()
    args.output.write_text(json.dumps(evaluate(args.components),indent=2)+'\n',encoding='utf-8')
