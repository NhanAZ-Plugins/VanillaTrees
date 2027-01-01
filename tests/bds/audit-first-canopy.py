"""Locate canopy differences at fixed first-candidate BDS world positions."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]
SPECIES={'super_birch':'birch','mega_jungle':'jungle','pine':'spruce'}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('components',type=Path)
    p.add_argument('output',type=Path)
    p.add_argument('--blocks',type=Path,help='Original BDS reader JSONL to diagnose foliage assignment')
    args=p.parse_args()
    with gzip.open(args.components,'rt',encoding='utf8') as f: rows=list(map(json.loads,f))
    keys=sorted({(r['world_seed'],r['plot'][0]//16,r['plot'][2]//16,r['biome'],r['plot'][1]) for r in rows})
    req=[dict(world_seed=s,cx=x,cz=z,biome=b,y=y) for s,x,z,b,y in keys]
    proc=subprocess.run(['php','tests/bds/legacy-forest-shapes.php'],cwd=ROOT,
        input=''.join(json.dumps(r)+'\n' for r in req),capture_output=True,text=True,encoding='utf8',check=True)
    preds=list(map(json.loads,proc.stdout.splitlines()))
    if len(preds)!=len(keys): raise ValueError('Incomplete predictions')
    predictions=dict(zip(keys,preds)); groups=defaultdict(Counter); details=[]; raw={}; raw_seed=None
    if args.blocks:
        with args.blocks.open(encoding='utf8') as f:
            raw_seed=json.loads(next(f))['world_seed']
            for line in f:
                for b in json.loads(line).get('blocks',[]): raw[b['x'],b['y'],b['z']]=b['name']
    for row in rows:
        x,y,z=row['plot']; species=row['variant'][0]
        key=(row['world_seed'],x//16,z//16,row['biome'],y)
        pred=predictions[key]
        if not pred or pred['position']!=[x,z] or SPECIES.get(pred['species'],pred['species'])!=species or 'shape' not in pred:
            continue
        if pred['species'] not in ('oak','birch','super_birch','jungle'): continue
        if raw_seed is not None and raw_seed!=row['world_seed']: raise ValueError('World seed mismatch')
        a={tuple(c[:3]):c[3] for c in row['shape'] if c[3] in 'lf'}
        b={tuple(c[:3]):c[3] for c in pred['shape'] if c[3] in 'lf'}
        if {p for p,k in a.items() if k=='l'}!={p for p,k in b.items() if k=='l'}: continue
        if args.blocks:
            projection=Counter(); expected_name=f'minecraft:{species}_leaves'
            top=max(p[1] for p,k in a.items() if k=='l')+1
            for dy in range(-3,1):
                radius=1-int(dy*0.5)
                for dx in range(-radius,radius+1):
                    for dz in range(-radius,radius+1):
                        pos=(dx,top+dy,dz); actual=raw.get((x+dx,y+top+dy,z+dz))
                        if b.get(pos)=='l' or actual and actual!=expected_name:
                            projection['excluded_tree_blocks']+=1; continue
                        predicted=b.get(pos)=='f'; observed=actual==expected_name
                        if predicted or observed:
                            projection['tp' if predicted and observed else 'fp' if predicted else 'fn']+=1
            groups[f'raw_projection:{species}'].update({f'canopy_{k}':v for k,v in projection.items()})
            for (dx,dy,dz),kind in b.items():
                if kind!='f': continue
                actual=raw.get((x+dx,y+dy,z+dz))
                label='same_leaf' if actual==expected_name else (
                    'other_tree_block' if actual else 'absent_from_tree_export')
                groups[f'raw_projection:{species}'][label]+=1
                groups[f'raw_projection:{species}']['predicted_leaves']+=1
                if a.get((dx,dy,dz))=='f': groups[f'raw_projection:{species}']['assigned_leaf']+=1
                projection[label]+=1
                if label=='other_tree_block': groups[f'conflict:{species}'][actual]+=1
            for pos,kind in a.items():
                if kind=='f' and b.get(pos)!='f': projection['assigned_unpredicted_leaf']+=1
            groups[f'raw_projection:{species}']['assigned_unpredicted_leaf']+=projection['assigned_unpredicted_leaf']
            details.append(dict(species=species,plot=row['plot'],projection=dict(projection)))
            # Continue below to audit layer coordinates as well.
        top=max(p[1] for p,k in a.items() if k=='l')+1
        layers={}
        for dy in range(-3,1):
            radius=1-int(dy*0.5); y0=top+dy
            for dx in range(-radius,radius+1):
                for dz in range(-radius,radius+1):
                    pos=(dx,y0,dz)
                    if a.get(pos)=='l' or b.get(pos)=='l': continue
                    corner=abs(dx)==radius and abs(dz)==radius
                    k=f'{species}:layer{dy}:{"corner" if corner else "inner"}'
                    groups[k]['cells']+=1
                    groups[k]['bds_leaf']+=a.get(pos)=='f'; groups[k]['plugin_leaf']+=b.get(pos)=='f'
                    groups[k]['different']+=a.get(pos)!=b.get(pos)
                    cell=f'{species}:layer{dy}:abs{min(abs(dx),abs(dz))},{max(abs(dx),abs(dz))}'
                    groups[cell]['cells']+=1
                    groups[cell]['bds_leaf']+=a.get(pos)=='f'; groups[cell]['plugin_leaf']+=b.get(pos)=='f'
                    groups[cell]['different']+=a.get(pos)!=b.get(pos)
                    if args.blocks and b.get(pos)=='f' and a.get(pos)!='f':
                        actual=raw.get((x+dx,y+y0,z+dz))
                        groups['missing_in_component']['total']+=1
                        groups['missing_in_component'][actual or 'absent_from_tree_export']+=1
        extra=[p for p,k in a.items() if k=='f' and p not in b and not (-3<=p[1]-top<=0)]
        if args.blocks: details[-1]['outside_layers']=len(extra)
        else: details.append(dict(species=species,plot=row['plot'],outside_layers=len(extra)))
    args.output.write_text(json.dumps({'scope':'First candidate, fixed seed and position. Only matching wood '
        'and simple canopies are included. Coordinates are not rotated or fitted.',
        'trees':len(details),'groups':dict(sorted(groups.items())),'details':details},indent=2)+'\n',encoding='utf8')
    print('Audited',len(details),'trees')


if __name__=='__main__': main()
