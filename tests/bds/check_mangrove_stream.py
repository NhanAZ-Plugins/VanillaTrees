"""Check the flat mangrove stream against a pinned Helix worker."""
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
           for x in range(-16,17) for z in range(-16,17) for y in (-3,-2,-1)]
    cases=[(tall,i) for tall in (False,True) for i in range(args.count)]
    requests=[{'feature':'tall_mangrove_tree_feature' if t else 'mangrove_tree_feature',
               'seed':i,'x':0,'y':0,'z':0,'cells':cells,'minY':-3,'maxY':40} for t,i in cases]
    def run(cmd,req):
        p=subprocess.run(cmd,cwd=ROOT,input=''.join(json.dumps(r,separators=(',',':'))+'\n' for r in req),
                         capture_output=True,text=True,encoding='utf-8',check=True)
        return [json.loads(l) for l in p.stdout.splitlines()]
    helix=run([str(args.worker)],requests)
    ours=run(['php','tests/mangrove-feature-generate.php'],[{'seed':i,'tall':t} for t,i in cases])
    if len(helix)!=len(cases) or len(ours)!=len(cases):raise ValueError('Incomplete output')
    kinds={'mangrove_log':'l','mangrove_leaves':'f','mangrove_roots':'r','moss_carpet':'g',
           'vine':'v','mangrove_propagule':'s'}
    mismatches=[];failures=0
    for (t,i),h,o in zip(cases,helix,ours):
        if not h['ok'] and o is None:failures+=1;continue
        a={}
        for c in h.get('blocks',[]):
            kind=kinds.get(c['name'].split(':')[-1])
            if not kind:continue
            prop=c.get('props',{})
            axis=prop.get('pillar_axis','y') if kind=='l' else str(prop.get('vine_direction_bits',1)) if kind=='v' else '_'
            a[c['x'],c['y'],c['z']]=(kind,axis)
        b={(x,y,z):(k,axis) for x,y,z,k,axis in (o or [])}
        if a!=b or h['ok']!=(o is not None):
            mismatches.append({'tall':t,'seed':i,'helix_ok':h['ok'],'plugin_ok':o is not None,
                               'missing':len(a.keys()-b.keys()),'extra':len(b.keys()-a.keys()),
                               'different':sum(a[k]!=b[k] for k in a.keys()&b.keys())})
    print(json.dumps({'tested':len(cases),'exact':len(cases)-len(mismatches),
                      'both_failed':failures,'mismatches':mismatches[:10]},indent=2))
    if mismatches:raise SystemExit(1)


if __name__=='__main__':main()
