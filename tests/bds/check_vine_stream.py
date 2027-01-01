"""Check trunk-vine feature streams against the pinned Helix worker on flat terrain."""
import argparse
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[2]
FEATURES = {
    'oak': 'oak_tree_with_vines_feature',
    'spruce': 'spruce_tree_with_vines_feature',
    'jungle': 'undecorated_jungle_tree_with_vines_feature',
    'dark_oak': 'roofed_tree_with_vines_feature',
}

def run(cmd, rows):
    p = subprocess.run(cmd, cwd=ROOT, input=''.join(json.dumps(r,separators=(',',':'))+'\n' for r in rows),
                       capture_output=True,text=True,encoding='utf-8',check=True)
    return list(map(json.loads,p.stdout.splitlines()))

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('worker',type=Path)
    p.add_argument('--count',type=int,default=32)
    args=p.parse_args()
    cells=[{'x':x,'y':y,'z':z,'name':'minecraft:grass_block' if y == -1 else 'minecraft:dirt'}
           for x in range(-16,17) for z in range(-16,17) for y in (-3,-2,-1)]
    result={}
    for species,feature in FEATURES.items():
        req=[dict(feature=feature,seed=i,x=0,y=0,z=0,cells=cells,minY=-3,maxY=40) for i in range(args.count)]
        helix=run([str(args.worker)],req)
        ours=run(['php','tests/vine-feature-generate.php'],[dict(species=species,seed=i) for i in range(args.count)])
        errors=[]
        for i,(h,shape) in enumerate(zip(helix,ours)):
            a={}
            for c in h.get('blocks',[]):
                n=c['name'].removeprefix('minecraft:')
                k='l' if n == species+'_log' else 'f' if n == species+'_leaves' else 'v' if n == 'vine' else None
                if k:
                    props=c.get('props',{})
                    axis=props.get('pillar_axis','y') if k=='l' else str(props.get('vine_direction_bits',1)) if k=='v' else '_'
                    a[c['x'],c['y'],c['z']]=(k,axis)
            b={(x,y,z):(k,axis) for x,y,z,k,axis in shape}
            if not h['ok'] or a != b:
                errors.append(dict(seed=i,ok=h['ok'],missing=len(a.keys()-b.keys()),
                                   extra=len(b.keys()-a.keys()),different=sum(a[k]!=b[k] for k in a.keys()&b.keys())))
        result[species]=dict(tested=len(helix),exact=len(helix)-len(errors),examples=errors[:3])
    print(json.dumps(result,indent=2))
    if any(v['exact'] != v['tested'] for v in result.values()): raise SystemExit(1)

if __name__ == '__main__': main()
