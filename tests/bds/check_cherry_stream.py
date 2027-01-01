"""Compare an explicit cherry stream with the pinned Helix worker on flat ground."""
import argparse
import json
from pathlib import Path
import subprocess

from paired_diff import ROOT


def run(worker, count):
    cells = [{'x':x,'y':y,'z':z,'name':'minecraft:dirt'}
             for x in range(-12,13) for z in range(-12,13) for y in (-3,-2,-1)]
    req = [dict(feature='cherry_tree_feature',seed=i,x=0,y=0,z=0,cells=cells,minY=-3,maxY=40)
           for i in range(count)]
    def invoke(command, rows):
        p = subprocess.run(command,cwd=ROOT,input=''.join(json.dumps(r,separators=(',',':'))+'\n' for r in rows),
                           capture_output=True,text=True,encoding='utf-8',check=True)
        return list(map(json.loads,p.stdout.splitlines()))
    helix = invoke([str(worker)],req)
    ours = invoke(['php','tests/cherry-feature-generate.php'],[{'seed':i} for i in range(count)])
    if len(helix) != count or len(ours) != count: raise ValueError('Incomplete output')
    kinds = {'cherry_log':'l','cherry_leaves':'f'}
    mismatches = []
    for seed,(h,o) in enumerate(zip(helix,ours)):
        a = {}
        for c in h.get('blocks',[]):
            k = kinds.get(c['name'].split(':')[-1])
            if k: a[c['x'],c['y'],c['z']] = k,(c.get('props') or {}).get('pillar_axis','y') if k == 'l' else '_'
        b = {(x,y,z):(k,axis) for x,y,z,k,axis in o if k in ('l','f')}
        if not h['ok'] or a != b:
            mismatches.append({'seed':seed,'missing':len(a.keys()-b.keys()),'extra':len(b.keys()-a.keys()),
                               'different':sum(a[p]!=b[p] for p in a.keys()&b.keys())})
    return {'tested':count,'exact':count-len(mismatches),'mismatches':mismatches[:10]}


if __name__ == '__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('worker',type=Path);p.add_argument('--count',type=int,default=24)
    a=p.parse_args()
    if not 1 <= a.count <= 256: p.error('count must be 1..256')
    result=run(a.worker.resolve(),a.count)
    print(json.dumps(result,indent=2))
    if result['exact'] != result['tested']: raise SystemExit(1)
