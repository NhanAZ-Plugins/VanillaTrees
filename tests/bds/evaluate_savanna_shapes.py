"""Compare fixed first-attempt savanna predictions with inferred BDS trees."""
import argparse
from collections import Counter
import gzip
import json
from pathlib import Path
import statistics
import subprocess

from evaluate_savanna_candidates import BIOMES
from paired_diff import ROOT, compare


def evaluate(path):
    with gzip.open(path,'rt',encoding='utf-8') as f:
        rows=[r for r in map(json.loads,f) if r.get('biome') in BIOMES and r['variant'][0] in ('acacia','oak')]
    requests=[dict(world_seed=r['world_seed'],cx=r['plot'][0]//16,cz=r['plot'][2]//16,
                   mutated=BIOMES[r['biome']],shape=True) for r in rows]
    p=subprocess.run(['php','tests/bds/legacy-first-candidate.php'],cwd=ROOT,
                     input=''.join(json.dumps(r)+'\n' for r in requests),capture_output=True,
                     text=True,encoding='utf-8',check=True)
    predictions=list(map(json.loads,p.stdout.splitlines()))
    if len(predictions)!=len(rows): raise ValueError('Incomplete predictions')
    results=[]; scores=[]; counts=Counter()
    for row,pred in zip(rows,predictions):
        hit=pred is not None and pred['position']==row['plot'][::2]
        species_hit=hit and pred['species']==row['variant'][0]
        counts['anchors']+=1; counts['position_hits']+=hit; counts['species_hits']+=species_hit
        item={'world_seed':row['world_seed'],'plot':row['plot'],'biome':row['biome'],
              'position_hit':hit,'species_hit':species_hit}
        if species_hit and pred['species']=='acacia':
            score=compare([c for c in row['shape'] if c[3] in ('l','f')],
                          [c for c in pred['shape'] if c[3] in ('l','f')],row['plot'])
            scores.append(score); item.update(score)
        results.append(item)
    return {'scope':'Fixed first legacy candidate only. Acacia shape scores compare wood, axes and leaves '
            'without rotation. BDS anchors and foliage are inferred. Later attempts, oak, decorations '
            'and placement failures are excluded from the shape score.',
            'counts':dict(counts),'acacia_shape_samples':len(scores),
            'mean_jaccard':round(statistics.mean(s['jaccard'] for s in scores),4) if scores else None,
            'exact':sum(s['first_difference'] is None for s in scores),'results':results}


if __name__ == '__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('components',type=Path);p.add_argument('output',type=Path)
    a=p.parse_args()
    a.output.write_text(json.dumps(evaluate(a.components),indent=2)+'\n',encoding='utf-8')
