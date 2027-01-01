"""Test a fixed legacy selector and coordinate order against BDS savanna anchors."""
import argparse
import gzip
import json
from pathlib import Path
import subprocess

from paired_diff import ROOT
from evaluate_savanna_candidates import BIOMES


def evaluate(path):
    with gzip.open(path,'rt',encoding='utf-8') as f:
        rows=[r for r in map(json.loads,f) if r.get('biome') in BIOMES and r['variant'][0] in ('acacia','oak')]
    hypotheses=('surface_rule','legacy_id','feature_id','population')
    requests=[]
    for row in rows:
        mutated=BIOMES[row['biome']]
        rule='minecraft:savanna'+('_mutated' if mutated else '')+'_surface_trees_feature'
        names=(rule,'minecraft:legacy:savanna'+('_mutated' if mutated else '')+'_tree_feature',
               'minecraft:savanna_tree_feature',None)
        for name in names:
            requests.append(dict(world_seed=row['world_seed'],cx=row['plot'][0]//16,cz=row['plot'][2]//16,
                                 mutated=mutated,rule=name))
    p=subprocess.run(['php','tests/bds/legacy-first-candidate.php'],cwd=ROOT,
                     input=''.join(json.dumps(r)+'\n' for r in requests),capture_output=True,
                     text=True,encoding='utf-8',check=True)
    predictions=list(map(json.loads,p.stdout.splitlines()))
    if len(predictions)!=len(requests): raise ValueError('Incomplete predictions')
    results={h:{'anchors':len(rows),'position_hits':0,'species_and_position_hits':0} for h in hypotheses}
    for i,row in enumerate(rows):
        x,_,z=row['plot']
        for h,pred in zip(hypotheses,predictions[i*len(hypotheses):]):
            hit=pred is not None and pred['position']==[x,z]
            results[h]['position_hits']+=hit
            results[h]['species_and_position_hits']+=hit and pred['species']==row['variant'][0]
    return {'scope':'First candidate only. The selector and coordinate order follow the pinned Helix '
            'legacy implementation. Later candidates require replaying tree and grass feature draws. '
            'The alternate seed identifiers are fixed hypotheses.', 'results':results}


if __name__ == '__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('components',type=Path);p.add_argument('output',type=Path)
    a=p.parse_args()
    a.output.write_text(json.dumps(evaluate(a.components),indent=2)+'\n',encoding='utf-8')
