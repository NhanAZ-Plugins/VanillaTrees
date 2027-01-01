"""Check simple tree streams against a pinned Helix feature worker on flat ground."""
import argparse
import json
from pathlib import Path
import subprocess

ROOT=Path(__file__).resolve().parents[2]
FEATURES={'oak':'oak_tree_feature','birch':'birch_tree_feature','jungle':'undecorated_jungle_tree_feature','spruce':'spruce_tree_feature', 'jungle_vines':'jungle_tree_feature', 'acacia':'savanna_tree_feature', 'pine':'pine_tree_feature'}


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('worker',type=Path)
    p.add_argument('--count',type=int,default=32)
    args=p.parse_args()
    cells=[{'x':x,'y':y,'z':z,'name':'minecraft:grass_block' if y==-1 else 'minecraft:dirt'}
           for x in range(-8,9) for z in range(-8,9) for y in (-3,-2,-1)]
    cases=[(species,i) for species in FEATURES for i in range(args.count)]
    req=[{'feature':FEATURES[s],'seed':i,'x':0,'y':0,'z':0,'cells':cells,'minY':-3,'maxY':32}
         for s,i in cases]
    def run(cmd,requests):
        p=subprocess.run(cmd,cwd=ROOT,input=''.join(json.dumps(r,separators=(',',':'))+'\n' for r in requests),
                         capture_output=True,text=True,encoding='utf-8',check=True)
        return [json.loads(l) for l in p.stdout.splitlines()]
    helix=run([str(args.worker)],req)
    ours=run(['php','tests/simple-feature-generate.php'],[{'species':s.removesuffix('_vines'),'seed':i,'vines':s.endswith('_vines')} for s,i in cases])
    if len(helix)!=len(cases) or len(ours)!=len(cases):raise ValueError('Incomplete output')
    mismatches=[]
    for (s,i),h,o in zip(cases,helix,ours):
        a={}
        for c in h.get('blocks',[]):
            name=c['name'].split(':')[-1]
            species='spruce' if s == 'pine' else s.removesuffix('_vines')
            if name not in (species+'_log',species+'_leaves','vine'):continue
            k='l' if name.endswith('_log') else ('v' if name=='vine' else 'f')
            props=c.get('props',{})
            axis=props.get('pillar_axis','y') if k=='l' else (str(int(props.get('vine_direction_bits',0))) if k=='v' else '_')
            a[c['x'],c['y'],c['z']]=(k,axis)
        b={(x,y,z):(k,axis) for x,y,z,k,axis in o}
        if a!=b:mismatches.append({'species':s,'seed':i,'missing':len(a.keys()-b.keys()),
                                   'extra':len(b.keys()-a.keys()),'different':sum(a[k]!=b[k] for k in a.keys()&b.keys())})
    print(json.dumps({'tested':len(cases),'exact':len(cases)-len(mismatches),'mismatches':mismatches[:8]},indent=2))
    if mismatches:raise SystemExit(1)


if __name__=='__main__':main()
