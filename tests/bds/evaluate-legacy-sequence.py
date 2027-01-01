"""Measure two consecutive legacy candidates on open-ground assumptions."""
import argparse
from collections import Counter, defaultdict
import gzip
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('components',type=Path); p.add_argument('blocks',type=Path); p.add_argument('output',type=Path)
    a=p.parse_args()
    opener=gzip.open if a.blocks.suffix=='.gz' else open
    raw={}
    with opener(a.blocks,'rt',encoding='utf8') as f:
        seed=json.loads(next(f))['world_seed']
        for line in f:
            for b in json.loads(line).get('blocks',[]):
                name=b['name'].removeprefix('minecraft:')
                raw[b['x'],b['y'],b['z']]=name.removesuffix('_leaves') if name.endswith('_leaves') else name
    groups=defaultdict(list)
    with gzip.open(a.components,'rt',encoding='utf8') as f:
        for row in map(json.loads,f):
            if row['world_seed']!=seed: raise ValueError('World seed mismatch')
            x,y,z=row['plot']
            wood=sorted(f'{dx}:{dy}:{dz}' for dx,dy,dz,k,*_ in row['shape'] if k=='l')
            local={f'{dx}:{dy}:{dz}':raw[x+dx,y+dy,z+dz] for dx in range(-7,8)
                   for dz in range(-7,8) for dy in range(-3,41) if (x+dx,y+dy,z+dz) in raw}
            groups[x//16,z//16,row['biome']].append(dict(x=x,z=z,species=row['variant'][0],
                wood=';'.join(wood),raw=local))
    req=[dict(world_seed=seed,cx=x,cz=z,biome=b,anchors=v) for (x,z,b),v in sorted(groups.items())]
    proc=subprocess.run(['php','tests/bds/legacy-sequence-probe.php'],cwd=ROOT,
                        input=''.join(json.dumps(r)+'\n' for r in req),text=True,encoding='utf8',
                        capture_output=True,check=True)
    results=list(map(json.loads,proc.stdout.splitlines()))
    if len(results)!=len(req): raise ValueError('Incomplete probe')
    counts=defaultdict(Counter); details=[]
    for request,seq in zip(req,results):
        g=counts[request['biome']]; g['chunks_with_anchors']+=1
        if seq:
            c=seq[0]['comparison']
            if seq[0]['uncertain'] or not c or not c[0] or c[1]>2: continue
            g['matching_first']+=1
        else: continue
        if len(seq)<2 or seq[1]['uncertain']:
            g['second_unresolved']+=1
        else:
            g['second_attempted']+=1
            c=seq[1]['comparison']
            if c:
                g['second_position_species']+=1
                if c[0] and c[1]<=2: g['second_wood_and_leaf']+=1
        details.append(dict(chunk=[request['cx'],request['cz']],biome=request['biome'],sequence=seq))
    report=dict(scope='Open-ground candidate stream. First candidate must match inferred wood and raw '
                'leaves within two missing blocks. Fallen trees, beehives and cocoa are unresolved. '
                'Leaf litter draws are consumed without modifying terrain. Missing inferred anchors '
                'and collisions can hide matches. This diagnostic does not establish full parity.',
                world_seed=seed,counts={k:dict(v) for k,v in sorted(counts.items())},details=details)
    a.output.write_text(json.dumps(report,indent=2)+'\n',encoding='utf8')
    print(json.dumps(report['counts'],sort_keys=True))


if __name__=='__main__': main()
