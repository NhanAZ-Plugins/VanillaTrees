"""Compare the poplar feature stream with the pinned Helix worker on flat ground."""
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
           for x in range(-9,10) for z in range(-9,10) for y in (-3,-2,-1)]
    colors={'red':'c','orange':'o','yellow':'y'}
    cases=[(name,i) for name in colors for i in range(args.count)]
    req=[{'feature':name+'_poplar_tree_feature','seed':i,'x':0,'y':0,'z':0,'cells':cells,'minY':-3,'maxY':32}
         for name,i in cases]
    def run(cmd,rows):
        p=subprocess.run(cmd,cwd=ROOT,input=''.join(json.dumps(r,separators=(',',':'))+'\n' for r in rows),
                         capture_output=True,text=True,encoding='utf-8',check=True)
        return list(map(json.loads,p.stdout.splitlines()))
    helix=run([str(args.worker)],req)
    ours=run(['php','tests/poplar-feature-generate.php'],[{'seed':i,'color':colors[name]} for name,i in cases])
    if len(helix)!=len(cases) or len(ours)!=len(cases): raise ValueError('Incomplete output')
    errors=[]; failed=0
    for (name,i),h,shape in zip(cases,helix,ours):
        if not h['ok']: failed+=1;continue
        kinds={'poplar_log':'l',name+'_poplar_leaves':colors[name],'shelf_mushroom':'S'}
        a={}
        for c in h.get('blocks',[]):
            k=kinds.get(c['name'].removeprefix('minecraft:'))
            if not k: continue
            props=c.get('props',{})
            axis=props.get('pillar_axis','y') if k=='l' else (
                f"{props.get('minecraft:cardinal_direction','south')}:{int(props.get('growth',0))}" if k=='S' else '_')
            a[c['x'],c['y'],c['z']]=(k,axis)
        b={(x,y,z):(k,axis) for x,y,z,k,axis in shape}
        if a!=b: errors.append(dict(color=name,seed=i,missing=len(a.keys()-b.keys()),extra=len(b.keys()-a.keys()),
                                    different=sum(a[k]!=b[k] for k in a.keys()&b.keys())))
    print(json.dumps(dict(tested=len(cases),exact=len(cases)-failed-len(errors),failed=failed,mismatches=errors[:10]),indent=2))
    if errors or failed: raise SystemExit(1)


if __name__=='__main__': main()
