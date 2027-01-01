"""Compare the azalea feature stream with the pinned Helix worker on flat ground."""
import argparse
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('worker',type=Path);p.add_argument('--count',type=int,default=32)
    args=p.parse_args()
    cells=[{'x':x,'y':y,'z':z,'name':'minecraft:grass_block' if y==-1 else 'minecraft:dirt'}
           for x in range(-8,9) for z in range(-8,9) for y in (-3,-2,-1)]
    req=[{'feature':'azalea_tree_feature','seed':i,'x':0,'y':0,'z':0,'cells':cells,'minY':-3,'maxY':32}
         for i in range(args.count)]
    def run(cmd,rows):
        p=subprocess.run(cmd,cwd=ROOT,input=''.join(json.dumps(r,separators=(',',':'))+'\n' for r in rows),
                         capture_output=True,text=True,encoding='utf-8',check=True)
        return list(map(json.loads,p.stdout.splitlines()))
    helix=run([str(args.worker)],req)
    ours=run(['php','tests/azalea-feature-generate.php'],[{'seed':i} for i in range(args.count)])
    if len(helix)!=len(ours): raise ValueError('Incomplete output')
    errors=[]; failed=0
    for i,(h,shape) in enumerate(zip(helix,ours)):
        if not h['ok']:
            failed+=1;continue
        kinds={'oak_log':'l','azalea_leaves':'a','azalea_leaves_flowered':'b'}
        a={}
        for c in h.get('blocks',[]):
            k=kinds.get(c['name'].removeprefix('minecraft:'))
            if k: a[c['x'],c['y'],c['z']]=(k,c.get('props',{}).get('pillar_axis','y') if k=='l' else '_')
        b={(x,y,z):(k,axis) for x,y,z,k,axis in shape}
        if a!=b: errors.append(dict(seed=i,missing=len(a.keys()-b.keys()),extra=len(b.keys()-a.keys()),
                                    different=sum(a[k]!=b[k] for k in a.keys()&b.keys())))
    print(json.dumps(dict(tested=len(helix),exact=len(helix)-failed-len(errors),failed=failed,mismatches=errors[:10]),indent=2))
    if errors or failed: raise SystemExit(1)


if __name__=='__main__': main()
