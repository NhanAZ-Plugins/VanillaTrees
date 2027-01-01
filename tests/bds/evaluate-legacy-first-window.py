"""Score every selected center's first prediction without requiring a BDS tree."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]
SPECIES={'fancy_oak':'oak','oak_vines':'oak','super_birch':'birch','pine':'spruce',
         'spruce_vines':'spruce','mega_jungle':'jungle','jungle_bush':'jungle'}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('blocks',type=Path); p.add_argument('targets',type=Path); p.add_argument('output',type=Path)
    a=p.parse_args()
    palette=json.loads((ROOT/'tools/helix-engine/data/biomes.json').read_text(encoding='utf-8-sig'))
    names={v['id']:k.removeprefix('minecraft:') for k,v in palette.items()}
    columns={}; blocks={}
    with gzip.open(a.blocks,'rt',encoding='utf8') as f:
        seed=json.loads(next(f))['world_seed']
        for row in map(json.loads,f):
            if row.get('missing'): raise ValueError('Missing chunk')
            for c in row.get('columns',[]): columns[c['x'],c['z']]=c
            for b in row.get('blocks',[]): blocks[b['x'],b['y'],b['z']]=b
    targets=json.loads(a.targets.read_text(encoding='utf-8-sig'))
    requests=[dict(seed=seed,cx=t['x']//16,cz=t['z']//16,biome=t['biome']) for t in targets]
    proc=subprocess.run(['php','tests/bds/predict-legacy-first.php'],cwd=ROOT,
                        input=''.join(json.dumps(q)+'\n' for q in requests),capture_output=True,
                        text=True,encoding='utf8',check=True)
    predictions=list(map(json.loads,proc.stdout.splitlines()))
    if len(predictions)!=len(requests): raise ValueError('Incomplete predictions')
    counts=defaultdict(Counter); details=[]
    for q,pred in zip(requests,predictions):
        c=counts[q['biome']]; c['centers']+=1
        detail=dict(chunk=[q['cx'],q['cz']],biome=q['biome'],prediction=None)
        if pred is None:
            c['no_candidate']+=1; details.append(detail); continue
        x,z=pred['position']; col=columns.get((x,z)); detail['prediction']={k:v for k,v in pred.items() if k!='shape'}
        if col is None:
            c['missing_column']+=1; details.append(detail); continue
        actual_biome=names.get(col['biome']); detail['column_biome']=actual_biome
        if actual_biome!=q['biome']:
            c['different_column_biome']+=1; details.append(detail); continue
        c['same_column_biome']+=1
        if pred['shape'] is None:
            c['unsupported_feature']+=1; details.append(detail); continue
        species=SPECIES.get(pred['resolved'],pred['resolved']); y=col['y']+1
        wood=wood_hit=leaf=leaf_hit=0
        for dx,dy,dz,kind,axis in pred['shape']:
            b=blocks.get((x+dx,y+dy,z+dz),{}); name=b.get('name','').removeprefix('minecraft:')
            if kind=='l':
                wood+=1
                if name in (species+'_log',species+'_wood') and b.get('props',{}).get('pillar_axis','y')==axis:
                    wood_hit+=1
            elif kind in ('f','O'):
                leaf+=1
                leaf_species='oak' if kind=='O' else species
                if name==leaf_species+'_leaves': leaf_hit+=1
        c['shapes_scored']+=1; c['wood_predicted']+=wood; c['wood_hit']+=wood_hit
        c['leaf_predicted']+=leaf; c['leaf_hit']+=leaf_hit
        if wood and wood_hit==wood:
            c['all_wood_hit']+=1; c['wood_matched_leaf_predicted']+=leaf; c['wood_matched_leaf_hit']+=leaf_hit
            if leaf_hit==leaf: c['all_predicted_cells_hit']+=1
        detail.update(surface_y=col['y'],surface=col['name'],wood=[wood_hit,wood],leaf=[leaf_hit,leaf]); details.append(detail)
    report=dict(world_seed=seed,scope='One prediction per preselected center, including centers without an inferred tree. '
                'Column biome and surface come from the final BDS save. Counts measure predicted blocks present at the '
                'same coordinates, not full-tree equality or false positives. Features requiring separate placement '
                'are unresolved. Neighboring trees can contribute hits. Biome mismatches are reported separately.',
                counts={k:dict(v) for k,v in sorted(counts.items())},details=details)
    a.output.write_text(json.dumps(report,indent=2)+'\n',encoding='utf8')
    print(json.dumps(report['counts'],sort_keys=True))


if __name__=='__main__': main()
