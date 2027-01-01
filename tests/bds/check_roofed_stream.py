"""Compare roofed feature streams with a pinned Helix worker on flat ground."""
import argparse
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('worker',type=Path)
    p.add_argument('--count',type=int,default=32)
    args=p.parse_args()
    cells=[{'x':x,'y':y,'z':z,'name':'minecraft:grass_block' if y==-1 else 'minecraft:dirt'}
           for x in range(-8,9) for z in range(-8,9) for y in (-3,-2,-1)]
    requests=[{'feature':'pale_oak_tree_feature','seed':seed,'x':0,'y':0,'z':0,'cells':cells,
               'minY':-3,'maxY':32} for seed in range(args.count)]
    proc=subprocess.run([str(args.worker)],input=''.join(json.dumps(r,separators=(',',':'))+'\n' for r in requests),
                        capture_output=True,text=True,encoding='utf-8',check=True)
    helix=[json.loads(l) for l in proc.stdout.splitlines()]
    req=[{'seed':i,'offset':0} for i in range(args.count)]
    php=subprocess.run(['php','tests/roofed-feature-generate.php'],cwd=ROOT,
                       input=''.join(json.dumps(r)+'\n' for r in req),capture_output=True,
                       text=True,encoding='utf-8',check=True)
    ours=[json.loads(l) for l in php.stdout.splitlines()]
    if len(helix)!=len(ours): raise ValueError('Incomplete worker output')
    def hshape(result):
        out={}
        for c in result.get('blocks',[]):
            name=c['name'].split(':')[-1]
            if name not in ('pale_oak_log','pale_oak_leaves'):continue
            k='l' if name.endswith('_log') else 'f'
            axis=c.get('props',{}).get('pillar_axis','y') if k=='l' else '_'
            out[c['x'],c['y'],c['z']]=(k,axis)
        return out
    mismatches=[]
    for i,(h,o) in enumerate(zip(helix,ours)):
        a=hshape(h);b={(x,y,z):(k,axis) for x,y,z,k,axis in o}
        if a!=b:
            mismatches.append({'seed':i,'helix':len(a),'plugin':len(b),
                               'missing':len(a.keys()-b.keys()),'extra':len(b.keys()-a.keys()),
                               'different':sum(a[k]!=b[k] for k in a.keys()&b.keys())})
    print(json.dumps({'tested':len(ours),'exact':len(ours)-len(mismatches),'mismatches':mismatches[:5]},indent=2))
    if mismatches:raise SystemExit(1)


if __name__=='__main__':main()
