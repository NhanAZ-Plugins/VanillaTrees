"""Compare two open-ground predictions to raw BDS blocks, including jungle bushes."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]
SPECIES={'fancy_oak':'oak','oak_vines':'oak','super_birch':'birch','pine':'spruce',
         'spruce_vines':'spruce','mega_jungle':'jungle','jungle_bush':'jungle'}


def score(pred,columns,blocks):
    if pred['shape'] is None: return None
    x,z=pred['position']; col=columns.get((x,z))
    if not col: return None
    y=col['y']+1; species=SPECIES.get(pred['resolved'],pred['resolved'])
    wood=wood_hit=leaf=leaf_hit=foreign_leaf=0; misses=Counter()
    for dx,dy,dz,k,axis in pred['shape']:
        b=blocks.get((x+dx,y+dy,z+dz),{}); n=b.get('name','').removeprefix('minecraft:')
        if k=='l':
            wood+=1
            if n in (species+'_log',species+'_wood') and b.get('props',{}).get('pillar_axis','y')==axis:
                wood_hit+=1
        elif k in ('f','O'):
            leaf+=1
            if n==('oak' if k=='O' else species)+'_leaves': leaf_hit+=1
            else:
                if n.endswith('_leaves'): foreign_leaf+=1
                misses[n or 'no_exported_tree_block']+=1
    return dict(wood=[wood_hit,wood],leaf=[leaf_hit,leaf],foreign_leaf=foreign_leaf,leaf_misses=dict(misses),
                matches=wood>0 and wood_hit==wood and leaf-leaf_hit<=2,
                matches_with_foreign_leaves=wood>0 and wood_hit==wood and leaf-leaf_hit-foreign_leaf<=2)


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('blocks',type=Path); p.add_argument('targets',type=Path); p.add_argument('output',type=Path)
    p.add_argument('--allow-foreign-leaves',action='store_true',help='Treat other species of leaves as possible occlusion')
    p.add_argument('--resolve-cocoa',action='store_true',help='Consume the candidate cocoa scatter stream on open ground')
    a=p.parse_args()
    columns={}; blocks={}
    with gzip.open(a.blocks,'rt',encoding='utf8') as f:
        seed=json.loads(next(f))['world_seed']
        for row in map(json.loads,f):
            if row.get('missing'): raise ValueError('Missing chunk')
            for c in row.get('columns',[]): columns[c['x'],c['z']]=c
            for b in row.get('blocks',[]): blocks[b['x'],b['y'],b['z']]=b
    targets=json.loads(a.targets.read_text(encoding='utf-8-sig'))
    requests=[dict(seed=seed,cx=t['x']//16,cz=t['z']//16,biome=t['biome'],resolve_cocoa=a.resolve_cocoa) for t in targets]
    proc=subprocess.run(['php','tests/bds/predict-legacy-pair.php'],cwd=ROOT,
                        input=''.join(json.dumps(q)+'\n' for q in requests),capture_output=True,
                        text=True,encoding='utf8',check=True)
    pairs=list(map(json.loads,proc.stdout.splitlines()))
    if len(pairs)!=len(requests): raise ValueError('Incomplete predictions')
    counts=defaultdict(Counter); details=[]
    for q,pair in zip(requests,pairs):
        c=counts[q['biome']]; c['centers']+=1
        entry=dict(chunk=[q['cx'],q['cz']],biome=q['biome'],sequence=[])
        for i,pred in enumerate(pair):
            s=score(pred,columns,blocks)
            entry['sequence'].append(dict(position=pred['position'],feature=pred['feature'],score=s,
                                          uncertain=pred['uncertain']))
            if pred['uncertain'] or s is None:
                c['unresolved_'+str(i+1)]+=1; break
            if not s['matches_with_foreign_leaves' if a.allow_foreign_leaves else 'matches']: break
            c['matching_'+str(i+1)]+=1
            if i==1: c['second_feature_'+pred['feature']]+=1
        details.append(entry)
    report=dict(world_seed=seed,scope='Post hoc diagnostic on all selected centers. Open-ground stream; '
                'a match requires all predicted wood and all but at most two predicted leaves at the same positions. '
                f'Foreign leaves allowed as possible occlusion: {a.allow_foreign_leaves}. '
                'Second matches are conditional on the first. Extra blocks and vines are not scored. '
                f'Cocoa stream resolved: {a.resolve_cocoa}. Fallen trees and beehives are unresolved. '
                'Neighboring trees can contribute hits. '
                'This is not full-tree equality or a measure of overall parity.',
                counts={k:dict(v) for k,v in sorted(counts.items())},details=details)
    a.output.write_text(json.dumps(report,indent=2)+'\n',encoding='utf8')
    print(json.dumps(report['counts'],sort_keys=True))


if __name__=='__main__': main()
